<?php
/*
 * Created on   : Tue Jul 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SyncCommandService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Services\Sync;

use App\Enums\Sync\{SyncCommandStatus, SyncConflictResolution};
use App\Models\Audit\AuditLog;
use App\Models\Integration\SyncCommand;
use App\Models\Platform\User;
use App\Modules\ModuleRegistry;
use App\Services\Licensing\ModuleExtensions;
use App\Services\Sync\Contracts\SyncCommandHandler;
use App\Support\MorphMap;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\{DetectsConcurrencyErrors, DetectsLostConnections, UniqueConstraintViolationException};
use Illuminate\Support\Facades\{Cache, DB, Log};
use Illuminate\Validation\ValidationException;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Führt Offline-Sync-Befehle der Client-Outbox idempotent aus (Feature 035,
 * Phase 1 — offline-sync-architektur.md §3.2). Pro Befehl gilt:
 *
 *  - Ausführung läuft über die BESTEHENDEN Services/Gates (keine zweite
 *    Geschäftslogik): Stempel via {@see AttendanceClockService}, Kommentare
 *    über das Comment-Gate + Relation wie im CommentController.
 *  - Ausführung + Idempotenz-Registrierung ({@see SyncCommand}) in EINER
 *    Transaktion: Crash davor hinterlässt nichts (Retry führt frisch aus),
 *    paralleler Doppel-Submit rollt über die Unique-Verletzung zurück und
 *    wird als `duplicate` beantwortet.
 *  - Fachliche Ablehnungen (Validierung, Gate, bereits offener Stempel)
 *    werden als `rejected` registriert — der Client räumt die Outbox und
 *    zeigt die Meldung; ein blindes Endlos-Retry ist damit ausgeschlossen.
 *  - Eine Wiederholung bekommt die gespeicherte Antwort (MVP-1873): nur ein
 *    angewendeter Befehl ist `duplicate`, Ablehnung und Konflikt kommen mit
 *    ihren Angaben zurück — sonst räumte das Gerät sie ohne Meldung.
 *  - Ein vorübergehender Datenbankfehler (Deadlock, Sperrzeit, Verbindung)
 *    wird nicht gespeichert und nicht beantwortet: der Befehl bleibt in der
 *    Outbox und kommt mit dem nächsten Senden wieder. Die Versuche werden je
 *    Befehl gezählt (MVP-1879); nach {@see self::TRANSIENT_ATTEMPT_LIMIT}
 *    wird er abgelehnt, sonst bliebe er endlos und unsichtbar in der Outbox.
 */
class SyncCommandService {
    use DetectsConcurrencyErrors;
    use DetectsLostConnections;

    private const int TRANSIENT_ATTEMPT_LIMIT = 5;

    /** Das Gerät sendet bei jedem Öffnen und jeder Rückkehr ins Netz; ältere Zähler gehören zu einem anderen Vorfall. */
    private const int TRANSIENT_ATTEMPT_DAYS = 7;

    /** @var array<string, SyncCommandHandler>|null Befehlstyp → Handler, lazy aus den Manifesten */
    private ?array $handlers = null;

    public function __construct(
        private readonly ModuleRegistry $modules,
        private readonly ModuleExtensions $moduleGate,
    ) {}

    /** @return list<string> Bekannte Befehlstypen (für die Request-Validierung) */
    public function types(): array {
        return array_keys($this->handlers());
    }

