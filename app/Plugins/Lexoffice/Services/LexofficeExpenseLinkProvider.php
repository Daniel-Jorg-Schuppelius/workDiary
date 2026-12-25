<?php
/*
 * Created on   : Tue Aug 25 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : LexofficeExpenseLinkProvider.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\Lexoffice\Services;

use App\Enums\Expense\ExpenseStatus;
use App\Models\Integration\ExternalReference;
use App\Models\Travel\Expense;
use App\Plugins\Lexoffice\LexofficePlugin;
use App\Plugins\Lexoffice\Models\LexofficeVoucher;
use App\Services\Billing\Contracts\ExpenseLinkProvider;
use App\Services\Billing\ExpenseVoucherRef;
use App\Support\Query\DateRange;
use App\Support\{Sqid, Tz};
use CommonToolkit\Helper\FileSystem\File;
use Illuminate\Support\{Carbon, Collection};
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Lexoffice als führendes Belegsystem der Auslagen (Feature 105 „Zuordnung",
 * Feature 106 „aktiver Push"). Vereint den Code der früheren Kern-Services
 * `DocumentLinks` und `ExpenseVoucherPush`, die beide hart an
 * `LexofficeVoucher` hingen (Vollscan 2026-08-23, B9) — der Kern spricht jetzt
 * nur noch {@see ExpenseLinkProvider}.
 *
 * Eine Auslage und die Lieferantenrechnung dazu sind derselbe Aufwand, haben
 * aber keinen strukturellen Bezug: die Quittung wird in workDiary für die
 * Erstattung erfasst und in der Buchhaltung noch einmal. Ohne bestätigte
 * Zuordnung zählte beides doppelt. Getragen wird die Zuordnung von
 * {@see ExternalReference} — polymorph und genau dafür da, deshalb kein
 * eigenes Schema. Vorschläge werden **nie** automatisch übernommen; die
 * Bestätigung ist der fachliche Akt.
 *
 * Drei Wächter tragen den Push (Feature 106):
 *
 * 1. **Nur genehmigte Auslagen** — der Push ist terminal (Lexoffice kennt für
 *    Belege weder Update noch Delete), deshalb steht die Freigabe davor.
 * 2. **Ohne Kategorie-Zuordnung kein Push** — eine geratene Buchungskategorie
 *    wäre schlimmer als eine Fehlermeldung.
 * 3. **Idempotenz über die ExternalReference** — ein zweiter Klick findet die
 *    Referenz und erzeugt keinen zweiten Beleg.
 */
class LexofficeExpenseLinkProvider implements ExpenseLinkProvider {
    /** Tage Toleranz zwischen Auslagendatum und Belegdatum im Vorschlag. */
    public const int MATCH_DAYS = 14;

    /** Cent-Toleranz beim Betragsvergleich (Rundung fremder Systeme). */
    public const int MATCH_CENTS = 2;

    public function label(): ?string {
        return 'Lexoffice';
    }

    public function isAvailable(): bool {
        return true; // registriert wird der Provider nur für die aktivierte Organisation
    }

    public function link(Expense $expense, string $voucherKey): ExpenseVoucherRef {
        $voucherId = Sqid::decodeOrNumeric(LexofficeVoucher::class, $voucherKey);
        /** @var LexofficeVoucher $voucher */
        $voucher = LexofficeVoucher::query()
            ->where('organization_id', $expense->organization_id)
            ->findOrFail($voucherId);

        $this->linkVoucher($expense, $voucher);

        return $this->toRef($voucher);
    }

    /**
     * Hebt die Zuordnung wieder auf — die Auslage zählt danach wieder selbst.
     *
     * Eine **gepushte** Verknüpfung (Feature 106) ist davon ausgenommen: Der
     * Beleg wurde von hier aus angelegt und existiert unwiderruflich — die
     * Verknüpfung zu lösen würde die Dublettenbremse entfernen, den Beleg
     * aber nicht.
     */
    public function unlink(Expense $expense): void {
        $reference = $this->referenceFor($expense);
        if ($reference === null) {
            return;
        }

        if ((bool) ($reference->payload['pushed'] ?? false)) {
            throw new RuntimeException((string) __('Diese Auslage wurde aktiv als Beleg übergeben — der Beleg existiert unwiderruflich, die Verknüpfung bleibt.'));
        }

        $reference->delete();
    }

