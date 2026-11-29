<?php
/*
 * Created on   : Sun May 24 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DiagnosticsService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Services\Diagnostics;

use App\Enums\Licensing\ModuleStatus;
use App\Models\Audit\AuditLog;
use App\Models\Auth\OrganizationLoginPolicy;
use App\Models\Platform\{BackupHeartbeat, Organization};
use App\Models\Time\AttendanceTerminal;
use App\Services\Licensing\{LicenseService, LicenseStatus, ModuleStatusResolver};
use App\Services\Security\GeoDatabaseUpdater;
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\JsonHelper;
use CommonToolkit\Helper\FileSystem\{File, Folder};
use Illuminate\Support\Facades\{Cache, DB};
use Throwable;

/**
 * Sammelt Live-Werte für die Diagnose-Seite (MVP-044).
 *
 * Jede Sektion ist gekapselt; Fehler in einer Sektion machen die anderen
 * nicht kaputt. Pro Sektion wird `DiagnosticStatus::Unknown` mit
 * Fehlermeldung zurückgegeben, wenn ein Check unerwartet wirft.
 */
class DiagnosticsService {
    public const array SECTIONS = ['version', 'license', 'modules', 'queue', 'scheduler', 'mail', 'connections', 'operations', 'storage', 'backup', 'security', 'terminals', 'ocr', 'runtime'];

    /** OCR-Kette der Belegerkennung (MVP-1289): Programm → Aufgabe. */
    public const array OCR_TOOLS = [
        'tesseract' => 'Texterkennung in Bildern',
        'ocrmypdf' => 'Texterkennung in gescannten PDF',
        'pdftoppm' => 'Seiten als Bild für die Texterkennung',
        'gs-compress' => 'Ghostscript (Laufzeitabhängigkeit von ocrmypdf)',
    ];

    /** Warnschwelle: aktives Terminal ohne Kontakt seit … Stunden gilt als „stale". */
    public const int TERMINAL_STALE_HOURS = 24;

    /** Warnschwelle für das Alter der SBOM (Feature 051). */
    public const int SBOM_STALE_DAYS = 30;

    /** DB-IP erscheint monatlich — zwei ausgefallene Läufe sind ein Befund. */
    public const int GEOIP_STALE_DAYS = 70;

    /**
     * Cache-Key für den Scheduler-Heartbeat. Wird von einem geplanten Job
     * (z. B. einem No-Op-Closure im Console-Kernel) gesetzt.
     */
    public const string SCHEDULER_HEARTBEAT_KEY = 'scheduler.heartbeat';

    public const string QUEUE_WORKER_HEARTBEAT_KEY = 'queue.worker.heartbeat';

    public function __construct(
        private readonly LicenseService $licenses,
        private readonly ModuleStatusResolver $modules,
    ) {}

    public function collect(): DiagnosticsReport {
        $sections = [];
        foreach (self::SECTIONS as $code) {
            $sections[] = $this->runSafe($code);
        }

        return new DiagnosticsReport(sections: $sections, generatedAt: CarbonImmutable::now());
    }

    public function runSafe(string $section): DiagnosticSection {
        try {
            return match ($section) {
                'version' => $this->checkVersion(),
                'license' => $this->checkLicense(),
                'modules' => $this->checkModules(),
                'queue' => $this->checkQueue(),
                'scheduler' => $this->checkScheduler(),
                'mail' => $this->checkMail(),
                'connections' => $this->checkConnections(),
                'operations' => $this->checkOperations(),
                'storage' => $this->checkStorage(),
                'backup' => $this->checkBackup(),
                'security' => $this->checkSecurity(),
                'terminals' => $this->checkTerminals(),
                'ocr' => $this->checkOcr(),
                'runtime' => $this->checkRuntime(),
                default => DiagnosticSection::unknown($section, 'Unbekannter Diagnose-Abschnitt.'),
            };
        } catch (Throwable $e) {
            return DiagnosticSection::unknown($section, 'Check fehlgeschlagen: ' . $e->getMessage());
        }
    }

    /** PHP-Laufzeit: Füllstand des OPcache (aussagekräftig im Web-Betrieb, nicht auf der Kommandozeile). */
    public function checkRuntime(): DiagnosticSection {
        $status = function_exists('opcache_get_status') ? @opcache_get_status(false) : false;
        $result = OpcacheHealth::evaluate(is_array($status) ? $status : null, PHP_SAPI);

        return new DiagnosticSection(
            code: 'runtime',
            status: $result['status'],
            metrics: $result['metrics'] + ['php.memory_limit' => (string) ini_get('memory_limit')],
            messages: $result['messages'],
            checkedAt: CarbonImmutable::now(),
        );
    }

