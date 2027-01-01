<?php
/*
 * Created on   : Thu Aug 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PaymentRunService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Billing\Sepa;

use App\Enums\Document\DocumentType;
use App\Enums\Finance\{MandateKind, PaymentRunKind, PaymentRunStatus};
use App\Enums\Invoicing\IncomingEInvoiceStatus;
use App\Enums\Invoicing\{InvoiceStatus, RetentionStatus};
use App\Models\Finance\{BankAccount, PaymentRun, PaymentRunItem, SepaMandate};
use App\Models\Finance\IncomingInvoiceRetention;
use App\Models\Invoicing\{IncomingEInvoice, Invoice};
use App\Models\Platform\User;
use App\Services\Billing\FinancialFormatsSupport;
use App\Services\Document\DocumentService;
use App\Services\Invoicing\DunningService;
use App\Services\Invoicing\Mail\IncomingInvoiceMailTrust;
use App\Support\{Formats, Setting, Tz};
use Carbon\CarbonImmutable;
use CommonToolkit\Enums\CurrencyCode;
use CommonToolkit\Helper\Data\{CryptoHelper, NumberHelper};
use CommonToolkit\ValueObjects\Money;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Zahllauf-Domäne (Feature 120, MVP-609).
 *
 * Drei Schritte, drei Zustände: zusammenstellen (Entwurf), freigeben
 * (Vier-Augen-Prinzip), exportieren (Datei). Der Export ist idempotent — die
 * einmal erzeugte Datei bleibt die Wahrheit, ein zweiter Abruf liefert
 * dieselbe zurück und nicht eine neue mit anderer Message-ID.
 */
class PaymentRunService {
    public function __construct(
        private readonly PaymentProposalService $proposals,
        private readonly DocumentService $documents,
        private readonly SepaFileBuilder $files,
        private readonly PendingRunPayments $pending,
        private readonly DunningService $dunning,
    ) {}

    /**
     * Zahllauf aus ausgewählten Eingangsrechnungen erzeugen. Was gesperrt oder nicht zahlbar ist, bleibt draußen
     * ({@see omitted()}); ohne eine einzige Position entsteht kein Lauf.
     *
     * @param list<int> $incomingIds
     * @param list<int> $retentionIds freigegebene Einbehalte (MVP-953)
     */
    public function createFromProposals(
        BankAccount $account,
        User $actor,
        array $incomingIds,
        ?CarbonImmutable $executionDate = null,
        ?string $label = null,
        array $retentionIds = [],
    ): PaymentRun {
        if ($incomingIds === [] && $retentionIds === []) {
            throw new RuntimeException((string) __('sepa.error.no_positions'));
        }

        return DB::transaction(function () use ($account, $actor, $incomingIds, $executionDate, $label, $retentionIds): PaymentRun {
            $run = PaymentRun::query()->create([
                'organization_id' => $account->organization_id,
                'bank_account_id' => $account->id,
                'kind' => PaymentRunKind::CreditTransfer->value,
                'status' => PaymentRunStatus::Draft->value,
                'label' => $label,
                'execution_date' => $executionDate ?? Tz::today(),
                'created_by' => $actor->id,
            ]);

            // Unter Zeilensperre: zwei gleichzeitige Läufe nähmen sonst dieselbe Rechnung auf
            // (Sicherheitsaudit 2026-10-04, li-2).
            $invoices = IncomingEInvoice::query()->whereIn('id', $incomingIds)->lockForUpdate()->get();
            $holding = $this->pending->holdingAmong($invoices);
            $payDay = $run->executionDay();

            foreach ($invoices as $invoice) {
                if ($this->unselectable($invoice, $holding) !== null) {
                    continue;
                }
                $proposal = $this->proposals->proposalFor($invoice, $payDay);
                if ($proposal['blocked'] !== null) {
                    // Eine Position ohne IBAN würde die ganze Datei unbrauchbar
                    // machen — lieber sie gar nicht erst aufnehmen.
                    continue;
                }

                PaymentRunItem::query()->create([
                    'organization_id' => $run->organization_id,
                    'payment_run_id' => $run->id,
                    'incoming_einvoice_id' => $invoice->id,
                    'supplier_id' => $proposal['supplier']?->id,
                    'party_name' => mb_substr($this->proposals->payeeName($invoice, $proposal['supplier']), 0, 70),
                    'iban' => $proposal['iban'],
                    'bic' => $proposal['bic'],
                    'amount' => $proposal['amount'],
                    'gross_amount' => $proposal['gross'],
                    'discount_percent' => $proposal['discount_percent'],
                    'deduction_reason' => implode(' · ', array_filter([
                        $proposal['retained'] > 0 ? (string) __('sepa.retention.deduction') : null,
                        $proposal['paid'] > 0 ? (string) __('sepa.partial_payment.deduction') : null,
                    ])) ?: null,
                    'reference' => $this->reference($invoice),
                    'end_to_end_id' => SepaText::identifier($invoice->invoice_number),
                ]);

                $invoice->forceFill(['paid_in_run_id' => $run->id])->save();
            }

            $this->addRetentionItems($run, $retentionIds);

            if ($run->items()->count() === 0) {
                $omitted = $this->omitted($run, $incomingIds, $retentionIds);
                throw new RuntimeException($omitted === []
                    ? (string) __('sepa.error.no_positions')
                    : (string) __('sepa.error.nothing_payable', ['list' => self::omittedList($omitted)]));
            }

            return $this->recalculate($run);
        });
    }