    public function referenceFor(Expense $expense): ?ExternalReference {
        return ExternalReference::query()
            ->where('plugin_id', LexofficePlugin::ID)
            ->where('external_type', LexofficePlugin::EXT_TYPE_VOUCHER)
            ->forReferenceable($expense)
            ->first();
    }

    public function voucherFor(Expense $expense): ?ExpenseVoucherRef {
        $voucher = $this->voucherModelFor($expense);

        return $voucher instanceof LexofficeVoucher ? $this->toRef($voucher, $this->referenceFor($expense)) : null;
    }

    /**
     * Belegkandidaten zu einer Auslage: gleicher Betrag (Cent-Toleranz),
     * Belegdatum im Toleranzfenster, Einkaufsbeleg. Bereits anderweitig
     * zugeordnete Belege fallen heraus.
     *
     * @return Collection<int, ExpenseVoucherRef>
     */
    public function suggestionsFor(Expense $expense, int $limit = 5): Collection {
        $gross = $expense->amount_gross?->toFloat();
        if ($gross === null) {
            return new Collection();
        }

        $tolerance = self::MATCH_CENTS / 100;
        $from = $expense->date->copy()->subDays(self::MATCH_DAYS)->toDateString();
        $to = $expense->date->copy()->addDays(self::MATCH_DAYS)->toDateString();

        /** @var Collection<int, LexofficeVoucher> $candidates */
        $candidates = LexofficeVoucher::query()
            ->with('supplier')
            ->where('organization_id', $expense->organization_id)
            ->whereIn('voucher_type', VoucherTypes::EXPENSES)
            ->whereNotIn('voucher_status', VoucherTypes::IGNORED_STATUSES)
            ->whereBetween('voucher_date', DateRange::days($from, $to))
            ->whereBetween('total_amount', [$gross - $tolerance, $gross + $tolerance])
            ->whereNotIn('external_id', $this->linkedVoucherIds((int) $expense->organization_id, (int) $expense->getKey()))
            ->get();

        // Nächstliegendes Belegdatum zuerst. Bewusst in PHP: das Fenster ist
        // eng, und ein portables Datumsdifferenz-SQL gäbe es für SQLite und
        // MariaDB nur mit Dialektverzweigung.
        return $candidates
            ->sortBy(fn (LexofficeVoucher $voucher): float => abs(
                $expense->date->diffInDays($voucher->voucher_date ?? $expense->date)
            ))
            ->take($limit)
            ->values()
            ->map(fn (LexofficeVoucher $voucher): ExpenseVoucherRef => $this->toRef($voucher));
    }

    public function canPush(Expense $expense): bool {
        return $expense->status === ExpenseStatus::Approved
            && filled($expense->category?->accounting_category_id)
            && $this->voucherModelFor($expense) === null;
    }

