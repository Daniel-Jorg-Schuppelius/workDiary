<?php
/*
 * Created on   : Fri Aug 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : JournalService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Enums\Finance\{AccountingEntryStatus, DirectBookingKind, MatchStatus};
use App\Models\Accounting\{AccountingEntry, AccountingEntryLine, AccountingPeriod, AccountingProfile, AccountingTransfer};
use App\Models\Finance\{BankTransaction, CostCenter};
use App\Models\Platform\{Organization, User};
use App\Services\Accounting\Filing\VatSpecialPrepaymentService;
use App\Services\Accounting\Posting\PostingInboxService;
use App\Services\Finance\ReconciliationService;
use App\Support\{MorphMap, Tz};
use Carbon\CarbonImmutable;
use CommonToolkit\Enums\CurrencyCode;
use CommonToolkit\Helper\Data\{NumberHelper, StringHelper};
use CommonToolkit\ValueObjects\Money;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * @phpstan-type EntryDraftData array{booked_on: CarbonImmutable, memo: string,
 *     document_on?: CarbonImmutable|null, document_reference?: string|null,
 *     source_type?: string|null, source_id?: int|null, source_key?: string|null,
 *     rule_version?: string|null, snapshot?: array<string, mixed>|null,
 *     reverses_entry_id?: int|null, lines: array<int, array<string, mixed>>}
 *
 * Buchungsjournal (Feature 125, MVP-672) — EINZIGE Schreibstelle für
 * Buchungen und Buchungszeilen (Muster {@see \App\Services\Finance\CashBookService}).
 *
 * Die Festschreibung prüft in dieser Reihenfolge:
 *   1. Buchungshoheit am **Buchungsdatum** (MVP-671),
 *   2. Periode existiert und ist offen,
 *   3. mindestens zwei Zeilen, gültige und aktive Konten derselben Organisation,
 *   4. Basiswährung,
 *   5. Soll = Haben, centgenau und ungleich null.
 *
 * Erst danach entsteht die Journalnummer — sie ist lückenlos, also darf sie
 * nicht an einer Buchung hängen bleiben, die am Guard scheitert.
 *
 * Korrektur ausschließlich über {@see self::reverse()}: eine echte
 * Gegenbuchung mit Pflichtbegründung, nachgewiesen in der Hash-Kette.
 */
class JournalService {
    public function __construct(
        private readonly AccountingSovereigntyResolver $sovereignty,
        private readonly FiscalYearService $fiscalYears,
        private readonly AccountingEventRecorder $events,
        private readonly OpenItemService $openItems,
    ) {}

    /**
     * Buchungsentwurf anlegen. Ist für den Idempotenzschlüssel bereits eine
     * aktive Buchung vorhanden, wird diese zurückgegeben — dieselbe Quelle
     * darf nie zweimal im Journal landen.
     *
     * @param  EntryDraftData  $data
     */
    public function draft(Organization $organization, array $data, User $actor): AccountingEntry {
        $existing = $this->activeEntryForSource($organization, $data['source_key'] ?? null);
        if ($existing instanceof AccountingEntry) {
            return $existing;
        }

        $bookedOn = $data['booked_on'];
        $period = $this->periodOrFail($organization, $bookedOn);

        return DB::transaction(function () use ($organization, $data, $actor, $bookedOn, $period): AccountingEntry {
            $entry = AccountingEntry::query()->create([
                'organization_id' => $organization->id,
                'accounting_fiscal_year_id' => $period->accounting_fiscal_year_id,
                'accounting_period_id' => $period->id,
                'booked_on' => $bookedOn->toDateString(),
                'document_on' => ($data['document_on'] ?? null)?->toDateString(),
                'status' => AccountingEntryStatus::Draft,
                // varchar(191): zusammengesetzte Texte (z. B. „Skonto zu … — Notiz“) liefen sonst über.
                'memo' => StringHelper::truncate((string) $data['memo'], 191, '…'),
                'document_reference' => self::clip($data['document_reference'] ?? null, 64),
                'currency' => $this->baseCurrency($organization),
                'source_type' => $data['source_type'] ?? null,
                'source_id' => $data['source_id'] ?? null,
                'source_key' => $this->availableSourceKey($organization, $data['source_key'] ?? null),
                // Zusammenfassung der Regelfassungen; der vollständige Nachweis
                // je Zeile liegt im Snapshot, deshalb ist Kürzen hier unkritisch.
                'rule_version' => ($data['rule_version'] ?? null) !== null ? mb_substr((string) $data['rule_version'], 0, 191) : null,
                'snapshot' => $data['snapshot'] ?? null,
                'reverses_entry_id' => $data['reverses_entry_id'] ?? null,
                'created_by' => $actor->id,
            ]);

            $this->replaceLines($entry, $data['lines']);

            return $entry->fresh(['lines']) ?? $entry;
        });
    }