    /**
     * Gewählte Rechnungen und Einbehalte, die nicht im Lauf stehen, mit ihrem Grund (`sepa.blocked.*`).
     *
     * @param  list<int>  $incomingIds
     * @param  list<int>  $retentionIds
     * @return list<array{number: string, reason: string}>
     */
    public function omitted(PaymentRun $run, array $incomingIds, array $retentionIds = []): array {
        $items = $run->items()->get(['incoming_einvoice_id', 'incoming_invoice_retention_id']);
        $invoices = IncomingEInvoice::query()
            ->whereIn('id', array_diff($incomingIds, $items->pluck('incoming_einvoice_id')->filter()->map(intval(...))->all()))
            ->get();
        $holding = $this->pending->holdingAmong($invoices);
        $payDay = $run->executionDay();

        $omitted = [];
        foreach ($invoices as $invoice) {
            $reason = $this->unselectable($invoice, $holding) ?? $this->proposals->proposalFor($invoice, $payDay)['blocked'];
            if ($reason !== null) {
                $omitted[] = ['number' => (string) ($invoice->invoice_number ?? '—'), 'reason' => $reason];
            }
        }
        $retentions = IncomingInvoiceRetention::query()
            ->whereIn('id', array_diff($retentionIds, $items->pluck('incoming_invoice_retention_id')->filter()->map(intval(...))->all()))
            ->with('incomingEInvoice')
            ->get();
        foreach ($retentions as $retention) {
            $reason = $this->retentionOmission($retention);
            if ($reason !== null) {
                $omitted[] = [
                    'number' => (string) __('sepa.retention.reference', ['number' => (string) ($retention->incomingEInvoice->invoice_number ?? '—')]),
                    'reason' => $reason,
                ];
            }
        }

        return $omitted;
    }

    /** @param list<array{number: string, reason: string}> $omitted */
    public static function omittedList(array $omitted): string {
        return implode('; ', array_map(
            static fn (array $entry): string => $entry['number'] . ' (' . __('sepa.blocked.' . $entry['reason']) . ')',
            $omitted,
        ));
    }