    public function pushVoucher(Expense $expense): ExpenseVoucherRef {
        if ($expense->status !== ExpenseStatus::Approved) {
            throw new RuntimeException((string) __('Nur genehmigte Auslagen können übergeben werden — der Push ist unwiderruflich.'));
        }

        $categoryId = $expense->category?->accounting_category_id;
        if (blank($categoryId)) {
            throw new RuntimeException((string) __('Der Auslagenkategorie fehlt die Buchungskategorie des Buchhaltungssystems — ohne Zuordnung kein Push.'));
        }

        // Idempotenz: Der zweite Klick findet den Beleg des ersten und holt nur fehlende Dateien nach.
        $existing = $this->voucherModelFor($expense);
        if ($existing instanceof LexofficeVoucher) {
            $reference = $this->referenceFor($expense);
            if ($reference !== null && self::filesPending($reference)) {
                $this->attachFiles($expense, $existing, $reference);
            }

            return $this->toRef($existing, $reference);
        }

        $result = (new LexofficeService((int) $expense->organization_id))->createExpenseVoucher($expense, (string) $categoryId);

        // Spiegelzeile wie beim Voucher-Sync — damit hat der Beleg sofort eine
        // lokale Identität, ohne auf den nächsten Sync-Lauf zu warten.
        $voucher = LexofficeVoucher::query()->create([
            'organization_id' => $expense->organization_id,
            'external_id' => $result['external_id'],
            'voucher_type' => 'purchaseinvoice',
            'voucher_status' => 'open',
            'voucher_date' => $expense->date,
            'total_amount' => $expense->amount_gross?->getAmount(),
            'currency' => $expense->currency->value,
            'synced_at' => Carbon::now(),
        ]);

        // Verknüpfung (Feature 105): ab jetzt führt der Beleg. `pushed`
        // unterscheidet den aktiven Push von der nachträglichen Zuordnung —
        // eine gepushte Verknüpfung darf nicht gelöst werden, der Beleg
        // existiert unwiderruflich. Vor den Dateien gespeichert: Scheitert ein
        // Anhang, findet der nächste Klick den Beleg statt einen zweiten anzulegen.
        $reference = $this->linkVoucher($expense, $voucher);
        $reference->forceFill(['payload' => ['pushed' => true, 'files_attached' => false]])->save();
        $this->attachFiles($expense, $voucher, $reference);

        return $this->toRef($voucher, $reference);
    }

    /** Der Beleg steht schon und ist unwiderruflich — ein gescheiterter Anhang macht den Push nicht ungeschehen. */
    private function attachFiles(Expense $expense, LexofficeVoucher $voucher, ExternalReference $reference): void {
        try {
            $rejected = (new LexofficeService((int) $expense->organization_id))->attachVoucherFiles((string) $voucher->external_id, $this->localFiles($expense));
        } catch (Throwable $e) {
            report($e);

            return;
        }
        $reference->forceFill(['payload' => ['pushed' => true, 'files_attached' => true] + ($rejected !== [] ? ['files_rejected' => $rejected] : [])])->save();
    }

    public function wasPushed(Expense $expense): bool {
        $reference = $this->referenceFor($expense);

        return $reference !== null && (bool) ($reference->payload['pushed'] ?? false);
    }

    /**
     * Gegenbeleg (Einkaufsgutschrift) zu einer gepushten Auslage (MVP-802). Der
     * ursprüngliche Beleg lässt sich im Zielsystem weder ändern noch löschen —
     * die Gutschrift über denselben Betrag hebt ihn buchhalterisch auf.
     */
    public function pushCounterVoucher(Expense $expense, string $reason): ExpenseVoucherRef {
        $existing = $this->counterVoucherModelFor($expense);
        if ($existing instanceof LexofficeVoucher) {
            return $this->toRef($existing);
        }

        $original = $this->voucherModelFor($expense);
        if (! $this->wasPushed($expense) || ! $original instanceof LexofficeVoucher) {
            throw new RuntimeException((string) __('Nur übergebene Auslagen werden per Gegenbeleg korrigiert — alles andere lässt sich direkt bearbeiten.'));
        }

        $categoryId = $expense->category?->accounting_category_id;
        if (blank($categoryId)) {
            throw new RuntimeException((string) __('Der Auslagenkategorie fehlt die Buchungskategorie des Buchhaltungssystems — ohne Zuordnung kein Push.'));
        }

        $result = (new LexofficeService((int) $expense->organization_id))->createExpenseCounterVoucher(
            $expense,
            (string) $categoryId,
            (string) ($original->voucher_number ?: $original->external_id),
            $reason,
        );

        $voucher = LexofficeVoucher::query()->create([
            'organization_id' => $expense->organization_id,
            'external_id' => $result['external_id'],
            'voucher_type' => 'purchasecreditnote',
            'voucher_status' => 'open',
            'voucher_date' => Tz::today($expense->organization),
            'total_amount' => $expense->amount_gross?->getAmount(),
            'currency' => $expense->currency->value,
            'synced_at' => Carbon::now(),
        ]);

        ExternalReference::query()->create([
            'organization_id' => $expense->organization_id,
            'plugin_id' => LexofficePlugin::ID,
            'external_type' => LexofficePlugin::EXT_TYPE_COUNTER_VOUCHER,
            'referenceable_type' => $expense->getMorphClass(),
            'referenceable_id' => $expense->getKey(),
            'external_id' => (string) $voucher->external_id,
            'synced_at' => Carbon::now(),
        ]);

        return $this->toRef($voucher);
    }