    /**
     * @param  array{client_uuid: string, type: string, payload?: array<string, mixed>, captured_at?: string|null}  $command
     * @return array{client_uuid: string, status: string, ref: string|null, errors: array<string, mixed>|null, conflict?: array<string, mixed>}|null null: vorübergehender Fehler, das Gerät sendet erneut
     */
    public function handle(User $user, array $command): ?array {
        $clientUuid = $command['client_uuid'];

        $existing = $this->recorded($user, $clientUuid);
        if ($existing !== null) {
            return $this->replay($existing);
        }

        try {
            return DB::transaction(function () use ($user, $command, $clientUuid): array {
                $ref = $this->execute($user, $command['type'], $command['payload'] ?? []);

                $this->record($user, $command, SyncCommandStatus::Applied, $ref, null);

                // §3.4: angewendete Sync-Befehle laufen in die Audit-Hash-Kette.
                AuditLog::query()->create([
                    'organization_id' => $user->organization_id,
                    'user_id' => $user->id,
                    'event' => 'sync.applied',
                    'auditable_type' => MorphMap::stableKey(User::class),
                    'auditable_id' => $user->id,
                    'changes' => [
                        'type' => $command['type'],
                        'client_uuid' => $clientUuid,
                        'ref' => $ref,
                    ],
                ]);

                return $this->response($clientUuid, SyncCommandStatus::Applied, $ref, null);
            });
        } catch (UniqueConstraintViolationException $e) {
            // Unique (user_id, client_uuid) — paralleler Doppel-Submit: die Antwort des ersten gilt.
            $row = $this->recorded($user, $clientUuid);
            if ($row !== null) {
                return $this->replay($row);
            }
            // Eindeutigkeitsverletzung im Fachteil: nichts wurde angewendet, also keine stille Erfolgsmeldung.
            report($e);

            return $this->reject($user, $command, ['command' => [(string) __('sync.error.failed')]]);
        } catch (PDOException $e) {
            // Auch die DeadlockException einer inneren Transaktion; beide sind RuntimeExceptions und fielen sonst in die Ablehnung.
            report($e);
            if ($this->causedByConcurrencyError($e) || $this->causedByLostConnection($e)) {
                return $this->afterTransientFailure($user, $command, $e);
            }

            // Der Fehlertext der Datenbank bleibt im Protokoll.
            return $this->reject($user, $command, ['command' => [(string) __('sync.error.failed')]]);
        } catch (ValidationException $e) {
            return $this->reject($user, $command, $e->errors());
        } catch (AuthorizationException) {
            // Ein Dienst prüft per Gate::authorize — als Ablehnung, nicht als Abbruch des ganzen Stapels.
            return $this->reject($user, $command, ['command' => [(string) __('sync.error.forbidden')]]);
        } catch (SyncConflictException $e) {
            // VOR dem RuntimeException-Zweig: der Konflikt ist eine Unterklasse
            // und darf nicht als Ablehnung durchrutschen.
            return $this->conflict($user, $command, $e);
        } catch (RuntimeException $e) {
            return $this->reject($user, $command, ['command' => [$e->getMessage()]]);
        }
    }

    /**
     * Zählt den vorübergehend gescheiterten Versuch. Der Zähler liegt im Cache:
     * eine Zeile im Register wäre eine Antwort, die es nicht gibt.
     *
     * @param  array{client_uuid: string, type: string, payload?: array<string, mixed>, captured_at?: string|null}  $command
     * @return array{client_uuid: string, status: string, ref: string|null, errors: array<string, mixed>|null}|null null: weiter unbeantwortet
     */
    private function afterTransientFailure(User $user, array $command, PDOException $e): ?array {
        $key = 'sync-transient:1:' . $user->id . ':' . $command['client_uuid'];

        try {
            Cache::add($key, 0, CarbonImmutable::now()->addDays(self::TRANSIENT_ATTEMPT_DAYS));
            $attempts = (int) Cache::increment($key);
            if ($attempts < self::TRANSIENT_ATTEMPT_LIMIT) {
                return null;
            }

            $result = $this->reject($user, $command, ['command' => [(string) __('sync.error.failed')]]);
            Cache::forget($key);
        } catch (Throwable) {
            // Zähler oder Register nicht erreichbar (Datenbank-Cache ohne Verbindung): ohne Registerzeile keine Ablehnung.
            return null;
        }

        Log::error('Offline-Befehl nach wiederholtem vorübergehendem Datenbankfehler abgelehnt', [
            'organization_id' => $user->organization_id,
            'user_id' => $user->id,
            'client_uuid' => $command['client_uuid'],
            'type' => $command['type'],
            'captured_at' => $command['captured_at'] ?? null,
            'attempts' => $attempts,
            'exception' => $e::class,
            'sqlstate' => (string) $e->getCode(),
        ]);

        return $result;
    }