    public function checkVersion(): DiagnosticSection {
        $metrics = [
            'app_version' => (string) config('app.version', 'dev'),
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'environment' => (string) app()->environment(),
        ];
        $messages = [];

        // Update-Zielstand (Feature 041 P5; Vollaudit 2026-07, M15): Modus,
        // letzte Prüfung, offene/zurückgestellte Komponenten-Updates.
        try {
            $updates = app(\App\Services\Updates\UpdateCheckService::class);
            $now = CarbonImmutable::now();
            $open = \App\Models\Platform\ComponentUpdate::query()
                ->whereNull('acknowledged_at')
                ->where(fn($q) => $q->whereNull('snoozed_until')->orWhere('snoozed_until', '<=', $now))
                ->count();
            $snoozed = \App\Models\Platform\ComponentUpdate::query()
                ->where('snoozed_until', '>', $now)
                ->count();
            $metrics['update_mode'] = $updates->mode();
            $metrics['update_last_check_at'] = $updates->lastCheckedAt()?->toIso8601String();
            $metrics['updates_open'] = $open;
            $metrics['updates_snoozed'] = $snoozed;
            if ($open > 0) {
                $messages[] = sprintf('%d offene Komponenten-Meldung(en) — Admin → Komponenten prüfen.', $open);
            }
        } catch (Throwable) {
            // Update-Registry nicht verfügbar (z. B. vor Migration) — Basissektion bleibt Ok.
        }

        return new DiagnosticSection(
            code: 'version',
            status: DiagnosticStatus::Ok,
            metrics: $metrics,
            messages: $messages,
            checkedAt: CarbonImmutable::now(),
        );
    }

    /**
     * Integrations-Gesundheit (Feature 041 P4, MVP-044 „Integrationen";
     * Vollaudit 2026-07, M15): je Konnektor-Typ Gesamt/gestört/deaktiviert aus
     * den {@see \App\Models\Concerns\HasConnectionHealth}-Spalten. Der
     * ExpiryScanner meldet Störungen zusätzlich als Betriebsaufgabe — hier
     * zählt der Live-Zustand.
     */
    public function checkConnections(): DiagnosticSection {
        $total = 0;
        $failing = 0;
        $disabled = 0;
        /** @var array<string, array{total:int, failing:int, disabled:int}> $detail */
        $detail = [];
        $messages = [];

        foreach (app(ConnectionHealthModels::class)->all() as $key => $class) {
            try {
                /** @var \Illuminate\Support\Collection<int, \Illuminate\Database\Eloquent\Model> $rows */
                $rows = $class::query()->get(['id', 'last_error', 'disabled_at']);
            } catch (Throwable) {
                continue; // Tabelle fehlt (Modul nicht migriert) — Konnektor auslassen.
            }
            if ($rows->isEmpty()) {
                continue;
            }
            $rowFailing = $rows->filter(static fn($r): bool => $r->getAttribute('last_error') !== null || $r->getAttribute('disabled_at') !== null)->count();
            $rowDisabled = $rows->filter(static fn($r): bool => $r->getAttribute('disabled_at') !== null)->count();
            $detail[$key] = ['total' => $rows->count(), 'failing' => $rowFailing, 'disabled' => $rowDisabled];
            $total += $rows->count();
            $failing += $rowFailing;
            $disabled += $rowDisabled;
            if ($rowFailing > 0) {
                $messages[] = sprintf('%s: %d von %d Verbindung(en) gestört.', $key, $rowFailing, $rows->count());
            }
        }

        if ($total === 0) {
            return new DiagnosticSection(
                code: 'connections',
                status: DiagnosticStatus::Unknown,
                metrics: ['total' => 0],
                messages: ['Keine Integrations-Verbindungen konfiguriert.'],
                checkedAt: CarbonImmutable::now(),
            );
        }

        return new DiagnosticSection(
            code: 'connections',
            status: $failing > 0 ? DiagnosticStatus::Warn : DiagnosticStatus::Ok,
            metrics: [
                'total' => $total,
                'failing' => $failing,
                'disabled' => $disabled,
                'detail' => JsonHelper::encode($detail, JSON_UNESCAPED_UNICODE),
            ],
            messages: $messages,
            checkedAt: CarbonImmutable::now(),
        );
    }