    /** Lastschrifteinzug aus aktiven Mandaten (pain.008). */
    public function createDirectDebit(
        BankAccount $account,
        User $actor,
        SepaMandate $mandate,
        float $amount,
        string $reference,
        ?CarbonImmutable $executionDate = null,
        ?Invoice $invoice = null,
    ): PaymentRun {
        if (! $mandate->isUsable()) {
            throw new RuntimeException((string) __($mandate->isUsedUp() ? 'sepa.error.mandate_used_up' : 'sepa.error.mandate_unusable'));
        }
        if ($amount <= 0) {
            throw new RuntimeException((string) __('sepa.error.zero_amount'));
        }

        return DB::transaction(function () use ($account, $actor, $mandate, $amount, $reference, $executionDate, $invoice): PaymentRun {
            if ($invoice !== null) {
                $this->assertCollectable($invoice, $mandate, $amount);
            }
            $run = PaymentRun::query()->create([
                'organization_id' => $account->organization_id,
                'bank_account_id' => $account->id,
                'kind' => PaymentRunKind::DirectDebit->value,
                'status' => PaymentRunStatus::Draft->value,
                'execution_date' => $executionDate ?? $this->earliestCollection($mandate),
                'created_by' => $actor->id,
            ]);

            PaymentRunItem::query()->create([
                'organization_id' => $run->organization_id,
                'payment_run_id' => $run->id,
                'customer_id' => $mandate->customer_id,
                'sepa_mandate_id' => $mandate->id,
                'invoice_id' => $invoice?->id,
                'party_name' => mb_substr((string) ($mandate->customer->name ?? '—'), 0, 70),
                'iban' => $mandate->iban,
                'bic' => $mandate->bic,
                'amount' => round($amount, 2),
                'reference' => mb_substr($reference, 0, 140),
                'end_to_end_id' => SepaText::identifier($mandate->reference),
            ]);

            return $this->recalculate($run);
        });
    }

    /**
     * Einzug mit Rechnungsbezug: nur die offene Euro-Rechnung des Mandatskunden, höchstens ihr offener Betrag, und
     * nur solange kein anderer Lauf sie trägt — sonst zöge die zweite Datei denselben Betrag noch einmal ein.
     */
    private function assertCollectable(Invoice $invoice, SepaMandate $mandate, float $amount): void {
        // Unter Zeilensperre neu gelesen: zwei gleichzeitige Einzüge sähen sonst beide keinen Lauf.
        $invoice = Invoice::query()->whereKey($invoice->getKey())->lockForUpdate()->firstOrFail();
        if ((int) $invoice->customer_id !== (int) $mandate->customer_id
            || ! in_array($invoice->status, [InvoiceStatus::Issued, InvoiceStatus::PartiallyPaid], true)) {
            throw new RuntimeException((string) __('sepa.error.invoice_not_collectable'));
        }
        // Die Lastschrift lautet immer auf Euro; der Fremdbetrag würde sonst 1:1 eingezogen.
        if ($invoice->documentCurrency() !== CurrencyCode::Euro) {
            throw new RuntimeException((string) __('sepa.error.invoice_foreign_currency'));
        }
        $holding = $this->pending->runHolding($invoice);
        if ($holding !== null) {
            throw new RuntimeException((string) __('sepa.error.invoice_in_run', [
                'number' => (string) $invoice->number,
                'status' => $holding->status->label(),
                'date' => (string) $holding->execution_date?->format(Formats::date()),
            ]));
        }
        $open = $this->dunning->openAmount($invoice);
        if (Money::ofFloat($amount, CurrencyCode::Euro)->greaterThan($open)) {
            throw new RuntimeException((string) __('sepa.error.amount_exceeds_open', [
                'open' => NumberHelper::toGermanFormat($open->toFloat(), 2, withThousandsSeparator: true),
            ]));
        }
    }

    /**
     * Vorlauffrist: Erstlastschrift fünf, Folgelastschrift zwei Bankarbeitstage.
     * Bewusst konservativ — eine zu früh datierte Datei weist die Bank zurück.
     */
    public function earliestCollection(SepaMandate $mandate, ?CarbonImmutable $today = null): CarbonImmutable {
        $today = $today ?? Tz::today();

        return $today->addWeekdays($mandate->isFirstCollection() ? 5 : 2);
    }

    /** Position aus dem Entwurf nehmen — die Rechnung wird wieder zahlbar. */
    public function removeItem(PaymentRunItem $item): PaymentRun {
        $run = $item->run;
        if ($run === null || ! $run->isDraft()) {
            throw new RuntimeException((string) __('sepa.error.not_draft'));
        }

        DB::transaction(function () use ($item): void {
            $this->detachInvoice($item);
            $item->retention?->forceFill(['paid_in_run_id' => null])->save();
            $item->delete();
        });

        return $this->recalculate($run->refresh());
    }