    /**
     * Zeilen eines Arbeitsstands ersetzen.
     *
     * @param  array<int, array<string, mixed>>  $lines
     */
    public function updateLines(AccountingEntry $entry, array $lines): AccountingEntry {
        $this->assertMutable($entry);

        return DB::transaction(function () use ($entry, $lines): AccountingEntry {
            $entry->lines()->delete();
            $this->replaceLines($entry, $lines);

            return $entry->fresh(['lines']) ?? $entry;
        });
    }

    /**
     * Entwurf bearbeiten (MVP-1556): Kopf und Zeilen eines Arbeitsstands.
     *
     * Entwürfe aus Fachvorgängen (Skonto, Klärung, Umbuchung, Storno …) sind
     * ausgenommen — ihre Zeilen folgen dem Vorgang; dort lässt sich nur die
     * Kostenstelle nachtragen ({@see self::assignCostCenter()}). Wer ändert,
     * gilt als Vorbereiter: Bei Vier-Augen schreibt eine andere Person fest.
     *
     * @param  array{booked_on: CarbonImmutable, memo: string, document_on?: CarbonImmutable|null, document_reference?: string|null}  $head
     * @param  array<int, array<string, mixed>>  $lines
     *
     * @throws ValidationException
     */
    public function updateDraft(AccountingEntry $entry, array $head, array $lines, User $actor): AccountingEntry {
        $this->assertMutable($entry);
        if (DirectBookingKind::of($entry) instanceof DirectBookingKind) {
            throw ValidationException::withMessages([
                'status' => (string) __('accounting.ledger.error.edit_not_allowed'),
            ]);
        }

        $organization = $this->organizationOf($entry);
        $period = $this->periodOrFail($organization, $head['booked_on']);

        return DB::transaction(function () use ($entry, $head, $lines, $actor, $organization, $period): AccountingEntry {
            $this->lockAndAssertMutable($entry);
            $before = ['booked_on' => $entry->booked_on->toDateString(), 'memo' => $entry->memo, 'debit' => $entry->debitTotal()->getAmount()];

            $entry->update([
                'accounting_fiscal_year_id' => $period->accounting_fiscal_year_id,
                'accounting_period_id' => $period->id,
                'booked_on' => $head['booked_on']->toDateString(),
                'document_on' => ($head['document_on'] ?? null)?->toDateString(),
                'memo' => StringHelper::truncate((string) $head['memo'], 191, '…'),
                'document_reference' => self::clip($head['document_reference'] ?? null, 64),
                'created_by' => $actor->id,
            ]);
            $entry = $this->updateLines($entry, $lines);

            $this->events->record($organization, 'accounting.entry_edited', [
                'before' => $before,
                'booked_on' => $entry->booked_on->toDateString(),
                'memo' => $entry->memo,
                'debit' => $entry->debitTotal()->getAmount(),
                'credit' => $entry->creditTotal()->getAmount(),
                'source_key' => $entry->source_key,
            ], $entry, $actor);

            return $entry;
        });
    }

    /** Arbeitsstand als geprüft markieren (Vorstufe der Festschreibung). */
    public function markReady(AccountingEntry $entry): AccountingEntry {
        $this->assertMutable($entry);
        $entry->update(['status' => AccountingEntryStatus::Ready]);

        return $entry->refresh();
    }

    /**
     * Festschreiben. Danach ist die Buchung fachlich unveränderlich.
     *
     * @throws ValidationException wenn ein Guard greift
     */
    public function post(AccountingEntry $entry, User $actor): AccountingEntry {
        return $this->postEntry($entry, $actor, checkFourEyes: true);
    }

    /** Ohne Vier-Augen-Prüfung nur für das automatische Storno (siehe reverse()). */
    private function postEntry(AccountingEntry $entry, User $actor, bool $checkFourEyes): AccountingEntry {
        $this->assertMutable($entry);
        if ($checkFourEyes) {
            $this->assertFourEyes($entry, $actor);
        }

        $organization = $this->organizationOf($entry);
        $period = $this->assertPostingPossible($entry, $organization);

        return DB::transaction(function () use ($entry, $actor, $organization, $period): AccountingEntry {
            // **Erneut lesen, gesperrt** (Sicherheitsscan 2026-08-23, S-31).
            // Die Prüfungen oben liefen auf dem übergebenen — womöglich
            // veralteten — Modell. Zwei gleichzeitige Festschreibungen kamen
            // beide durch; die Nummernsperre serialisiert nur die Vergabe, und
            // der zweite Lauf überschrieb die Zeile mit N+1. Ergebnis: eine
            // **Lücke in der lückenlosen Journalnummerierung** — für einen
            // GoBD-Prüfer ein Befund.
            $this->lockAndAssertMutable($entry);

            $entry->forceFill([
                'accounting_period_id' => $period->id,
                'accounting_fiscal_year_id' => $period->accounting_fiscal_year_id,
                'journal_no' => $this->nextJournalNumber($organization),
                'status' => AccountingEntryStatus::Posted,
                'posted_by' => $actor->id,
                'posted_at' => now(),
            ])->save();

            $this->events->record($organization, 'accounting.entry_posted', [
                'journal_no' => $entry->journal_no,
                'booked_on' => $entry->booked_on->toDateString(),
                'debit' => $entry->debitTotal()->getAmount(),
                'credit' => $entry->creditTotal()->getAmount(),
                'source_key' => $entry->source_key,
            ], $entry, $actor);

            // Offene Posten entstehen AUS der Festbuchung — in derselben
            // Transaktion, sonst gäbe es einen Moment mit Buchung ohne OPOS.
            $this->openItems->applyEntry($entry);

            if ($entry->reverses_entry_id !== null) {
                $this->completeReversal($entry, $organization, $actor);
            }

            // Beim Aufruf aufgelöst: die Dienste hängen selbst an diesem hier.
            app(RecurringAccountingService::class)->completeFromEntry($entry);
            app(VatSpecialPrepaymentService::class)->completeFromEntry($entry);

            return $entry->refresh();
        });
    }