    /**
     * Betriebsaufgaben-Zusammenfassung (Feature 041 P2; Vollaudit 2026-07,
     * M15): offene/zurückgestellte Aufgaben mit Counts je Typ und Severity —
     * dieselben Zahlen erhält der Supportbericht.
     */
    public function checkOperations(): DiagnosticSection {
        $open = [];
        try {
            /** @var \Illuminate\Support\Collection<int, \App\Models\Project\OperationsTask> $tasks */
            $tasks = \App\Models\Project\OperationsTask::query()
                ->whereIn('status', [
                    \App\Enums\Operations\OperationsTaskStatus::Open->value,
                    \App\Enums\Operations\OperationsTaskStatus::Snoozed->value,
                    \App\Enums\Operations\OperationsTaskStatus::Delegated->value,
                ])
                ->get(['id', 'type', 'severity', 'status']);
        } catch (Throwable) {
            return new DiagnosticSection(
                code: 'operations',
                status: DiagnosticStatus::Unknown,
                metrics: [],
                messages: ['Betriebsaufgaben-Tabelle nicht verfügbar.'],
                checkedAt: CarbonImmutable::now(),
            );
        }

        $bySeverity = ['info' => 0, 'warning' => 0, 'critical' => 0];
        /** @var array<string, int> $byType */
        $byType = [];
        foreach ($tasks as $task) {
            $bySeverity[$task->severity->value]++;
            $byType[$task->type->value] = ($byType[$task->type->value] ?? 0) + 1;
        }

        $messages = [];
        $status = DiagnosticStatus::Ok;
        if ($bySeverity['critical'] > 0) {
            $status = DiagnosticStatus::Warn;
            $messages[] = sprintf('%d kritische offene Betriebsaufgabe(n) — Admin → Betrieb prüfen.', $bySeverity['critical']);
        }

        return new DiagnosticSection(
            code: 'operations',
            status: $status,
            metrics: [
                'open_total' => $tasks->count(),
                'severity_info' => $bySeverity['info'],
                'severity_warning' => $bySeverity['warning'],
                'severity_critical' => $bySeverity['critical'],
                'by_type' => JsonHelper::encode($byType, JSON_UNESCAPED_UNICODE),
            ],
            messages: $messages,
            checkedAt: CarbonImmutable::now(),
        );
    }

    public function checkLicense(): DiagnosticSection {
        if (! $this->licenses->isEnforced()) {
            return new DiagnosticSection(
                code: 'license',
                status: DiagnosticStatus::Ok,
                metrics: ['enforced' => false],
                messages: ['Lizenzprüfung ist deaktiviert (Dev/Test-Umgebung).'],
                checkedAt: CarbonImmutable::now(),
            );
        }

        $result = $this->licenses->current();
        $status = match ($result->status) {
            LicenseStatus::Valid => DiagnosticStatus::Ok,
            LicenseStatus::GracePeriod => DiagnosticStatus::Warn,
            LicenseStatus::Missing, LicenseStatus::Expired, LicenseStatus::Malformed,
            LicenseStatus::BadSignature, LicenseStatus::DomainMismatch, LicenseStatus::OrgMismatch,
            LicenseStatus::PublicKeyMissing, LicenseStatus::Tampered => DiagnosticStatus::Critical,
        };

        $metrics = [
            'license_status' => $result->status->value,
            'licensee' => $result->payload?->licensee,
            'expires_at' => $result->payload?->expiresAt?->toIso8601String(),
            'max_users' => $result->payload?->maxUsers,
        ];

        return new DiagnosticSection(
            code: 'license',
            status: $status,
            metrics: $metrics,
            messages: array_filter([$result->message ?? null]),
            checkedAt: CarbonImmutable::now(),
        );
    }

    /**
     * Modulübersicht (MVP-052 §7): pro Modul lizenziert/aktiviert/effektiv +
     * Sperrgrund. Bezugsorganisation ist die aktuell gebundene Organisation.
     */
    public function checkModules(): DiagnosticSection {
        $org = app()->bound('currentOrganization') ? app('currentOrganization') : null;
        if (! $org instanceof Organization) {
            return new DiagnosticSection(
                code: 'modules',
                status: DiagnosticStatus::Unknown,
                metrics: [],
                messages: ['Keine Organisation im Kontext gebunden.'],
                checkedAt: CarbonImmutable::now(),
            );
        }

        $rows = $this->modules->forOrganization($org);
        $licensed = 0;
        $active = 0;
        $disabled = 0;
        $blocked = 0;
        /** @var array<string, array{licensed:bool, active:bool, blockReason:?string}> $detail */
        $detail = [];
        foreach ($rows as $row) {
            /** @var ModuleStatus $st */
            $st = $row['status'];
            if ($st->isLicensed()) {
                $licensed++;
            }
            if ($st === ModuleStatus::Active) {
                $active++;
            }
            if ($st === ModuleStatus::InactiveByCustomer) {
                $disabled++;
            }
            if ($st === ModuleStatus::Blocked) {
                $blocked++;
            }
            $detail[$row['code']] = [
                'licensed' => $st->isLicensed(),
                'active' => $st->isAvailable(),
                'blockReason' => $st === ModuleStatus::Active ? null : $st->value,
            ];
        }

        return new DiagnosticSection(
            code: 'modules',
            status: DiagnosticStatus::Ok,
            metrics: [
                'licensed' => $licensed,
                'active' => $active,
                'disabled_by_customer' => $disabled,
                'blocked' => $blocked,
                'detail' => JsonHelper::encode($detail, JSON_UNESCAPED_UNICODE),
            ],
            messages: [],
            checkedAt: CarbonImmutable::now(),
        );
    }