    /**
     * Kürzung/Teilzahlung: Der Zahlbetrag darf unter den Rechnungsbetrag, aber
     * nie darüber — und nur mit Grund, sonst steht später eine Differenz da,
     * die niemand erklären kann.
     */
    public function adjustItem(PaymentRunItem $item, float $amount, ?string $reason): PaymentRunItem {
        $run = $item->run;
        if ($run === null || ! $run->isDraft()) {
            throw new RuntimeException((string) __('sepa.error.not_draft'));
        }
        $gross = (float) ($item->gross_amount ?? $item->amount);
        // Obergrenze ist der zahlbare Betrag: ein offener Einbehalt bleibt einbehalten und wird später
        // über seinen eigenen Posten ausgezahlt (Sicherheitsaudit 2026-10-04, li-3).
        $proposal = $item->incomingEInvoice !== null ? $this->proposals->proposalFor($item->incomingEInvoice, $run->executionDay()) : null;
        $retained = $proposal['retained'] ?? 0.0;
        $max = round($gross - $retained - ($proposal['paid'] ?? 0.0), 2);
        if ($amount <= 0 || $amount > $max) {
            throw new RuntimeException((string) __('sepa.error.invalid_amount'));
        }
        $reason = trim((string) $reason);
        if ($reason === '' && $retained > 0 && abs($amount - $max) < 0.005) {
            $reason = (string) __('sepa.retention.deduction');
        }
        if ($amount < $gross && $reason === '') {
            throw new RuntimeException((string) __('sepa.error.reason_required'));
        }

        $item->forceFill([
            'amount' => round($amount, 2),
            'deduction_reason' => $amount < $gross ? $reason : null,
            // Der von Hand gesetzte Betrag löst ein Skonto ab, dessen Frist am Ausführungstag abgelaufen ist.
            'discount_percent' => ($proposal['uses_discount'] ?? true) ? $item->discount_percent : null,
        ])->save();

        $this->recalculate($run->refresh());

        return $item->refresh();
    }

    /**
     * Positionen, die inzwischen nicht mehr so zahlbar sind (MVP-2118): alle Gründe des Vorschlags, dazu eine
     * geänderte IBAN oder ein gesunkener offener Betrag. Freigabe und erste Ausführung prüfen sie erneut — ein
     * GiroCode wird im Hintergrund gelesen, eine Zahlung kann der Bankabgleich nach dem Zusammenstellen buchen.
     *
     * @return array<int, array{invoice: IncomingEInvoice, hold: string}> Positions-ID → Rechnung und Sperrgrund (`sepa.blocked.*`)
     */
    public function holds(PaymentRun $run): array {
        $holds = [];
        foreach ($run->items()->with(['incomingEInvoice', 'retention.incomingEInvoice'])->get() as $item) {
            $invoice = $item->incomingEInvoice ?? $item->retention?->incomingEInvoice;
            $hold = $invoice !== null ? $this->proposals->itemHold($item->setRelation('run', $run)) : null;
            if ($invoice !== null && $hold !== null) {
                $holds[(int) $item->id] = ['invoice' => $invoice, 'hold' => $hold];
            }
        }

        return $holds;
    }

    /**
     * Sperren der jeweiligen Stufe: bis zur Datei alle Gründe, danach nur noch das rote Echtheitsurteil — nach
     * der Ausführung ist „bereits bezahlt“ der Normalfall.
     *
     * @return array<int, array{invoice: IncomingEInvoice, hold: string}>
     */
    public function currentHolds(PaymentRun $run): array {
        return match (true) {
            $run->isExported() => $this->mailTrustHolds($run),
            $run->isDraft(), $run->isReleased() => $this->holds($run),
            default => [],
        };
    }

    /**
     * Positionen, deren Rechnung ein rotes Echtheitsurteil ohne Freigabe trägt (Feature 214, MVP-2096). Gilt
     * auch für die archivierte Datei: über sie läuft die EBICS-Einreichung eines schon erzeugten Laufs.
     *
     * @return array<int, array{invoice: IncomingEInvoice, hold: string}> Positions-ID → Rechnung und Sperrgrund
     */
    private function mailTrustHolds(PaymentRun $run): array {
        $holds = [];
        foreach ($run->items()->with(['incomingEInvoice', 'retention.incomingEInvoice'])->get() as $item) {
            $invoice = $item->incomingEInvoice ?? $item->retention?->incomingEInvoice;
            if ($invoice !== null && IncomingInvoiceMailTrust::holds($invoice)) {
                $holds[(int) $item->id] = ['invoice' => $invoice, 'hold' => 'mail_trust_red'];
            }
        }

        return $holds;
    }