    /**
     * Führt den fachlichen Teil über den Handler des Moduls aus und liefert die
     * Ergebnis-Referenz (`<tabelle>:<id>`). Wirft ValidationException/
     * RuntimeException zur Ablehnung.
     *
     * @param  array<string, mixed>  $payload
     */
    private function execute(User $user, string $type, array $payload): string {
        $handler = $this->handlers()[$type] ?? throw new RuntimeException('Unbekannter Sync-Befehlstyp: ' . $type);

        // Der Sync-Endpunkt liegt hinter keinem Routen-Gate eines Fachmoduls (MVP-1593).
        if (! $this->moduleGate->allows($handler::class, $user->organization_id)) {
            throw new RuntimeException((string) __('sync.error.module_inactive'));
        }

        return $handler->handle($user, $type, $payload);
    }

    private function recorded(User $user, string $clientUuid): ?SyncCommand {
        return SyncCommand::query()
            ->where('user_id', $user->id)
            ->where('client_uuid', $clientUuid)
            ->first();
    }

    /**
     * Antwort auf einen schon verarbeiteten Befehl aus dem Register.
     *
     * @return array{client_uuid: string, status: string, ref: string|null, errors: array<string, mixed>|null, conflict?: array<string, mixed>}
     */
    private function replay(SyncCommand $row): array {
        return match ($row->result_status) {
            SyncCommandStatus::Rejected => $this->response($row->client_uuid, SyncCommandStatus::Rejected, null, $row->result_errors),
            SyncCommandStatus::Conflict => $this->response($row->client_uuid, SyncCommandStatus::Conflict, null, $row->result_errors) + [
                'conflict' => [
                    'server' => $row->result_conflict['server'] ?? null,
                    'current_version' => $row->result_conflict['current_version'] ?? null,
                ],
            ],
            default => $this->response($row->client_uuid, SyncCommandStatus::Duplicate, $row->result_ref, null),
        };
    }

    /** Handler eines Befehlstyps — der Anhangsweg sucht darüber sein Ziel (MVP-1059). */
    public function handlerFor(string $type): ?SyncCommandHandler {
        return $this->handlers()[$type] ?? null;
    }

    /** @return array<string, SyncCommandHandler> */
    private function handlers(): array {
        if ($this->handlers === null) {
            $this->handlers = [];
            foreach ($this->modules->extensions(SyncCommandHandler::class) as $class) {
                /** @var SyncCommandHandler $handler */
                $handler = app($class);
                foreach ($handler->types() as $type) {
                    $this->handlers[$type] = $handler;
                }
            }
        }

        return $this->handlers;
    }

    /**
     * Entscheidung des Nutzers über einen eigenen Konflikt festhalten (MVP-1595,
     * Konzept §3.4): einmal je Konflikt, mit `sync.conflict.resolved` in der
     * Audit-Kette. Ein bereits entschiedener Konflikt bleibt, wie er ist.
     *
     * @return bool false, wenn es diesen Konflikt der Person nicht gibt
     */
    public function resolveConflict(User $user, string $clientUuid, SyncConflictResolution $resolution, ?string $resentClientUuid = null, bool $edited = false): bool {
        return DB::transaction(function () use ($user, $clientUuid, $resolution, $resentClientUuid, $edited): bool {
            $row = SyncCommand::query()
                ->where('user_id', $user->id)
                ->where('client_uuid', $clientUuid)
                ->where('result_status', SyncCommandStatus::Conflict->value)
                ->lockForUpdate()
                ->first();

            if (! $row instanceof SyncCommand) {
                return false;
            }
            if ($row->resolved_at !== null) {
                return true;
            }

            $resent = $resolution === SyncConflictResolution::Resent ? $resentClientUuid : null;
            $row->forceFill([
                'resolution' => $resolution,
                'resolved_at' => CarbonImmutable::now(),
                'resent_client_uuid' => $resent,
            ])->save();

            AuditLog::query()->create([
                'organization_id' => $user->organization_id,
                'user_id' => $user->id,
                'event' => 'sync.conflict.resolved',
                'auditable_type' => MorphMap::stableKey(User::class),
                'auditable_id' => $user->id,
                'changes' => [
                    'type' => $row->type,
                    'client_uuid' => $clientUuid,
                    'resolution' => $resolution->value,
                    'resent_client_uuid' => $resent,
                    'edited' => $resent !== null && $edited,
                ],
            ]);

            return true;
        });
    }