    public function checkQueue(): DiagnosticSection {
        $pending = 0;
        $failed = 0;
        $lastFailedAt = null;
        $hasJobsTable = false;
        $hasFailedTable = false;

        try {
            $hasJobsTable = DB::getSchemaBuilder()->hasTable('jobs');
            if ($hasJobsTable) {
                $pending = (int) DB::table('jobs')->count();
            }
        } catch (Throwable) {
            // Schema-Sniffing-Fehler nicht hart schlagen — als Unknown markieren.
        }

        try {
            $hasFailedTable = DB::getSchemaBuilder()->hasTable('failed_jobs');
            if ($hasFailedTable) {
                $failed = (int) DB::table('failed_jobs')->count();
                /** @var object{failed_at: string|null}|null $row */
                $row = DB::table('failed_jobs')->orderByDesc('failed_at')->first(['failed_at']);
                $lastFailedAt = $row?->failed_at;
            }
        } catch (Throwable) {
        }

        $workerHeartbeat = Cache::get(self::QUEUE_WORKER_HEARTBEAT_KEY);
        $workerHeartbeatAt = $this->parseTimestamp($workerHeartbeat);

        $status = DiagnosticStatus::Ok;
        $messages = [];

        if ($pending > 200) {
            $status = DiagnosticStatus::worst($status, DiagnosticStatus::Warn);
            $messages[] = sprintf('Queue-Rückstau: %d wartende Jobs.', $pending);
        }
        if ($failed > 0) {
            $status = DiagnosticStatus::worst($status, DiagnosticStatus::Warn);
            $messages[] = sprintf('%d fehlgeschlagene Jobs.', $failed);
        }
        if ($workerHeartbeatAt !== null && $workerHeartbeatAt->diffInMinutes(CarbonImmutable::now(), true) > 5) {
            $status = DiagnosticStatus::worst($status, DiagnosticStatus::Critical);
            $messages[] = 'Queue-Worker-Heartbeat älter als 5 Minuten.';
        }
        if ($workerHeartbeatAt === null) {
            $messages[] = 'Kein Queue-Worker-Heartbeat vorhanden (Cache-Key ' . self::QUEUE_WORKER_HEARTBEAT_KEY . ').';
        }

        return new DiagnosticSection(
            code: 'queue',
            status: $status,
            metrics: [
                'pending' => $pending,
                'failed' => $failed,
                'last_failed_at' => $lastFailedAt,
                'worker_heartbeat_at' => $workerHeartbeatAt?->toIso8601String(),
                'has_jobs_table' => $hasJobsTable,
                'has_failed_jobs_table' => $hasFailedTable,
            ],
            messages: $messages,
            checkedAt: CarbonImmutable::now(),
        );
    }

    public function checkScheduler(): DiagnosticSection {
        $heartbeatAt = $this->parseTimestamp(Cache::get(self::SCHEDULER_HEARTBEAT_KEY));
        $status = DiagnosticStatus::Ok;
        $messages = [];

        if ($heartbeatAt === null) {
            $status = DiagnosticStatus::Unknown;
            $messages[] = 'Kein Scheduler-Heartbeat vorhanden (Cache-Key ' . self::SCHEDULER_HEARTBEAT_KEY . ').';
        } elseif ($heartbeatAt->diffInMinutes(CarbonImmutable::now(), true) > 5) {
            $status = DiagnosticStatus::Critical;
            $messages[] = sprintf(
                'Scheduler-Heartbeat älter als 5 Minuten (zuletzt %s).',
                $heartbeatAt->diffForHumans()
            );
        }

        // Registry-Job-Zustand (Feature 067, MVP-177): pausierte,
        // fehlschlagende und überfällige Jobs sichtbar machen.
        $jobsTotal = count(app(\App\Scheduling\JobRegistry::class)->all());
        $jobsPaused = count(array_filter(
            \App\Models\Platform\ScheduledJobOverride::systemMap(),
            static fn(array $override): bool => $override['enabled'] === false,
        ));
        $jobsFailing = 0;
        $jobsOverdue = 0;
        try {
            $jobsFailing = \App\Models\Platform\ScheduledJobState::query()->where('consecutive_failures', '>', 0)->count();
            $jobsOverdue = \App\Models\Platform\ScheduledJobState::query()->whereNotNull('overdue_notified_at')->count();
        } catch (\Throwable) {
            // Tabelle fehlt (vor Migration) — Zahlen bleiben 0.
        }

        if ($jobsFailing > 0) {
            $status = DiagnosticStatus::worst($status, DiagnosticStatus::Warn);
            $messages[] = sprintf('%d Job(s) mit Fehlern in Folge.', $jobsFailing);
        }
        if ($jobsOverdue > 0) {
            $status = DiagnosticStatus::worst($status, DiagnosticStatus::Warn);
            $messages[] = sprintf('%d überfällige(r) Job(s) — Details auf der Scheduler-Seite.', $jobsOverdue);
        }

        return new DiagnosticSection(
            code: 'scheduler',
            status: $status,
            metrics: [
                'last_run_at' => $heartbeatAt?->toIso8601String(),
                'jobs_total' => $jobsTotal,
                'jobs_paused' => $jobsPaused,
                'jobs_failing' => $jobsFailing,
                'jobs_overdue' => $jobsOverdue,
            ],
            messages: $messages,
            checkedAt: CarbonImmutable::now(),
        );
    }