    /**
     * Entwurfspositionen der Rechnung zahlen auf die eben bestätigte Bankverbindung (MVP-2118). Ein
     * freigegebener Lauf behält die freigegebene IBAN; dort sperrt die Änderung als `iban_changed`.
     */
    public function adoptConfirmedPayee(IncomingEInvoice $invoice): void {
        $items = PaymentRunItem::query()
            ->whereHas('run', fn ($run) => $run->where('status', PaymentRunStatus::Draft->value))
            ->where(fn ($item) => $item->where('incoming_einvoice_id', $invoice->id)
                ->orWhereHas('retention', fn ($retention) => $retention->where('incoming_einvoice_id', $invoice->id)))
            ->get();
        if ($items->isEmpty()) {
            return;
        }
        $proposal = $this->proposals->proposalFor($invoice);
        foreach ($items as $item) {
            $item->forceFill(['iban' => $proposal['iban'], 'bic' => $proposal['bic']])->save();
        }
    }

    /** Freigabe als eigener Schritt — wer zusammenstellt, gibt nicht zwingend frei. */
    public function release(PaymentRun $run, User $actor): PaymentRun {
        if (! $run->isDraft()) {
            throw new RuntimeException((string) __('sepa.error.not_draft'));
        }
        if ($run->items()->count() === 0) {
            throw new RuntimeException((string) __('sepa.error.no_positions'));
        }
        $held = array_values($this->holds($run))[0] ?? null;
        if ($held !== null) {
            $number = $held['invoice']->invoice_number ?? '—';
            throw new RuntimeException($held['hold'] === 'girocode_differs'
                ? (string) __('sepa.error.girocode_unconfirmed', ['number' => $number])
                : (string) __('sepa.error.position_held', ['number' => $number, 'reason' => __('sepa.blocked.' . $held['hold'])]));
        }
        // Dasselbe Vier-Augen-Setting wie der Buchungskern (Vollscan 2026-08-23,
        // E4): Geldausgang ist der sensiblere Pfad — wer zusammenstellt, gibt
        // bei aktivem Prinzip nicht selbst frei.
        // Gleicher Schlüssel wie PostingInboxService::FOUR_EYES_KEY (config/settings-registry.php) — kein Import aus dem Finanzmodul in den Kern.
        if ((bool) Setting::get('finance.accounting_four_eyes', false)
            && $run->created_by !== null && (int) $run->created_by === (int) $actor->id) {
            throw new RuntimeException((string) __('sepa.error.four_eyes'));
        }
        $this->assertMandatesCollectable($run);
        // Probelauf: Was die Bank zurückwiese, gehört vor die Freigabe — ein freigegebener Lauf lässt sich nur noch stornieren.
        if (FinancialFormatsSupport::isAvailable()) {
            $this->files->build($run, $this->messageId($run));
        }

        $run->forceFill([
            'status' => PaymentRunStatus::Released->value,
            'released_by' => $actor->id,
            'released_at' => CarbonImmutable::now(),
        ])->save();

        $run->audit('paymentRun.released', ['positions' => $run->items()->count(), 'total' => (string) $run->total]);

        return $run->refresh();
    }