    /**
     * @param  array{client_uuid: string, type: string, payload?: array<string, mixed>, captured_at?: string|null}  $command
     * @param  array<string, mixed>  $errors
     * @return array{client_uuid: string, status: string, ref: string|null, errors: array<string, mixed>|null}
     */
    private function reject(User $user, array $command, array $errors): array {
        try {
            DB::transaction(function () use ($user, $command, $errors): void {
                $this->record($user, $command, SyncCommandStatus::Rejected, null, $errors);
            });
        } catch (UniqueConstraintViolationException) {
            // Paralleler Doppel-Submit derselben Ablehnung — Ergebnis identisch.
        }

        return $this->response($command['client_uuid'], SyncCommandStatus::Rejected, null, $errors);
    }

    /**
     * Konflikt registrieren und den Server-Stand mitgeben — der Client zeigt
     * beide Fassungen nebeneinander (§3.3).
     *
     * @param  array{client_uuid: string, type: string, payload?: array<string, mixed>, captured_at?: string|null}  $command
     * @return array{client_uuid: string, status: string, ref: string|null, errors: array<string, mixed>|null, conflict?: array<string, mixed>}
     */
    private function conflict(User $user, array $command, SyncConflictException $e): array {
        $errors = ['command' => [$e->getMessage()]];
        $state = ['server' => $e->serverState, 'current_version' => $e->currentVersion];

        try {
            DB::transaction(function () use ($user, $command, $errors, $state): void {
                $this->record($user, $command, SyncCommandStatus::Conflict, null, $errors, $state);
            });
        } catch (UniqueConstraintViolationException) {
            // Paralleler Doppel-Submit desselben Konflikts — Ergebnis identisch.
        }

        return $this->response($command['client_uuid'], SyncCommandStatus::Conflict, null, $errors) + ['conflict' => $state];
    }

    /**
     * @param  array{client_uuid: string, type: string, payload?: array<string, mixed>, captured_at?: string|null}  $command
     * @param  array<string, mixed>|null  $errors
     * @param  array{server: array<string, mixed>, current_version: string}|null  $conflict
     */
    private function record(User $user, array $command, SyncCommandStatus $status, ?string $ref, ?array $errors, ?array $conflict = null): void {
        SyncCommand::query()->create([
            'organization_id' => $user->organization_id,
            'user_id' => $user->id,
            'client_uuid' => $command['client_uuid'],
            'type' => $command['type'],
            'payload' => $this->sanitizedPayload($command),
            'result_status' => $status,
            'result_ref' => $ref,
            'result_errors' => $errors,
            'result_conflict' => $conflict,
            'captured_at' => $command['captured_at'] ?? null,
        ]);
    }

    /**
     * Diagnose-Payload ohne Freitexte/Inhalte (Kommentar-/Notiz-Texte und
     * Formularwerte liegen im Zielmodell, nicht doppelt im Sync-Register).
     *
     * @param  array{client_uuid: string, type: string, payload?: array<string, mixed>, captured_at?: string|null}  $command
     * @return array<string, mixed>
     */
    private function sanitizedPayload(array $command): array {
        $payload = $command['payload'] ?? [];
        unset($payload['body'], $payload['note'], $payload['values'], $payload['reason'], $payload['description'], $payload['new_tags']);

        return $payload;
    }

    /**
     * @param  array<string, mixed>|null  $errors
     * @return array{client_uuid: string, status: string, ref: string|null, errors: array<string, mixed>|null}
     */
    private function response(string $clientUuid, SyncCommandStatus $status, ?string $ref, ?array $errors): array {
        return [
            'client_uuid' => $clientUuid,
            'status' => $status->value,
            'ref' => $ref,
            'errors' => $errors,
        ];
    }

}