    public function checkMail(): DiagnosticSection {
        $driver = (string) config('mail.default', 'log');
        $fromAddress = (string) config('mail.from.address', '');
        $messages = [];
        $status = DiagnosticStatus::Ok;

        if ($driver === 'array' || $driver === 'log') {
            $status = DiagnosticStatus::Warn;
            $messages[] = sprintf('Mail-Driver "%s" ist für Produktion ungeeignet.', $driver);
        }
        if ($fromAddress === '') {
            $status = DiagnosticStatus::worst($status, DiagnosticStatus::Warn);
            $messages[] = 'Kein From-Address konfiguriert (MAIL_FROM_ADDRESS).';
        }

        return new DiagnosticSection(
            code: 'mail',
            status: $status,
            metrics: [
                'driver' => $driver,
                'from' => $fromAddress,
            ],
            messages: $messages,
            checkedAt: CarbonImmutable::now(),
        );
    }

    public function checkStorage(): DiagnosticSection {
        $messages = [];
        $status = DiagnosticStatus::Ok;
        $metrics = [];

        $disks = ['local', 'public'];
        foreach ($disks as $diskName) {
            $diskCfg = (array) config('filesystems.disks.' . $diskName, []);
            $root = (string) ($diskCfg['root'] ?? '');
            if ($root === '' || ! Folder::exists($root)) {
                $metrics['disk.' . $diskName] = null;
                continue;
            }
            try {
                $bytes = Folder::size($root);
            } catch (Throwable) {
                $bytes = 0;
            }
            $metrics['disk.' . $diskName . '.bytes'] = $bytes;
            $metrics['disk.' . $diskName . '.root'] = $root;
        }

        // Plattenfüllgrad falls verfügbar.
        $diskFree = @disk_free_space(base_path()) ?: null;
        $diskTotal = @disk_total_space(base_path()) ?: null;
        if ($diskFree !== null && $diskTotal !== null && $diskTotal > 0) {
            $usedRatio = 1 - ($diskFree / $diskTotal);
            $metrics['fs.used_percent'] = (int) round($usedRatio * 100);
            if ($usedRatio > 0.95) {
                $status = DiagnosticStatus::Critical;
                $messages[] = sprintf('Dateisystem >95%% belegt (%d%%).', (int) round($usedRatio * 100));
            } elseif ($usedRatio > 0.80) {
                $status = DiagnosticStatus::Warn;
                $messages[] = sprintf('Dateisystem >80%% belegt (%d%%).', (int) round($usedRatio * 100));
            }
        }

        return new DiagnosticSection(
            code: 'storage',
            status: $status,
            metrics: $metrics,
            messages: $messages,
            checkedAt: CarbonImmutable::now(),
        );
    }

