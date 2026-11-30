<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : IncomingInvoiceCleanup.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Invoicing\Retention;

use App\Enums\Invoicing\IncomingEInvoiceStatus;
use App\Models\Invoicing\{IncomingDismissedFile, IncomingEInvoice};
use App\Models\Platform\Organization;
use App\Services\Audit\AuditRedactionService;
use App\Services\Retention\{LegalHoldService, RetentionRegistry};
use Illuminate\Database\Eloquent\{Builder, Collection};

/**
 * Speicherbegrenzung im Rechnungseingang ohne Freigabeschritt: Der Beleg
 * bleibt Buchungsbeleg, die Begleit-Mail ist nur sein Umschlag (GoBD Rz. 121)
 * und wird eine feste Zeit nach der Entscheidung geleert. Gemerkte „keine
 * Rechnung“-Dateien entfallen, wenn sie lange niemand mehr geschickt hat.
 * Fristen und Grundlage stehen in `config/retention.php`.
 */
final class IncomingInvoiceCleanup {
    public const string AREA_MAIL_TEXT = 'incoming_invoice_mail_text';

    public const string AREA_DISMISSED_FILES = 'incoming_dismissed_files';

    /** Merker in `summary`: der Mailtext wurde nach Frist geleert und wird nicht nachgeladen. */
    public const string CLEARED_KEY = 'mail_text_cleared_at';

    /** Merker in `summary`: die Mail-Angaben sind auch aus dem Audit-Protokoll des Belegs entfernt. */
    public const string AUDIT_CLEARED_KEY = 'mail_audit_cleared_at';

    /** Anlass im Schwärzungsnachweis (`audit_redactions.reason`). */
    public const string AUDIT_REASON = 'Speicherbegrenzung: Mail-Angaben des Eingangsbelegs nach Fristablauf geleert (incoming_invoice_mail_text)';

    public function __construct(
        private readonly RetentionRegistry $registry,
        private readonly LegalHoldService $legalHolds,
        private readonly AuditRedactionService $redactions,
    ) {}

    /** Mailtext wurde nach Frist geleert. */
    public static function mailTextCleared(IncomingEInvoice $incoming): bool {
        return isset(((array) $incoming->summary)[self::CLEARED_KEY]);
    }

    /** @return int Anzahl der Eingänge, deren Mailtext geleert wurde */
    public function clearExpiredMailTexts(Organization $organization): int {
        $cutoff = $this->registry->cutoffFor($organization, self::AREA_MAIL_TEXT);
        if ($cutoff === null) {
            return 0;
        }

        $cleared = 0;
        IncomingEInvoice::query()->withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->whereNotIn('status', IncomingEInvoiceStatus::undecidedValues())
            ->whereNotNull('decided_at')
            ->where('decided_at', '<', $cutoff)
            ->where(static function (Builder $query): void {
                $query->whereNotNull('mail_body');
                foreach (IncomingEInvoice::MAIL_CONTENT_KEYS as $key) {
                    $query->orWhereNotNull('summary->' . $key);
                }
            })
            ->chunkById(200, function (Collection $chunk) use (&$cleared): void {
                foreach ($chunk as $incoming) {
                    // Legal Hold (MVP-801): Belege gesperrter Kunden behalten ihre Mail.
                    if ($this->legalHolds->activeHoldFor($incoming) !== null) {
                        continue;
                    }
                    $summary = array_diff_key((array) $incoming->summary, array_flip(IncomingEInvoice::MAIL_CONTENT_KEYS));
                    $summary[self::CLEARED_KEY] = now()->toIso8601String();
                    // Still: das Änderungs-Audit schriebe den geleerten Betreff als Vorher-Wert ins Protokoll.
                    $incoming->forceFill(['mail_body' => null, 'summary' => $summary])->saveQuietly();
                    $incoming->audit('incoming_einvoice.mail_text_cleared', ['decided_at' => $incoming->decided_at?->toDateString()]);
                    $cleared++;
                }
            });

        return $cleared;
    }

    /**
     * Bestand im Audit-Protokoll: Zeilen aus der Zeit, als `summary` noch mit Betreff, Absendername und
     * Anhangsnamen protokolliert wurde. Alle geleerten Belege der Organisation gehen in einen Zug, damit die
     * Hash-Kette je Lauf höchstens einmal neu gerechnet wird; ohne Bestandszeilen wird sie nicht angefasst.
     *
     * @return int Anzahl der Eingänge, deren Protokollzeilen geprüft und bereinigt sind
     */
    public function redactClearedMailAudit(Organization $organization): int {
        $pending = [];
        IncomingEInvoice::query()->withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->whereNotNull('summary->' . self::CLEARED_KEY)
            ->whereNull('summary->' . self::AUDIT_CLEARED_KEY)
            ->chunkById(200, function (Collection $chunk) use (&$pending): void {
                foreach ($chunk as $incoming) {
                    // Ein Legal Hold nach dem Leeren hält auch das Protokoll fest.
                    if ($this->legalHolds->activeHoldFor($incoming) === null) {
                        $pending[] = (int) $incoming->id;
                    }
                }
            });
        if ($pending === []) {
            return 0;
        }

        $this->redactions->redactMany(
            'audit_logs',
            IncomingEInvoice::class,
            $pending,
            array_map(static fn (string $key): string => 'summary.' . $key, IncomingEInvoice::MAIL_CONTENT_KEYS),
            self::AUDIT_REASON,
        );

        // Erst nach der Schwärzung merken: bricht sie ab, nimmt der nächste Lauf dieselben Belege wieder auf.
        $stamp = now()->toIso8601String();
        foreach (array_chunk($pending, 200) as $ids) {
            foreach (IncomingEInvoice::query()->withoutGlobalScopes()->whereKey($ids)->get() as $incoming) {
                $incoming->forceFill(['summary' => [self::AUDIT_CLEARED_KEY => $stamp] + (array) $incoming->summary])->saveQuietly();
            }
        }

        return count($pending);
    }

    /** @return int Anzahl der gelöschten Einträge ohne Treffer seit der Frist */
    public function deleteStaleDismissedFiles(Organization $organization): int {
        $cutoff = $this->registry->cutoffFor($organization, self::AREA_DISMISSED_FILES);
        if ($cutoff === null) {
            return 0;
        }

        return (int) IncomingDismissedFile::query()->withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->where('created_at', '<', $cutoff)
            ->where(static fn (Builder $query) => $query->whereNull('last_matched_at')->orWhere('last_matched_at', '<', $cutoff))
            ->delete();
    }
}