    /**
     * Entwurf anlegen und in einem Zug festschreiben.
     *
     * @param  EntryDraftData  $data
     */
    public function postDirect(Organization $organization, array $data, User $actor): AccountingEntry {
        // Atomar: scheitert das Festschreiben (z. B. Buchungshoheit), bleibt
        // kein verwaister Entwurf zurück.
        return DB::transaction(function () use ($organization, $data, $actor): AccountingEntry {
            $entry = $this->draft($organization, $data, $actor);

            return $entry->status->isPosted() ? $entry : $this->post($entry, $actor);
        });
    }

    /**
     * Buchung eines Fachvorgangs (Skonto, Ausbuchung, Klärung, Umbuchung,
     * Startsalden, Sondervorauszahlung — Phase 137, E9).
     *
     * Ohne Vier-Augen-Prinzip wie {@see self::postDirect()}. Mit ihm entsteht
     * ein geprüfter Entwurf in der Buchungs-Inbox, den eine zweite Person
     * festschreibt; die fachliche Folge hängt am Snapshot und greift erst in
     * {@see self::post()}. Das Journal („anlegen und festschreiben") bleibt bei
     * postDirect() und damit gesperrt (S-30).
     *
     * Die Festschreibungsprüfungen laufen schon hier, damit kein Entwurf
     * entsteht, den niemand festschreiben kann.
     *
     * @param  EntryDraftData  $data
     */
    public function postDirectOrSubmit(Organization $organization, array $data, User $actor, DirectBookingKind $kind): AccountingEntry {
        $data['snapshot'] = [...($data['snapshot'] ?? []), DirectBookingKind::SNAPSHOT_KEY => $kind->value];

        if (! $this->fourEyesActive()) {
            return $this->postDirect($organization, $data, $actor);
        }

        return DB::transaction(function () use ($organization, $data, $actor): AccountingEntry {
            $entry = $this->draft($organization, $data, $actor);
            if (! $entry->status->isMutable()) {
                return $entry;
            }

            $this->assertPostingPossible($entry, $organization);

            return $entry->status === AccountingEntryStatus::Ready ? $entry : $this->markReady($entry);
        });
    }

    /**
     * Entwürfe aus Fachvorgängen, die auf die Freigabe warten (E9).
     *
     * @return Collection<int, AccountingEntry>
     */
    public function pendingDirectBookings(Organization $organization): Collection {
        return AccountingEntry::query()
            ->where('organization_id', $organization->id)
            ->whereIn('status', [AccountingEntryStatus::Draft->value, AccountingEntryStatus::Ready->value])
            ->whereNotNull('snapshot->' . DirectBookingKind::SNAPSHOT_KEY)
            ->with('lines')
            ->orderBy('booked_on')
            ->orderBy('id')
            ->get();
    }

    /**
     * Storno als echte Gegenbuchung: Soll und Haben getauscht, Bezug in beide
     * Richtungen, Pflichtbegründung. Das Original bleibt inhaltlich stehen.
     *
     * Bei aktivem Vier-Augen-Prinzip wartet die Gegenbuchung als Entwurf auf
     * die Freigabe (E23); Original und offene Posten ändern sich erst in
     * post(). `$automatic` bucht immer sofort — nur für das Aufheben einer
     * Zahlungszuordnung ({@see \App\Observers\PaymentAllocationAccountingObserver}).
     */
    public function reverse(AccountingEntry $entry, string $reason, User $actor, ?CarbonImmutable $bookedOn = null, bool $automatic = false): AccountingEntry {
        if ($entry->status !== AccountingEntryStatus::Posted) {
            throw ValidationException::withMessages([
                'status' => (string) __('accounting.ledger.error.reverse_not_posted'),
            ]);
        }

        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages([
                'reversal_reason' => (string) __('accounting.ledger.error.reversal_reason_required'),
            ]);
        }

        $organization = $this->organizationOf($entry);
        $bookedOn ??= $this->reversalDate($organization, $entry);
        $entry->load('lines');