    public function checkBackup(): DiagnosticSection {
        $messages = [];
        $status = DiagnosticStatus::Ok;
        $lastBackupAt = null;
        $manifestHash = null;
        $sizeBytes = null;
        $source = null;

        // 1) Bevorzugt: dedizierte Heartbeat-Tabelle (MVP-046 §5).
        try {
            if (DB::getSchemaBuilder()->hasTable((new BackupHeartbeat())->getTable())) {
                /** @var BackupHeartbeat|null $last */
                $last = BackupHeartbeat::query()->orderByDesc('occurred_at')->first();
                if ($last !== null) {
                    $lastBackupAt = $last->occurred_at;
                    $manifestHash = $last->manifest_hash;
                    $sizeBytes = $last->size_bytes?->getBytes();
                    $source = $last->source;
                }
            }
        } catch (Throwable) {
            // Fallback unten greift.
        }

        // 2) Fallback: Audit-Log (Backward-Compat).
        if ($lastBackupAt === null) {
            try {
                $hasAudit = DB::getSchemaBuilder()->hasTable((new AuditLog())->getTable());
                if ($hasAudit) {
                    /** @var AuditLog|null $last */
                    $last = AuditLog::query()
                        ->whereIn('event', ['backup.completed', 'backup.succeeded', 'backup.heartbeatReceived'])
                        ->orderByDesc('created_at')
                        ->first();
                    $lastBackupAt = $last?->created_at;
                }
            } catch (Throwable) {
                $lastBackupAt = null;
            }
        }

        /** @var array<string, int> $thresholds */
        $thresholds = (array) config('backup.thresholds_hours', ['warn' => 26, 'critical' => 72]);
        $warnHours = isset($thresholds['warn']) ? (int) $thresholds['warn'] : 26;
        $criticalHours = isset($thresholds['critical']) ? (int) $thresholds['critical'] : 72;

        if ($lastBackupAt === null) {
            $status = DiagnosticStatus::Critical;
            $messages[] = 'Kein erfolgreicher Backup-Heartbeat gefunden.';
        } else {
            $ageHours = CarbonImmutable::parse($lastBackupAt)->diffInHours(CarbonImmutable::now(), true);
            if ($ageHours > $criticalHours) {
                $status = DiagnosticStatus::Critical;
                $messages[] = sprintf('Letztes Backup älter als %d Stunden (%d h).', $criticalHours, (int) $ageHours);
            } elseif ($ageHours > $warnHours) {
                $status = DiagnosticStatus::Warn;
                $messages[] = sprintf('Letztes Backup älter als %d Stunden (%d h).', $warnHours, (int) $ageHours);
            }
        }

        return new DiagnosticSection(
            code: 'backup',
            status: $status,
            metrics: [
                'last_backup_at' => $lastBackupAt instanceof \DateTimeInterface ? $lastBackupAt->format(\DateTimeInterface::ATOM) : $lastBackupAt,
                'manifest_hash' => $manifestHash,
                'size_bytes' => $sizeBytes,
                'source' => $source,
            ],
            messages: $messages,
            checkedAt: CarbonImmutable::now(),
        );
    }