    public function counterVoucherFor(Expense $expense): ?ExpenseVoucherRef {
        $voucher = $this->counterVoucherModelFor($expense);

        return $voucher instanceof LexofficeVoucher ? $this->toRef($voucher) : null;
    }

    private function counterVoucherModelFor(Expense $expense): ?LexofficeVoucher {
        $reference = ExternalReference::query()
            ->where('plugin_id', LexofficePlugin::ID)
            ->where('external_type', LexofficePlugin::EXT_TYPE_COUNTER_VOUCHER)
            ->forReferenceable($expense)
            ->first();

        return $reference === null
            ? null
            : LexofficeVoucher::query()->where('external_id', $reference->external_id)->first();
    }

    /** Bestätigt die Zuordnung einer Auslage zu einem Buchhaltungsbeleg. */
    private function linkVoucher(Expense $expense, LexofficeVoucher $voucher): ExternalReference {
        return ExternalReference::updateOrCreate(
            [
                'plugin_id' => LexofficePlugin::ID,
                'external_type' => LexofficePlugin::EXT_TYPE_VOUCHER,
                'referenceable_type' => $expense->getMorphClass(),
                'referenceable_id' => $expense->getKey(),
            ],
            [
                'organization_id' => $expense->organization_id,
                'external_id' => (string) $voucher->external_id,
                'synced_at' => Carbon::now(),
            ],
        );
    }

    private function voucherModelFor(Expense $expense): ?LexofficeVoucher {
        $reference = $this->referenceFor($expense);
        if ($reference === null) {
            return null;
        }

        return LexofficeVoucher::query()
            ->where('organization_id', $expense->organization_id)
            ->where('external_id', $reference->external_id)
            ->first();
    }

    private static function filesPending(ExternalReference $reference): bool {
        return ($reference->payload['files_attached'] ?? true) === false;
    }

    private function toRef(LexofficeVoucher $voucher, ?ExternalReference $reference = null): ExpenseVoucherRef {
        return new ExpenseVoucherRef(
            externalId: (string) $voucher->external_id,
            key: (string) $voucher->sqid,
            number: $voucher->voucher_number,
            date: $voucher->voucher_date,
            gross: $voucher->total_amount,
            currency: $voucher->currency,
            partyName: $voucher->supplier?->name,
            previewUrl: route('lexoffice.vouchers.preview', $voucher),
            filesPending: $reference !== null && self::filesPending($reference),
            rejectedFiles: array_values(array_filter((array) ($reference->payload['files_rejected'] ?? []), is_string(...))),
        );
    }

    /**
     * Bereits an ANDERE Auslagen vergebene Beleg-IDs — ein Beleg belegt genau
     * eine Auslage.
     *
     * @return list<string>
     */
    private function linkedVoucherIds(int $organizationId, int $exceptExpenseId): array {
        /** @var list<string> $ids */
        $ids = ExternalReference::query()
            ->forPlugin($organizationId, LexofficePlugin::ID, LexofficePlugin::EXT_TYPE_VOUCHER)
            ->forReferenceableType(Expense::class)
            ->where('referenceable_id', '!=', $exceptExpenseId)
            ->pluck('external_id')
            ->all();

        return $ids;
    }

    /**
     * Belegdateien mit lokalem Pfad für den Upload.
     *
     * @return list<array{path: string, name: string}>
     */
    private function localFiles(Expense $expense): array {
        $files = [];
        foreach ($expense->attachments as $attachment) {
            $disk = Storage::disk($attachment->disk);
            if ($disk->exists($attachment->path)) {
                $local = $disk->path($attachment->path);
                if (File::isFile($local)) {
                    $files[] = ['path' => $local, 'name' => (string) ($attachment->original_name ?: basename($local))];
                }
            }
        }

        return $files;
    }
}
