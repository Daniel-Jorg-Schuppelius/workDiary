<?php
/*
 * Created on   : Sun Aug 31 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AuditRedactionService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Audit;

use App\Models\Audit\{AuditLog, AuditRedaction};
use App\Models\Concerns\HashChainable;
use App\Models\Platform\User;
use App\Support\MorphMap;
use CommonToolkit\Helper\Data\JsonHelper;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Schwärzt einzelne Werte im Audit-Protokoll auf ein Löschverlangen nach
 * Art. 17 DSGVO hin (Sicherheitsscan 2026-08-23, S-21).
 *
 * **Warum das überhaupt nötig ist:** `audit_logs.changes` geht in den
 * Zeilen-Hash ein und die Zeilen sind vorwärts verkettet. Ein Wert, der einmal
 * protokolliert wurde, ist damit weder löschbar noch überschreibbar, ohne die
 * Kette zu brechen — auch dann nicht, wenn ein Betroffener die Löschung
 * verlangt und kein Aufbewahrungsgrund entgegensteht.
 *
 * **Was dieser Dienst tut:** er ersetzt die betroffenen Werte durch den
 * Platzhalter, rechnet die Kette ab der ersten geänderten Zeile neu und
 * schreibt den Kettenkopf fort. `audit:verify` bleibt danach grün.
 *
 * **Warum das trotzdem nachweisbar bleibt:** jede Schwärzung wird in
 * `audit_redactions` festgehalten — mit Kettenkopf davor und danach, Umfang,
 * Anlass und handelnder Person. Diese Tabelle ist selbst hash-verkettet und
 * append-only. Ein „grünes" audit:verify ohne passenden Schwärzungseintrag ist
 * also weiterhin der Beleg dafür, dass nichts angefasst wurde; ein Eingriff
 * hinterlässt eine Spur in einer zweiten Kette statt gar keine.
 *
 * Der Dienst schreibt bewusst über den Query Builder: das Modell ist
 * append-only ({@see \App\Models\Concerns\AppendOnly}) und würde jedes UPDATE
 * abweisen. Das ist die **einzige** Stelle, die daran vorbeischreiben darf.
 */
class AuditRedactionService {
    /** Zeilen je Abfrage beim Suchen, Schwärzen und Neurechnen. */
    private const int CHUNK = 500;

    public function __construct(private readonly AuditChainVerifier $verifier) {}

    /**
     * @param  list<string>  $fields  Zu schwärzende Feldnamen; `feld.schlüssel` schwärzt einen Schlüssel in einem JSON-Feld
     * @return array{rows: int, chains: list<string>, redactions: list<int>}
     */
    public function redact(
        string $chainTable,
        string $auditableType,
        int $auditableId,
        array $fields,
        string $reason,
        ?string $requestReference = null,
        ?User $actor = null,
        bool $dryRun = false,
    ): array {
        return $this->redactMany($chainTable, $auditableType, [$auditableId], $fields, $reason, $requestReference, $actor, $dryRun);
    }