    /**
     * Datei erzeugen und archivieren. Beim zweiten Aufruf kommt die
     * archivierte Datei zurück — GoBD: eine Datei, ein Hash, ein Vorgang.
     */
    public function export(PaymentRun $run, User $actor): string {
        $held = array_values($this->currentHolds($run))[0] ?? null;
        if ($held !== null) {
            throw new RuntimeException((string) __($run->isDraft() ? 'sepa.error.position_held' : 'sepa.error.position_held_released', ['number' => $held['invoice']->invoice_number ?? '—', 'reason' => __('sepa.blocked.' . $held['hold'])]));
        }
        FinancialFormatsSupport::ensureAvailable();

        if ($run->isExported()) {
            $archived = $this->archivedContents($run);
            if ($archived !== null) {
                return $archived;
            }
        }
        if (! $run->isReleased() && ! $run->isExported()) {
            throw new RuntimeException((string) __('sepa.error.not_released'));
        }
        if (! $run->isExported()) {
            $this->assertMandatesCollectable($run);
        }

        $messageId = $run->message_id ?? $this->messageId($run);
        $xml = $this->files->build($run, $messageId);

        $document = $this->documents->createFromContents(
            $run->bankAccount,
            $actor,
            [
                'title' => $this->fileName($run, $messageId),
                'document_type' => DocumentType::Other->value,
                'description' => (string) __('sepa.document_description', ['id' => $messageId]),
                'confidential' => true,
            ],
            $xml,
            $this->fileName($run, $messageId) . '.xml',
            'application/xml',
        );

        $collects = ! $run->isExported();
        DB::transaction(function () use ($run, $messageId, $document, $xml, $collects): void {
            if ($collects) {
                $this->recordCollections($run);
            }
            $run->forceFill([
                'status' => PaymentRunStatus::Exported->value,
                'message_id' => $messageId,
                'exported_at' => CarbonImmutable::now(),
                'document_id' => $document->id,
                'file_sha256' => CryptoHelper::hash($xml),
            ])->save();
        });

        $run->audit('paymentRun.exported', ['message_id' => $messageId, 'sha256' => $run->file_sha256]);

        return $xml;
    }

    /**
     * Ein Einzug braucht bis zur Datei ein tragendes Mandat: Widerruf, Verfall und ein inzwischen verbrauchtes
     * Einmalmandat fallen hier auf, nicht bei der Bank. Ein Einmalmandat trägt genau eine Position.
     */
    private function assertMandatesCollectable(PaymentRun $run): void {
        if ($run->kind !== PaymentRunKind::DirectDebit) {
            return;
        }
        $seen = [];
        foreach ($run->items()->with('mandate')->get() as $item) {
            $mandate = $item->mandate;
            if ($mandate === null) {
                continue;
            }
            $repeated = isset($seen[(int) $mandate->id]);
            $seen[(int) $mandate->id] = true;
            if (! $mandate->isUsable() || ($repeated && $mandate->kind === MandateKind::OneOff)) {
                throw new RuntimeException((string) __('sepa.error.mandate_not_collectable', ['reference' => (string) $mandate->reference]));
            }
        }
    }

    /**
     * Mit der Datei gilt der Einzug am Mandat: Der nächste ist eine Folgelastschrift, die 36 Monate laufen ab
     * hier, und ein Einmalmandat ist verbraucht.
     */
    private function recordCollections(PaymentRun $run): void {
        if ($run->kind !== PaymentRunKind::DirectDebit) {
            return;
        }
        $collectedOn = $run->executionDay()->toDateString();
        $mandates = SepaMandate::query()
            ->whereIn('id', $run->items()->whereNotNull('sepa_mandate_id')->pluck('sepa_mandate_id')->unique()->all())
            ->lockForUpdate()
            ->get();
        foreach ($mandates as $mandate) {
            if ($mandate->last_collected_on === null || $mandate->last_collected_on->toDateString() < $collectedOn) {
                $mandate->forceFill(['last_collected_on' => $collectedOn])->save();
            }
        }
    }

    /** Storno vor der Freigabe: gibt alle Rechnungen wieder frei. */
    public function cancel(PaymentRun $run): PaymentRun {
        if ($run->isExported()) {
            throw new RuntimeException((string) __('sepa.error.exported_final'));
        }

        DB::transaction(function () use ($run): void {
            foreach ($run->items as $item) {
                $this->detachInvoice($item);
                $item->retention?->forceFill(['paid_in_run_id' => null])->save();
            }
            $run->forceFill(['status' => PaymentRunStatus::Cancelled->value])->save();
        });

        return $run->refresh();
    }

    /**
     * Die Rechnung verlässt diesen Lauf. Trägt sie ein früherer noch — der ausgeführte mit der Teilzahlung —,
     * zeigt sie wieder auf ihn: Einbehalte und Sammel-PDF lesen an `paid_in_run_id`, ob sie in einem Lauf steht.
     */
    private function detachInvoice(PaymentRunItem $item): void {
        $invoice = $item->incomingEInvoice;
        if ($invoice === null) {
            return;
        }
        $earlier = PaymentRunItem::query()
            ->where('incoming_einvoice_id', $invoice->id)
            ->where('payment_run_id', '!=', $item->payment_run_id)
            ->whereHas('run', static fn ($run) => $run->where('status', '!=', PaymentRunStatus::Cancelled->value))
            ->max('payment_run_id');
        $invoice->forceFill(['paid_in_run_id' => $earlier !== null ? (int) $earlier : null])->save();
    }