    /**
     * Sicherheits-/Release-Gate-Posture (Feature 051): schnelle Config-Härtung
     * und SBOM-Stand. Bewusst ohne Netzwerk/Composer-Aufruf — der vollständige
     * Gate-Lauf bleibt CI/CLI (`composer security:gate`).
     */
    public function checkSecurity(): DiagnosticSection {
        $status = DiagnosticStatus::Ok;
        $messages = [];

        $isProduction = app()->environment('production');
        $debug = (bool) config('app.debug');
        $sessionSecure = (bool) config('session.secure');
        $appUrl = (string) config('app.url', '');
        $https = str_starts_with($appUrl, 'https://');

        if ($debug) {
            $status = DiagnosticStatus::worst($status, $isProduction ? DiagnosticStatus::Critical : DiagnosticStatus::Warn);
            $messages[] = $isProduction
                ? 'APP_DEBUG ist in der Produktion aktiv — Informationsabfluss-Risiko.'
                : 'APP_DEBUG ist aktiv (für Produktion deaktivieren).';
        }
        if ($isProduction && ! $sessionSecure) {
            $status = DiagnosticStatus::worst($status, DiagnosticStatus::Warn);
            $messages[] = 'Session-Cookies sind nicht auf "secure" gesetzt (SESSION_SECURE_COOKIE).';
        }
        if ($isProduction && ! $https) {
            $status = DiagnosticStatus::worst($status, DiagnosticStatus::Warn);
            $messages[] = 'APP_URL ist nicht https — produktiv TLS erzwingen.';
        }

        // SBOM-Artefakt (Feature 051, MVP-098): Vorhandensein, Umfang, Alter.
        $sbomPath = storage_path('app/sbom.cdx.json');
        $sbomComponents = null;
        $sbomGeneratedAt = null;
        if (File::isFile($sbomPath)) {
            try {
                /** @var array{components?: array<int, mixed>}|null $sbom */
                $sbom = JsonHelper::decode(File::read($sbomPath));
                $sbomComponents = is_array($sbom) ? count($sbom['components'] ?? []) : null;
            } catch (Throwable) {
                $sbomComponents = null;
            }
            $sbomGeneratedAt = CarbonImmutable::createFromTimestamp(File::modifiedTime($sbomPath));
            if ($sbomGeneratedAt->diffInDays(CarbonImmutable::now(), true) > self::SBOM_STALE_DAYS) {
                $status = DiagnosticStatus::worst($status, DiagnosticStatus::Warn);
                $messages[] = sprintf('SBOM älter als %d Tage — neu erzeugen (composer sbom).', self::SBOM_STALE_DAYS);
            }
        } else {
            $messages[] = 'Keine SBOM erzeugt (composer sbom / Security-Gate).';
        }

        // OSV-Sicherheitslage (Rang 70): DB-Stand, kein Netzwerkaufruf —
        // gepflegt durch `security:advisories-pull` (Scheduler/Sicherheitsseite).
        $openAdvisories = \App\Models\Auth\SecurityAdvisory::query()->whereNull('resolved_at')->count();
        $openHighAdvisories = \App\Models\Auth\SecurityAdvisory::openHighOrCritical();
        if ($openHighAdvisories > 0) {
            $status = DiagnosticStatus::worst($status, DiagnosticStatus::Warn);
            $messages[] = sprintf(
                '%d offene high/critical-Sicherheitshinweise (OSV) — Admin → Sicherheit prüfen.',
                $openHighAdvisories,
            );
        }

        // Rechte der .env (Sicherheitsscan 2026-08-23, S-53): `cp .env.example
        // .env` übernimmt rw-r--r--. Auf einem Server mit mehreren Konten liest
        // damit jedes andere Konto den APP_KEY — und der entschlüsselt jeden
        // encrypted-Cast. Neu geschriebene .env-Dateien bekommen 0600; für
        // bestehende Installationen ist dieser Hinweis der einzige Weg.
        $envMode = null;
        $envWorldReadable = false;
        $envPath = base_path('.env');
        if (File::isFile($envPath)) {
            try {
                $perms = (int) File::permissions($envPath, false);
                $envMode = sprintf('%04o', $perms);
                $envWorldReadable = ($perms & 0o077) !== 0;
            } catch (Throwable) {
                // Rechte nicht lesbar — kein Befund statt Fehlalarm.
            }
        }
        if ($envWorldReadable) {
            $status = DiagnosticStatus::worst($status, $isProduction ? DiagnosticStatus::Critical : DiagnosticStatus::Warn);
            $messages[] = sprintf('.env ist für andere Konten lesbar (Modus %s) — `chmod 600 .env`.', (string) $envMode);
        }

        // IP-Geodatenbank (Feature 085, MVP-1021): Stand der lokalen Datei; eine
        // Warnung nur, wenn die Aktualisierung eingeschaltet ist und still ausfällt.
        $geoBuiltAt = GeoDatabaseUpdater::buildOf((string) config('geoip.database', ''));
        if ($geoBuiltAt !== null && (bool) config('geoip.update.enabled')
            && $geoBuiltAt->diffInDays(CarbonImmutable::now(), true) > self::GEOIP_STALE_DAYS) {
            $status = DiagnosticStatus::worst($status, DiagnosticStatus::Warn);
            $messages[] = sprintf('IP-Geodatenbank älter als %d Tage — Aktualisierung prüfen (security:geoip-update).', self::GEOIP_STALE_DAYS);
        }

        // Netzregel der Anmelderichtlinie (Vollscan 2026-11-29, nachSec-09): sie hängt an
        // Request::ip(). Mit TRUSTED_PROXIES=* gilt X-Forwarded-For von jedem Gegenüber —
        // ist die App auch am Proxy vorbei erreichbar, wählt der Aufrufer seine Adresse.
        $networkPolicies = OrganizationLoginPolicy::query()->withoutGlobalScopes()
            ->whereNotNull('networks')->get(['id', 'networks'])
            ->filter(static fn (OrganizationLoginPolicy $policy): bool => $policy->networkEntries() !== [])->count();
        $proxyWildcard = trim((string) config('security.ip_ban.trusted_proxies', '')) === '*';
        if ($networkPolicies > 0 && $proxyWildcard) {
            $status = DiagnosticStatus::worst($status, DiagnosticStatus::Warn);
            $messages[] = sprintf(
                'TRUSTED_PROXIES=* bei %d Anmelderichtlinie(n) mit Netzregel — die Adresse stammt dann aus X-Forwarded-For; die App darf nur über den Proxy erreichbar sein, besser die Proxy-Adressen eintragen.',
                $networkPolicies,
            );
        }

        return new DiagnosticSection(
            code: 'security',
            status: $status,
            metrics: [
                'environment' => (string) app()->environment(),
                'app_debug' => $debug,
                'session_secure_cookie' => $sessionSecure,
                'https_app_url' => $https,
                'env_file_mode' => $envMode,
                'env_world_readable' => $envWorldReadable,
                'sbom_components' => $sbomComponents,
                'sbom_generated_at' => $sbomGeneratedAt?->toIso8601String(),
                'advisories_open' => $openAdvisories,
                'advisories_high_or_critical' => $openHighAdvisories,
                'geoip_built_at' => $geoBuiltAt?->toIso8601String(),
                'login_network_policies' => $networkPolicies,
                'trusted_proxies_wildcard' => $proxyWildcard,
            ],
            messages: $messages,
            checkedAt: CarbonImmutable::now(),
        );
    }

