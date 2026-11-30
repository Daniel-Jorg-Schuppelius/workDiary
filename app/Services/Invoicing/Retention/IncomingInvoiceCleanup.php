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
use App\Models\Audit\{AuditLog, AuditRedaction};
use App\Models\Invoicing\{IncomingDismissedFile, IncomingEInvoice};
use App\Models\Platform\Organization;
use App\Services\Audit\AuditRedactionService;
use App\Services\Retention\{LegalHoldService, RetentionRegistry};
use App\Support\MorphMap;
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
     * Anhangsnamen protokolliert wurde. Geleerte Belege und gelöschte Eingänge der Organisation gehen in einen
     * Zug, damit die Hash-Kette je Lauf höchstens einmal neu gerechnet wird; ohne Bestandszeilen wird sie
     * nicht angefasst.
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
        $deleted = $this->deletedWithExpiredMailAudit($organization);
        if ($pending === [] && $deleted === []) {
            return 0;
        }

        $result = $this->redactions->redactMany(
            'audit_logs',
            IncomingEInvoice::class,
            [...$pending, ...$deleted],
            self::auditFields(),
            self::AUDIT_REASON,
        );

        // Erst nach der Schwärzung merken: bricht sie ab, nimmt der nächste Lauf dieselben Belege wieder auf.
        $stamp = now()->toIso8601String();
        foreach (array_chunk($pending, 200) as $ids) {
            foreach (IncomingEInvoice::query()->withoutGlobalScopes()->whereKey($ids)->get() as $incoming) {
                $incoming->forceFill(['summary' => [self::AUDIT_CLEARED_KEY => $stamp] + (array) $incoming->summary])->saveQuietly();
            }
        }

        // Gelöschte Eingänge tragen keinen Merker: Ihr Nachweis ist die Zeile in `audit_redactions`.
        $redactedDeleted = $deleted === [] || $result['redactions'] === [] ? 0 : AuditRedaction::query()->withoutGlobalScopes()
            ->whereKey($result['redactions'])
            ->whereIn('auditable_id', $deleted)
            ->count();

        return count($pending) + $redactedDeleted;
    }

    /**
     * Gelöschte Eingänge („keine Rechnung“, Ablehnen mit Löschung), deren Protokoll die Mail-Angaben noch führt
     * (MVP-1863). Ohne Beleg gibt es weder `decided_at` noch den Merker in `summary`: Die Frist des Bereichs
     * läuft ab der letzten Protokollzeile, in der Regel der Löschung; erledigt ist ein Eingang mit Nachweis in
     * `audit_redactions`.
     *
     * @return list<int>
     */
    private function deletedWithExpiredMailAudit(Organization $organization): array {
        $cutoff = $this->registry->cutoffFor($organization, self::AREA_MAIL_TEXT);
        if ($cutoff === null) {
            return [];
        }
        $type = MorphMap::stableKey(IncomingEInvoice::class);
        $rows = fn (): Builder => AuditLog::query()->withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->where('auditable_type', $type);

        // Nur Zeilen aus der Zeit vor MVP-1846 nennen die Schlüssel; der Bestand schrumpft mit jedem Lauf.
        $candidates = $rows()
            ->where(static function (Builder $query): void {
                foreach (IncomingEInvoice::MAIL_CONTENT_KEYS as $key) {
                    $query->orWhereLikeEscaped('changes', $key);
                }
            })
            ->whereNotIn('auditable_id', IncomingEInvoice::query()->withoutGlobalScopes()->select('id'))
            ->whereNotIn('auditable_id', AuditRedaction::query()->withoutGlobalScopes()
                ->where('auditable_type', $type)
                ->where('reason', self::AUDIT_REASON)
                ->select('auditable_id'))
            ->distinct()
            ->orderBy('auditable_id')
            ->pluck('auditable_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        $expired = [];
        foreach (array_chunk($candidates, 200) as $ids) {
            /** @var array<int, array{last: \Illuminate\Support\Carbon|null, customers: array<int, true>}> $subjects */
            $subjects = [];
            foreach ($rows()->whereIn('auditable_id', $ids)->orderBy('id')->get(['id', 'auditable_id', 'changes', 'created_at']) as $row) {
                $subjects[(int) $row->auditable_id] ??= ['last' => null, 'customers' => []];
                $subject = &$subjects[(int) $row->auditable_id];
                $subject['last'] = $row->created_at ?? $subject['last'];
                $changes = (array) $row->changes;
                foreach ([$changes, (array) ($changes['before'] ?? []), (array) ($changes['after'] ?? [])] as $values) {
                    if (is_numeric($values['customer_id'] ?? null)) {
                        $subject['customers'][(int) $values['customer_id']] = true;
                    }
                }
                unset($subject);
            }
            foreach ($subjects as $id => $subject) {
                if ($subject['last'] === null || ! $subject['last']->lt($cutoff)) {
                    continue;
                }
                // Legal Hold: Der Kunde steht nur noch im Protokoll — jeder dort je genannte zählt.
                foreach (array_keys($subject['customers']) as $customerId) {
                    if ($this->legalHolds->activeHoldFor((new IncomingEInvoice)->forceFill(['customer_id' => $customerId])) !== null) {
                        continue 2;
                    }
                }
                $expired[] = $id;
            }
        }

        return $expired;
    }

    /** @return list<string> */
    private static function auditFields(): array {
        return array_map(static fn (string $key): string => 'summary.' . $key, IncomingEInvoice::MAIL_CONTENT_KEYS);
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