    public function recalculate(PaymentRun $run): PaymentRun {
        $run->forceFill(['total' => round((float) $run->items()->sum('amount'), 2)])->save();

        return $run->refresh();
    }

    private function archivedContents(PaymentRun $run): ?string {
        $version = $run->document?->currentVersion;
        if ($version === null) {
            return null;
        }
        $disk = \Illuminate\Support\Facades\Storage::disk((string) $version->disk);

        return $disk->exists((string) $version->path) ? (string) $disk->get((string) $version->path) : null;
    }

    private function messageId(PaymentRun $run): string {
        $prefix = $run->kind === PaymentRunKind::DirectDebit ? 'DD' : 'CT';

        return mb_substr(sprintf('%s-%s-%d', $prefix, CarbonImmutable::now()->format('YmdHis'), $run->id), 0, 35);
    }

    private function fileName(PaymentRun $run, string $messageId): string {
        return sprintf(
            '%s_%s',
            $run->kind === PaymentRunKind::DirectDebit ? 'pain008' : 'pain001',
            $messageId,
        );
    }

    /**
     * Freigegebene Einbehalte als eigene Posten (MVP-953); ohne Rechnungsbezug
     * am Posten, damit Entfernen und Storno die Rechnung nicht wieder freigeben.
     *
     * @param list<int> $retentionIds
     */
    private function addRetentionItems(PaymentRun $run, array $retentionIds): void {
        if ($retentionIds === []) {
            return;
        }
        $retentions = IncomingInvoiceRetention::query()->whereIn('id', $retentionIds)
            ->with('incomingEInvoice')
            ->lockForUpdate()
            ->get();
        foreach ($retentions as $retention) {
            $invoice = $retention->incomingEInvoice;
            // Einbehalt-Auszahlung wie die Rechnung (Feature 208, N1): GiroCode-Sperre und Sammel-PDF halten an.
            if ($invoice === null || $this->retentionOmission($retention) !== null) {
                continue;
            }
            $proposal = $this->proposals->proposalFor($invoice);
            PaymentRunItem::query()->create([
                'organization_id' => $run->organization_id,
                'payment_run_id' => $run->id,
                'incoming_invoice_retention_id' => $retention->id,
                'supplier_id' => $proposal['supplier']?->id,
                'party_name' => mb_substr($this->proposals->payeeName($invoice, $proposal['supplier']), 0, 70),
                'iban' => $proposal['iban'],
                'bic' => $proposal['bic'],
                'amount' => (string) $retention->amount,
                'gross_amount' => (string) $retention->amount,
                'reference' => SepaText::purpose((string) __('sepa.retention.reference', ['number' => (string) ($invoice->invoice_number ?? '')])),
                'end_to_end_id' => SepaText::identifier('EB-' . $retention->id),
            ]);
            $retention->forceFill(['paid_in_run_id' => $run->id])->save();
        }
    }

    /**
     * Grund, aus dem eine gewählte Rechnung gar nicht erst geprüft wird.
     *
     * @param  array<int, PaymentRun>  $holding  Rechnungs-ID → Lauf, der sie noch bindet
     */
    private function unselectable(IncomingEInvoice $invoice, array $holding): ?string {
        return match (true) {
            $invoice->status !== IncomingEInvoiceStatus::PaymentReleased => 'not_released',
            isset($holding[(int) $invoice->id]) => 'in_run',
            default => null,
        };
    }

    private function retentionOmission(IncomingInvoiceRetention $retention): ?string {
        return match (true) {
            $retention->status !== RetentionStatus::Released => 'not_released',
            $retention->paid_in_run_id !== null => 'in_run',
            default => $this->proposals->retentionHold($retention),
        };
    }

    /** Verwendungszweck: Rechnungsnummer zuerst — daran erkennt sie der Empfänger. */
    private function reference(IncomingEInvoice $invoice): string {
        $number = trim((string) ($invoice->invoice_number ?? ''));

        return SepaText::purpose($number !== '' ? (string) __('sepa.reference', ['number' => $number]) : (string) __('sepa.reference_unknown'));
    }
}