    /**
     * Mehrere Datensätze einer Art in einem Zug (Aufräumläufe nach Fristablauf):
     * je Kette werden die Werte ersetzt und die Kette **einmal** ab der frühesten
     * geänderten Zeile neu gerechnet — nicht je Datensatz. Der Nachweis bleibt je
     * Datensatz; alle Nachweise eines Zugs tragen denselben Kettenkopf davor und
     * danach.
     *
     * @param  list<int>  $auditableIds
     * @param  list<string>  $fields  Zu schwärzende Feldnamen; `feld.schlüssel` schwärzt einen Schlüssel in einem JSON-Feld
     * @return array{rows: int, chains: list<string>, redactions: list<int>}
     */
    public function redactMany(
        string $chainTable,
        string $auditableType,
        array $auditableIds,
        array $fields,
        string $reason,
        ?string $requestReference = null,
        ?User $actor = null,
        bool $dryRun = false,
    ): array {
        if ($fields === []) {
            throw new InvalidArgumentException('Ohne Feldliste gibt es nichts zu schwärzen.');
        }
        if (trim($reason) === '') {
            throw new InvalidArgumentException('Eine Schwärzung ohne Begründung ist nicht nachweisbar.');
        }

        $chains = $this->verifier->chains();
        if (! isset($chains[$chainTable])) {
            throw new InvalidArgumentException("Unbekannte Kette: {$chainTable}.");
        }

        /** @var class-string<HashChainable> $modelClass */
        $modelClass = $chains[$chainTable];

        // Die Kette führt den stabilen Schlüssel; Aufrufer dürfen Alias,
        // alten oder aktuellen Klassennamen übergeben (MVP-860).
        $auditableType = MorphMap::stableKey(MorphMap::classFor($auditableType) ?? $auditableType);

        /** @var array<int, list<int>> $touched Organisation → betroffene Protokollzeilen */
        $touched = [];
        foreach (array_chunk(array_values(array_unique(array_map(intval(...), $auditableIds))), self::CHUNK) as $subjectIds) {
            $candidates = DB::table($chainTable)
                ->where('auditable_type', $auditableType)
                ->whereIn('auditable_id', $subjectIds)
                ->orderBy('id')
                ->get(['id', 'organization_id', 'changes']);
            foreach ($candidates as $row) {
                if ($this->redactedChanges($row->changes, $fields) !== null) {
                    $touched[(int) $row->organization_id][] = (int) $row->id;
                }
            }
        }

        if ($touched === []) {
            return ['rows' => 0, 'chains' => [], 'redactions' => []];
        }
        // Feste Reihenfolge der Kettenköpfe, damit sich zwei Läufe nicht über Kreuz sperren.
        ksort($touched);

        if ($dryRun) {
            return [
                'rows' => array_sum(array_map('count', $touched)),
                'chains' => array_map(static fn(int $org): string => "{$chainTable}:{$org}", array_keys($touched)),
                'redactions' => [],
            ];
        }

        $rows = 0;
        $chainNames = [];
        $redactionIds = [];

        DB::transaction(function () use ($chainTable, $modelClass, $touched, $fields, $reason, $requestReference, $actor, $auditableType, &$rows, &$chainNames, &$redactionIds): void {
            foreach ($touched as $organizationId => $rowIds) {
                $chainName = "{$chainTable}:{$organizationId}";

                // Kopf zuerst sperren: wer gerade anhängt, wartet, statt an den alten Kopf zu ketten,
                // den dieser Lauf gleich überschreibt.
                $headBefore = DB::table('audit_chain_heads')->where('chain', $chainName)->lockForUpdate()->value('head_hash');

                /** @var array<int, non-empty-list<int>> $perSubject Datensatz → geschwärzte Protokollzeilen */
                $perSubject = [];
                foreach (array_chunk($rowIds, self::CHUNK) as $ids) {
                    foreach (DB::table($chainTable)->whereIn('id', $ids)->orderBy('id')->get(['id', 'auditable_id', 'changes']) as $row) {
                        $redacted = $this->redactedChanges($row->changes, $fields);
                        if ($redacted === null) {
                            continue;
                        }
                        DB::table($chainTable)
                            ->where('id', $row->id)
                            ->update(['changes' => JsonHelper::encode($redacted, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
                        $perSubject[(int) $row->auditable_id][] = (int) $row->id;
                        $rows++;
                    }
                }
                if ($perSubject === []) {
                    continue;
                }
                $chainNames[] = $chainName;

                $headAfter = $this->rebuildChain($chainTable, $modelClass, $chainName, (int) $organizationId, min(array_merge(...array_values($perSubject))));

                ksort($perSubject);
                foreach ($perSubject as $subjectId => $ids) {
                    $redaction = new AuditRedaction([
                        'organization_id' => $organizationId > 0 ? $organizationId : null,
                        'chain' => $chainName,
                        'auditable_type' => $auditableType,
                        'auditable_id' => $subjectId,
                        'fields' => $fields,
                        'rows_affected' => count($ids),
                        'first_audit_log_id' => min($ids),
                        'last_audit_log_id' => max($ids),
                        'reason' => $reason,
                        'request_reference' => $requestReference,
                        'performed_by' => $actor?->getKey(),
                        'head_before' => $headBefore,
                        'head_after' => $headAfter,
                    ]);
                    $redaction->save();

                    $redactionIds[] = (int) $redaction->getKey();
                }
            }
        });

        return ['rows' => $rows, 'chains' => $chainNames, 'redactions' => $redactionIds];
    }

    /**
     * Geschwärzte Fassung der Spalte `changes`; null, wenn sie keinen der Werte trägt.
     *
     * @param  list<string>  $fields
     * @return array<string, mixed>|null
     */
    private function redactedChanges(mixed $stored, array $fields): ?array {
        $changes = json_decode((string) $stored, true);
        if (! is_array($changes)) {
            return null;
        }
        $redacted = $this->redactPayload($changes, $fields);

        return $redacted === $changes ? null : $redacted;
    }

    /**
     * Ersetzt Werte der genannten Felder — sowohl im flachen Format
     * (created/deleted) als auch im before/after-Format (updated).
     *
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    private function redactPayload(array $payload, array $fields): array {
        $isNested = isset($payload['before']) || isset($payload['after']);

        if ($isNested) {
            foreach (['before', 'after'] as $section) {
                if (is_array($payload[$section] ?? null)) {
                    $payload[$section] = $this->maskFields($payload[$section], $fields);
                }
            }

            return $payload;
        }

        return $this->maskFields($payload, $fields);
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    private function maskFields(array $values, array $fields): array {
        foreach ($fields as $field) {
            $parts = explode('.', $field, 2);
            $column = $parts[0];
            $key = $parts[1] ?? null;
            if (! array_key_exists($column, $values) || $values[$column] === null) {
                continue;
            }
            if ($key === null) {
                $values[$column] = AuditLog::REDACTED;

                continue;
            }

            // Das Protokoll führt den Rohwert der Spalte: ein JSON-Feld steht als Text darin.
            $inner = is_string($values[$column]) ? json_decode($values[$column], true) : $values[$column];
            if (! is_array($inner) || ($inner[$key] ?? null) === null || $inner[$key] === AuditLog::REDACTED) {
                continue;
            }
            $inner[$key] = AuditLog::REDACTED;
            $values[$column] = is_string($values[$column])
                ? JsonHelper::encode($inner, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : $inner;
        }

        return $values;
    }

    /**
     * Rechnet die Kette ab `$fromId` neu und schreibt den Kettenkopf fort.
     *
     * Der prev_hash der ersten neu gerechneten Zeile bleibt unverändert — sie
     * hängt weiter an ihrer Vorgängerin. Nur ab ihr wandert alles nach.
     *
     * @param  class-string<HashChainable>  $modelClass
     */
    private function rebuildChain(string $chainTable, string $modelClass, string $chainName, int $organizationId, int $fromId): ?string {
        $query = DB::table($chainTable)->where('id', '>=', $fromId);
        $organizationId > 0
            ? $query->where('organization_id', $organizationId)
            : $query->whereNull('organization_id');

        $prev = null;
        $head = null;
        $started = false;
        // In Stücken: eine lange Kette passt nicht am Stück in den Speicher.
        $query->chunkById(self::CHUNK, function ($rows) use ($chainTable, $modelClass, &$prev, &$head, &$started): void {
            foreach ($rows as $row) {
                if (! $started) {
                    $prev = (string) $row->prev_hash !== '' ? (string) $row->prev_hash : null;
                    $started = true;
                }
                $model = $modelClass::fromStorageRow((array) $row);
                $hash = $modelClass::chainHash($prev, $model->hashPayload());

                DB::table($chainTable)->where('id', $row->id)->update([
                    'prev_hash' => $prev,
                    'hash' => $hash,
                ]);

                $prev = $hash;
                $head = $hash;
            }
        });
        if (! $started) {
            throw new RuntimeException("Kette {$chainName}: keine Zeilen ab id={$fromId}.");
        }

        DB::table('audit_chain_heads')->where('chain', $chainName)->update(['head_hash' => $head]);

        return $head;
    }
}