        return DB::transaction(function () use ($entry, $reason, $actor, $organization, $bookedOn, $automatic): AccountingEntry {
            // Zwei gleichzeitige Stornos erzeugten zwei Gegenbuchungen — das
            // Konto war um den Betrag doppelt entlastet, und
            // `reversed_by_entry_id` zeigte nur auf eine davon (S-31).
            $this->lockPostedOrFail((int) $entry->id);
            $this->openItems->assertReversible($entry);

            $pending = $this->pendingReversalOf($entry);
            if ($pending instanceof AccountingEntry) {
                if (! $automatic) {
                    throw ValidationException::withMessages([
                        'status' => (string) __('accounting.ledger.error.reversal_pending'),
                    ]);
                }

                // Die Zuordnung ist weg — das automatische Storno überholt den wartenden von Hand.
                $this->discard($pending, $actor);
            }

            $lines = $entry->lines->map(fn (AccountingEntryLine $line): array => [
                // Gespiegelt: aus Soll wird Haben.
                'accounting_account_id' => $line->accounting_account_id,
                'debit' => $line->credit?->getAmount() ?? '0.00',
                'credit' => $line->debit?->getAmount() ?? '0.00',
                'accounting_tax_code_id' => $line->accounting_tax_code_id,
                // Der Steuerbetrag trägt das Vorzeichen seiner Wirkung; das Storno hebt ihn auf (USt-Kennziffern).
                'tax_amount' => $line->tax_amount !== null ? NumberHelper::negatePrecise($line->tax_amount->getAmount()) : null,
                'counterparty_type' => $line->counterparty_type,
                'counterparty_id' => $line->counterparty_id,
                'project_id' => $line->project_id,
                'asset_id' => $line->asset_id,
                'cost_center_id' => $line->cost_center_id,
                'cost_group' => $line->cost_group,
                'memo' => $line->memo,
            ])->all();

            $reversal = $this->draft($organization, [
                'booked_on' => $bookedOn,
                'document_on' => $entry->document_on !== null ? CarbonImmutable::parse($entry->document_on) : null,
                'memo' => (string) __('accounting.ledger.reversal_memo', ['no' => (string) $entry->journal_no]),
                'document_reference' => $entry->document_reference,
                'source_key' => $entry->source_key !== null ? 'reversal:' . $entry->id : null,
                'snapshot' => [
                    'reverses' => $entry->journal_no,
                    'reason' => $reason,
                    DirectBookingKind::SNAPSHOT_KEY => DirectBookingKind::Reversal->value,
                ],
                'reverses_entry_id' => (int) $entry->id,
                'lines' => $lines,
            ], $actor);

            if (! $automatic && $this->fourEyesActive()) {
                $this->assertPostingPossible($reversal, $organization);

                return $this->markReady($reversal);
            }

            $reversal = $this->postEntry($reversal, $actor, checkFourEyes: ! $automatic);
            $entry->refresh();

            return $reversal;
        });
    }

    /** Wartender Storno-Entwurf einer Buchung (E23) — je Buchung höchstens einer. */
    public function pendingReversalOf(AccountingEntry $entry): ?AccountingEntry {
        return AccountingEntry::query()
            ->where('organization_id', $entry->organization_id)
            ->where('reverses_entry_id', $entry->id)
            ->whereIn('status', [AccountingEntryStatus::Draft->value, AccountingEntryStatus::Ready->value])
            ->first();
    }

    /**
     * Entwurf verwerfen (E24, MVP-1556). Der Entwurf wird gelöscht; was ihn
     * ausgelöst hat, steht danach wieder offen: Posten, Bankumsatz,
     * Sondervorauszahlung, Startsalden und Original eines Stornos lesen ihren
     * Stand aus der Buchung, ein Inbox-Vorschlag hat seine Quelle und erscheint
     * neu. Der Lauf einer Buchungsvorlage gilt als übersprungen — die Periode
     * ist entschieden, die nächste läuft normal. Festbuchungen sind unantastbar.
     *
     * @throws ValidationException
     */
    public function discard(AccountingEntry $entry, User $actor): void {
        if (! $entry->status->isMutable()) {
            throw ValidationException::withMessages([
                'status' => (string) __('accounting.ledger.error.discard_not_allowed'),
            ]);
        }

        $kind = DirectBookingKind::of($entry);
        $organization = $this->organizationOf($entry);

        DB::transaction(function () use ($entry, $actor, $organization, $kind): void {
            // Gesperrt: Eine gleichzeitige Freigabe gewinnt oder scheitert hier, nie beides.
            $this->lockAndAssertMutable($entry);
            $entry->load('lines');

            $this->events->record($organization, 'accounting.entry_discarded', [
                'kind' => $kind?->value,
                'memo' => $entry->memo,
                'booked_on' => $entry->booked_on->toDateString(),
                'debit' => $entry->debitTotal()->getAmount(),
                'source_key' => $entry->source_key,
                'created_by' => $entry->created_by,
            ], $entry, $actor);

            // Ohne ihre Buchung ist die Umbuchung kein Vorgang mehr; die
            // Kopplung ihrer Belege fällt mit ihr.
            AccountingTransfer::query()
                ->where('organization_id', $organization->id)
                ->where('accounting_entry_id', $entry->id)
                ->get()
                ->each(fn (AccountingTransfer $transfer): ?bool => $transfer->delete());

            app(RecurringAccountingService::class)->skipFromDiscardedEntry($entry);
            $this->reopenBankTransaction($entry, $actor);

            // Zeilen folgen per Fremdschlüssel (cascade).
            $entry->delete();
        });
    }

    /**
     * Verworfene Direktbuchung eines Bankumsatzes aufs Sachkonto: Hat sie den
     * Umsatz beiseitegelegt, steht er wieder offen — sonst verschwände er aus
     * dem Abgleich, ohne gebucht zu sein.
     */
    private function reopenBankTransaction(AccountingEntry $entry, User $actor): void {
        $snapshot = is_array($entry->snapshot) ? $entry->snapshot : [];
        if (DirectBookingKind::of($entry) !== DirectBookingKind::BankDirect
            || ($snapshot['bank_direct']['set_aside'] ?? false) !== true
            || ! MorphMap::is($entry->source_type, BankTransaction::class)) {
            return;
        }

        $transaction = BankTransaction::query()->where('organization_id', $entry->organization_id)->find($entry->source_id);
        // „Zugeordnet“ mit Zuordnungen heißt hier: Die verworfene Buchung trug den Rest.
        if ($transaction instanceof BankTransaction
            && ($transaction->match_status === MatchStatus::Ignored || $transaction->match_status === MatchStatus::Matched)) {
            app(ReconciliationService::class)->reopen($transaction, $actor);
        }
    }

    /**
     * Folge eines festgeschriebenen Stornos: Original auf „storniert“,
     * Nachweis, offene Posten zurück. Sitzt in post(), damit sie bei
     * Vier-Augen erst mit der Freigabe greift (E23).
     */
    private function completeReversal(AccountingEntry $reversal, Organization $organization, User $actor): void {
        $original = $this->lockPostedOrFail((int) $reversal->reverses_entry_id);
        $snapshot = is_array($reversal->snapshot) ? $reversal->snapshot : [];
        $reason = (string) ($snapshot['reason'] ?? '');

        // Einzige erlaubte Änderung an einer Festbuchung (Guard im Modell).
        $original->forceFill([
            'status' => AccountingEntryStatus::Reversed,
            'reversed_by_entry_id' => $reversal->id,
            'reversal_reason' => $reason,
        ])->save();

        $this->events->record($organization, 'accounting.entry_reversed', [
            'journal_no' => $original->journal_no,
            'reversal_journal_no' => $reversal->journal_no,
            'reason' => $reason,
        ], $original, $actor);

        // Der Storno nimmt auch die OPOS-Wirkung zurück: erzeugte Posten
        // werden ausgebucht, geleistete Ausgleiche gegengebucht.
        $this->openItems->reverseEntry($original, $reversal);
    }

    /**
     * Eröffnungsbuchung zum Startdatum: Salden und offene Posten des
     * Altbestands. Sie ist eine gewöhnliche Buchung mit eigener Quelle —
     * damit greifen dieselben Guards wie überall sonst.
     *
     * @param  array<int, array<string, mixed>>  $lines
     */
    public function openingBalance(Organization $organization, array $lines, User $actor): AccountingEntry {
        $profile = AccountingProfile::query()->where('organization_id', $organization->id)->first();
        if (! $profile instanceof AccountingProfile || $profile->starts_on === null) {
            throw ValidationException::withMessages([
                'starts_on' => (string) __('accounting.ledger.preflight.starts_on_missing'),
            ]);
        }

        return $this->postDirectOrSubmit($organization, [
            'booked_on' => CarbonImmutable::parse($profile->starts_on),
            'memo' => (string) __('accounting.ledger.opening_memo'),
            'source_key' => AccountingEntry::OPENING_BALANCE_KEY,
            'lines' => $lines,
        ], $actor, DirectBookingKind::OpeningBalance);
    }

    /** Geltende Buchung zu einem Idempotenzschlüssel, siehe {@see activeEntriesForSources()}. */
    public function activeEntryForSource(Organization $organization, ?string $sourceKey): ?AccountingEntry {
        if ($sourceKey === null || $sourceKey === '') {
            return null;
        }

        return $this->activeEntriesForSources($organization, [$sourceKey])[$sourceKey] ?? null;
    }

    /**
     * Geltende Buchungen zu mehreren Schlüsseln, je Schlüssel höchstens eine.
     *
     * Für Listen gedacht: Die Bestandsseiten fragen ihren Buchungsstand ab,
     * ohne je Zeile eine eigene Abfrage abzusetzen. Nach einem Storno gilt
     * die Neubuchung (`#2`, `#3` …) oder die Rücknahme des Stornos — sonst
     * böte jeder weitere Lauf die Quelle erneut an.
     *
     * @param  list<string>  $sourceKeys
     * @return array<string, AccountingEntry>
     */
    public function activeEntriesForSources(Organization $organization, array $sourceKeys): array {
        $keys = array_values(array_filter(array_unique($sourceKeys), static fn (string $key): bool => $key !== ''));
        if ($keys === []) {
            return [];
        }

        $active = [];
        $first = AccountingEntry::query()
            ->where('organization_id', $organization->id)
            ->whereIn('source_key', $keys)
            ->get();
        foreach ($first as $entry) {
            $key = (string) $entry->source_key;
            // Ohne Storno gibt es keine Nachfolger: `#2` entsteht erst, wenn der Schlüssel vergeben ist.
            $live = $entry->status === AccountingEntryStatus::Reversed ? $this->liveEntryOfFamily($organization, $key, $entry) : $entry;
            if ($live instanceof AccountingEntry) {
                $active[$key] = $live;
            }
        }

        return $active;
    }

    private function liveEntryOfFamily(Organization $organization, string $sourceKey, AccountingEntry $first): ?AccountingEntry {
        $successors = AccountingEntry::query()
            ->where('organization_id', $organization->id)
            ->whereLikeEscaped('source_key', $sourceKey . '#', 'prefix')
            ->orderByDesc('id')
            ->get();

        foreach ([...$successors->all(), $first] as $entry) {
            $live = $this->liveEntry($entry);
            if ($live instanceof AccountingEntry) {
                return $live;
            }
        }

        return null;
    }

    /** Die Buchung selbst, solange sie gilt; ist ihr Storno zurückgenommen, dessen Rücknahme. */
    private function liveEntry(AccountingEntry $entry): ?AccountingEntry {
        $reversals = 0;
        while ($entry->status === AccountingEntryStatus::Reversed) {
            $next = AccountingEntry::query()->where('organization_id', $entry->organization_id)->find($entry->reversed_by_entry_id);
            if (! $next instanceof AccountingEntry) {
                return null;
            }
            $entry = $next;
            $reversals++;
        }

        return $reversals % 2 === 0 ? $entry : null;
    }

    /**
     * Freier Idempotenzschlüssel. Nach einem Storno darf dieselbe Quelle neu
     * gebucht werden — dann mit Zähler-Suffix, damit die stornierte Buchung
     * ihren Schlüssel behält (sie ist unveränderlich).
     */
    private function availableSourceKey(Organization $organization, ?string $sourceKey): ?string {
        if ($sourceKey === null || $sourceKey === '') {
            return null;
        }

        $candidate = $sourceKey;
        $attempt = 1;
        while (AccountingEntry::query()
            ->where('organization_id', $organization->id)
            ->where('source_key', $candidate)
            ->exists()) {
            $attempt++;
            $candidate = $sourceKey . '#' . $attempt;
        }

        return $candidate;
    }

    /**
     * Kostenstelle einer Zeile nachtragen (Feature 142, MVP-709).
     *
     * Nur an Entwürfen: Eine festgeschriebene Buchung bleibt unveränderlich —
     * auch in ihren Analysebezügen. Wer die Kostenstelle einer Festbuchung
     * ändern will, storniert und bucht neu.
     */
    public function assignCostCenter(AccountingEntryLine $line, ?int $costCenterId): AccountingEntryLine {
        $entry = $line->entry;
        if (! $entry instanceof AccountingEntry) {
            throw ValidationException::withMessages([
                'lines' => (string) __('accounting.ledger.error.entry_without_organization'),
            ]);
        }
        $this->assertMutable($entry);

        $line->update(['cost_center_id' => $this->ownCostCenterId((int) $entry->organization_id, $costCenterId)]);

        return $line->refresh();
    }

    /**
     * Kostenstelle gehört zur Organisation der Buchung — sonst wäre die
     * Dimension ein Weg, fremde Stammdaten in ein Journal zu ziehen.
     */
    private function ownCostCenterId(int $organizationId, mixed $raw): ?int {
        if ($raw === null || $raw === '' || (int) $raw === 0) {
            return null;
        }

        $exists = CostCenter::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->whereKey((int) $raw)
            ->exists();
        if (! $exists) {
            throw ValidationException::withMessages([
                'lines' => (string) __('accounting.ledger.error.unknown_cost_center'),
            ]);
        }

        return (int) $raw;
    }

    /** @param array<int, array<string, mixed>> $lines */
    private function replaceLines(AccountingEntry $entry, array $lines): void {
        $no = 1;
        foreach ($lines as $line) {
            AccountingEntryLine::query()->create([
                'organization_id' => $entry->organization_id,
                'accounting_entry_id' => $entry->id,
                'line_no' => $no++,
                'accounting_account_id' => $line['accounting_account_id'],
                'debit' => $line['debit'] ?? '0.00',
                'credit' => $line['credit'] ?? '0.00',
                'currency' => $entry->currency,
                'accounting_tax_code_id' => $line['accounting_tax_code_id'] ?? null,
                'tax_amount' => $line['tax_amount'] ?? null,
                'counterparty_type' => $this->counterpartyAlias(isset($line['counterparty_type']) ? (string) $line['counterparty_type'] : null),
                'counterparty_id' => $line['counterparty_id'] ?? null,
                'project_id' => $line['project_id'] ?? null,
                'asset_id' => $line['asset_id'] ?? null,
                'cost_center_id' => $this->ownCostCenterId((int) $entry->organization_id, $line['cost_center_id'] ?? null),
                'cost_group' => $line['cost_group'] ?? null,
                'memo' => self::clip($line['memo'] ?? null, 191),
            ]);
        }
    }

    /** Belegbezug und Zeilentext kommen aus Fremdquellen (Verwendungszweck, Lieferantenname) und sprengten sonst die Spalte. */
    private static function clip(mixed $value, int $length): ?string {
        return $value === null || $value === '' ? null : StringHelper::truncate((string) $value, $length, '…');
    }

    /** Morph-Alias der Gegenpartei; Aufrufer dürfen Alias oder Klassennamen liefern (MVP-860). */
    private function counterpartyAlias(?string $type): ?string {
        if ($type === null || $type === '') {
            return null;
        }
        $class = MorphMap::classFor($type);
        if ($class === null) {
            throw new InvalidArgumentException("Unbekannter Gegenpartei-Typ [{$type}].");
        }

        return MorphMap::alias($class);
    }

    /**
     * Buchung in der laufenden Transaktion sperren und Zustand erneut prüfen.
     *
     * `lockForUpdate()` hält die Zeile bis zum Commit; der zweite Request
     * wartet und sieht dann den echten Zustand statt seines veralteten
     * Modells. Der Model-Guard allein half nicht: er vergleicht gegen
     * `getOriginal('status')`, also gegen den Stand, den das stale Modell beim
     * Laden hatte.
     */
    private function lockAndAssertMutable(AccountingEntry $entry): void {
        $fresh = AccountingEntry::query()
            ->withoutGlobalScopes()
            ->whereKey($entry->getKey())
            ->lockForUpdate()
            ->first();

        if (! $fresh instanceof AccountingEntry || ! $fresh->status->isMutable()) {
            throw ValidationException::withMessages([
                'status' => (string) __('accounting.ledger.error.entry_frozen'),
            ]);
        }
    }

    /**
     * Wie {@see lockAndAssertMutable()}, aber für den Storno: festgeschrieben
     * und noch nicht storniert. Liefert die gesperrte, frische Buchung.
     */
    private function lockPostedOrFail(int $entryId): AccountingEntry {
        $fresh = AccountingEntry::query()
            ->withoutGlobalScopes()
            ->whereKey($entryId)
            ->lockForUpdate()
            ->first();

        if (! $fresh instanceof AccountingEntry
            || $fresh->status !== AccountingEntryStatus::Posted
            || $fresh->reversed_by_entry_id !== null) {
            throw ValidationException::withMessages([
                'status' => (string) __('accounting.ledger.error.reverse_not_posted'),
            ]);
        }

        return $fresh;
    }

    /**
     * Vier-Augen-Prinzip: wer vorbereitet hat, schreibt nicht selbst fest.
     *
     * **Hier statt nur in der Buchungs-Inbox** (Sicherheitsscan 2026-08-23,
     * S-30). Die Prüfung saß allein in `PostingInboxService::post()` — die
     * Journal-Routen (`journal.post`, `journal.store` mit `post=1`) rufen
     * diesen Dienst aber direkt auf. Eine in der Inbox vorbereitete Buchung
     * ist eine gewöhnliche Journalzeile: dieselbe Person öffnete sie im
     * Journal und schrieb sie dort fest. Die Kontrolle war damit eine
     * Empfehlung. `post()` ist die einzige Stelle, durch die jede
     * Festschreibung läuft — hier gehört sie hin.
     */
    private function assertFourEyes(AccountingEntry $entry, User $actor): void {
        if ($this->awaitsSecondPerson($entry, $actor)) {
            throw ValidationException::withMessages([
                'four_eyes' => (string) __('accounting.inbox.error.four_eyes'),
            ]);
        }
    }

    /** Vier-Augen: Wer die Buchung vorbereitet hat, schreibt sie nicht fest. */
    public function awaitsSecondPerson(AccountingEntry $entry, User $actor): bool {
        return $this->fourEyesActive()
            && $entry->created_by !== null
            && (int) $entry->created_by === (int) $actor->id;
    }

    // Direkt über die Einstellung, nicht über den Inbox-Dienst: der hängt
    // selbst von diesem hier ab.
    private function fourEyesActive(): bool {
        return (bool) \App\Support\Setting::get(PostingInboxService::FOUR_EYES_KEY, false);
    }

    private function assertMutable(AccountingEntry $entry): void {
        if (! $entry->status->isMutable()) {
            throw ValidationException::withMessages([
                'status' => (string) __('accounting.ledger.error.entry_frozen'),
            ]);
        }
    }

    /**
     * Prüfungen 1–5 der Festschreibung (siehe Klassenkommentar).
     *
     * @throws ValidationException wenn ein Guard greift
     */
    private function assertPostingPossible(AccountingEntry $entry, Organization $organization): AccountingPeriod {
        $bookedOn = CarbonImmutable::parse($entry->booked_on)->startOfDay();

        // 1. Buchungshoheit am Buchungsdatum — nicht "heute".
        $this->sovereignty->assertLocalPostingAllowed($organization, $bookedOn);

        // 2. Periode offen? (Die Periode kann sich seit dem Entwurf geändert haben.)
        $period = $this->periodOrFail($organization, $bookedOn);
        if (! $period->status->acceptsPostings()) {
            throw ValidationException::withMessages([
                'booked_on' => (string) __('accounting.ledger.error.period_closed', [
                    'period' => $period->starts_on->format(\App\Support\Formats::date()),
                ]),
            ]);
        }

        $entry->load('lines.account');
        $this->assertPostable($entry, $organization);

        return $period;
    }

    /** Fachliche Prüfungen vor der Festschreibung. */
    private function assertPostable(AccountingEntry $entry, Organization $organization): void {
        if ($entry->lines->count() < 2) {
            throw ValidationException::withMessages([
                'lines' => (string) __('accounting.ledger.error.needs_two_lines'),
            ]);
        }

        $base = $this->baseCurrency($organization);
        foreach ($entry->lines as $line) {
            $account = $line->account;
            if ($account === null || (int) $account->organization_id !== (int) $organization->id) {
                throw ValidationException::withMessages([
                    'lines' => (string) __('accounting.ledger.error.unknown_account'),
                ]);
            }

            if (! $account->is_active) {
                throw ValidationException::withMessages([
                    'lines' => (string) __('accounting.ledger.error.inactive_account', ['account' => $account->displayLabel()]),
                ]);
            }

            if ($account->is_cost_center_required && $line->cost_center_id === null) {
                throw ValidationException::withMessages([
                    'lines' => (string) __('accounting.ledger.error.cost_center_required', ['account' => $account->displayLabel()]),
                ]);
            }

            if ($line->currency !== $base) {
                throw ValidationException::withMessages([
                    'lines' => (string) __('accounting.ledger.error.foreign_currency_line', ['currency' => $base->value]),
                ]);
            }

            // Genau eine Seite je Zeile — sonst ist die Zeile keine Buchung,
            // sondern eine Rechnung, die niemand nachvollziehen kann.
            $debit = $line->debit ?? Money::zero($base);
            $credit = $line->credit ?? Money::zero($base);
            if ($debit->isNegative() || $credit->isNegative()) {
                throw ValidationException::withMessages([
                    'lines' => (string) __('accounting.ledger.error.negative_amount'),
                ]);
            }
            if (! $debit->isZero() && ! $credit->isZero()) {
                throw ValidationException::withMessages([
                    'lines' => (string) __('accounting.ledger.error.both_sides'),
                ]);
            }
        }

        if (! $entry->isBalanced()) {
            throw ValidationException::withMessages([
                'lines' => (string) __('accounting.ledger.error.unbalanced', [
                    'debit' => $entry->debitTotal()->format(),
                    'credit' => $entry->creditTotal()->format(),
                ]),
            ]);
        }
    }

    private function periodOrFail(Organization $organization, CarbonImmutable $date): AccountingPeriod {
        $period = $this->fiscalYears->periodFor($organization, $date);
        if (! $period instanceof AccountingPeriod) {
            throw ValidationException::withMessages([
                'booked_on' => (string) __('accounting.ledger.error.no_period', [
                    'date' => $date->format(\App\Support\Formats::date()),
                ]),
            ]);
        }

        return $period;
    }

    /**
     * Nächste Journalnummer. Die Profilzeile der Organisation dient als
     * Sperranker (Muster CashBookService::lockRegister) — zwei gleichzeitige
     * Festschreibungen können so nicht dieselbe Nummer ziehen.
     */
    private function nextJournalNumber(Organization $organization): int {
        DB::table('accounting_profiles')
            ->where('organization_id', $organization->id)
            ->lockForUpdate()
            ->first();

        $max = AccountingEntry::query()
            ->where('organization_id', $organization->id)
            ->max('journal_no');

        return (int) $max + 1;
    }

    /** Buchungsdatum der Gegenbuchung: Originaltag, wenn dessen Periode noch offen ist. */
    private function reversalDate(Organization $organization, AccountingEntry $entry): CarbonImmutable {
        $original = CarbonImmutable::parse($entry->booked_on);
        $period = $this->fiscalYears->periodFor($organization, $original);

        if ($period instanceof AccountingPeriod && $period->status->acceptsPostings()) {
            return $original;
        }

        return Tz::today($organization);
    }

    /** Basiswährung der Organisation — der erste Schnitt führt genau eine. */
    public function baseCurrency(Organization $organization): CurrencyCode {
        $profile = AccountingProfile::query()->where('organization_id', $organization->id)->first();

        return $profile instanceof AccountingProfile ? $profile->base_currency : CurrencyCode::Euro;
    }

    /**
     * Organisation der Buchung. Eine Buchung ohne Mandant wäre ein Datenfehler,
     * kein Sonderfall — deshalb hier hart statt still weiterlaufend.
     */
    private function organizationOf(AccountingEntry $entry): Organization {
        $organization = $entry->organization;
        if (! $organization instanceof Organization) {
            throw ValidationException::withMessages([
                'organization' => (string) __('accounting.ledger.error.entry_without_organization'),
            ]);
        }

        return $organization;
    }
}