    /**
     * Gesundheitsstatus der Stempelterminals der aktuellen Organisation
     * (Feature 061): warnt, wenn ein aktives Terminal seit über
     * {@see TERMINAL_STALE_HOURS} Stunden keinen Kontakt mehr hatte. Ohne
     * konfigurierte Terminals ist die Sektion rein informativ (Unknown).
     */
    public function checkTerminals(): DiagnosticSection {
        /** @var \Illuminate\Support\Collection<int, AttendanceTerminal> $terminals */
        $terminals = AttendanceTerminal::query()->get(['id', 'name', 'active', 'last_seen_at', 'last_buffer_size']);
        $total = $terminals->count();

        if ($total === 0) {
            return new DiagnosticSection(
                code: 'terminals',
                status: DiagnosticStatus::Unknown,
                metrics: ['total' => 0],
                messages: ['Keine Stempelterminals konfiguriert.'],
                checkedAt: CarbonImmutable::now(),
            );
        }

        $threshold = CarbonImmutable::now()->subHours(self::TERMINAL_STALE_HOURS);
        $active = $terminals->where('active', true);
        $stale = $active->filter(
            static fn (AttendanceTerminal $terminal): bool => $terminal->last_seen_at === null || $terminal->last_seen_at->lt($threshold),
        );

        $messages = [];
        $status = DiagnosticStatus::Ok;
        if ($stale->isNotEmpty()) {
            $status = DiagnosticStatus::Warn;
            $messages[] = sprintf('%d aktive(s) Terminal(s) seit über %d h ohne Kontakt.', $stale->count(), self::TERMINAL_STALE_HOURS);
        }

        // MVP-516: gemeldete Offline-Puffer — Ereignisse liegen noch auf dem
        // Gerät und fehlen in den Auswertungen, bis sie nachsynchronisiert sind.
        $buffered = (int) $active->sum(fn (AttendanceTerminal $t): int => (int) ($t->last_buffer_size ?? 0));
        if ($buffered > 0) {
            $status = DiagnosticStatus::Warn;
            $messages[] = sprintf('%d gepufferte(s) Ereignis(se) auf Terminals gemeldet (Offline-Nachlieferung ausstehend).', $buffered);
        }

        return new DiagnosticSection(
            code: 'terminals',
            status: $status,
            metrics: [
                'total' => $total,
                'active' => $active->count(),
                'stale' => $stale->count(),
                'buffered' => $buffered,
            ],
            messages: $messages,
            checkedAt: CarbonImmutable::now(),
        );
    }

    /**
     * OCR-Werkzeuge (MVP-1289): Ohne sie bleiben gescannte Belege, Reisekosten-
     * fotos und Bildanhänge ohne Text — die Erkennung meldet keinen Fehler,
     * sie findet nur nichts.
     */
    public function checkOcr(): DiagnosticSection {
        $config = \PDFToolkit\Config\Config::getInstance();
        $metrics = [];
        $missing = [];
        foreach (self::OCR_TOOLS as $tool => $purpose) {
            // getShellExecutable() liefert auch fehlende Programme; nur der aufgelöste Pfad belegt die Installation.
            $available = $config->getExecutablePath($tool) !== null;
            $metrics[$tool] = $available ? 'ok' : 'fehlt';
            if (! $available) {
                $missing[] = sprintf('%s (%s)', $tool === 'gs-compress' ? 'gs' : $tool, $purpose);
            }
        }

        return new DiagnosticSection(
            code: 'ocr',
            status: $missing === [] ? DiagnosticStatus::Ok : DiagnosticStatus::Warn,
            metrics: $metrics,
            messages: $missing === [] ? [] : ['Nicht gefunden: ' . implode(', ', $missing) . ' — gescannte Belege werden ohne Text gelesen. Installation: scripts/check-tools.php --all.'],
            checkedAt: CarbonImmutable::now(),
        );
    }

    private function parseTimestamp(mixed $value): ?CarbonImmutable {
        if ($value === null) {
            return null;
        }
        try {
            if ($value instanceof \DateTimeInterface) {
                return CarbonImmutable::instance($value);
            }
            if (is_numeric($value)) {
                return CarbonImmutable::createFromTimestamp((int) $value);
            }
            if (is_string($value) && $value !== '') {
                return CarbonImmutable::parse($value);
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }
}
