<?php
/*
 * Created on   : Mon Jun 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : IntegrationInboxItem.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Integration;

use App\Enums\Integration\IntegrationInboxStatus;
use App\Models\Concerns\{BelongsToOrganization, HasSqid};
use Illuminate\Database\Eloquent\Factories\{Factory, HasFactory};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * Ein Eintrag der universellen Zuordnungs-Inbox (Datenimport-Drehscheibe).
 *
 * @property int $id
 * @property int|null $organization_id
 * @property string $plugin_id
 * @property string|null $source
 * @property string $target_type
 * @property string $external_type
 * @property string|null $external_id
 * @property string $dedupe_key
 * @property string|null $group_key
 * @property string $case_type
 * @property IntegrationInboxStatus $status
 * @property string|null $referenceable_type
 * @property int|null $referenceable_id
 * @property array<int, array{id: int, score?: float, reasons?: list<string>}>|null $candidate_ids
 * @property string|null $resolved_to_type
 * @property int|null $resolved_to_id
 * @property array<string, mixed> $remote_snapshot
 * @property array<string, mixed>|null $mapped_snapshot
 * @property array<string, mixed>|null $local_snapshot
 * @property array<int, string>|null $diff_fields
 * @property string|null $display_title
 * @property string|null $display_subtitle
 * @property Carbon|null $occurred_at
 * @property int|null $resolved_by
 * @property Carbon|null $resolved_at
 */
class IntegrationInboxItem extends Model {
    use BelongsToOrganization;

    /** @use HasFactory<Factory<static>> */
    use HasFactory;
    use HasSqid;

    // Fall-Typen
    public const string CASE_UNMATCHED = 'unmatched';
    /**
     * Marker im `remote_snapshot`: dieser Fall lässt sich nur zur Kenntnis
     * nehmen. Der lokale Datensatz ist festgeschrieben (abgerechnet/exportiert),
     * ein „Fremdstand übernehmen" wäre eine nachträgliche Belegänderung.
     */
    public const string RESOLUTION_ACKNOWLEDGE_ONLY = 'acknowledge_only';

    /** Grund im `remote_snapshot`: Programmnummer gehört schon einem anderen Kontakt (MVP-1132). */
    public const string REASON_NUMBER_TAKEN = 'number_taken';

    /** Zeit-Übertragung: das lokale Projekt hat drüben kein Projekt (Nachtrag 2026-11-04). */
    public const string REASON_PROJECT_UNMAPPED = 'project_unmapped';

    /** Rechnungsbegründende Unterlagen gehen nicht an das ausstellende Programm (Feature 196). */
    public const string REASON_SUPPORTING_DOCUMENTS = 'supporting_documents_not_transferred';

    /** Kalender-Abo: Termin in der Quelle entfernt, die gebuchte Zeit steht noch (MVP-1516). */
    public const string REASON_REMOTE_DELETED = 'remote_deleted';

    /** Zeit-Import: Fremdstand trifft einen freigegebenen Monat und wird deshalb nicht übernommen. */
    public const string REASON_LOCKED_MONTH_CHANGED = 'remote_changed_in_locked_month';

    public const string REASON_LOCKED_MONTH_CREATED = 'remote_created_in_locked_month';

    public const string REASON_LOCKED_MONTH_DELETED = 'remote_deleted_in_locked_month';

    /** Teil des `dedupe_key` dieser Fälle, nach der Plugin-Id und vor der Fremd-ID. */
    public const string DEDUPE_LOCKED_MONTH = '-locked-month:';

    /** Schlüssel im `remote_snapshot` eines Führerschaftskonflikts: Bereich, Führung, Art (MVP-1592). */
    public const string SNAPSHOT_OWNERSHIP = 'ownership';

    public const string CASE_CONFLICT = 'conflict';
    public const string CASE_AMBIGUOUS = 'ambiguous';

    // Quelle des Imports (für csv-import)
    public const string PLUGIN_CSV = 'csv-import';

    /** Hinweise abonnierter Kalender (MVP-1516), etwa ein gebuchter Termin, den die Quelle nicht mehr liefert. */
    public const string PLUGIN_ICAL_SUBSCRIPTION = 'ical-subscription';

    /** Dedupe-Präfix der Fälle aus fehlgeschlagener Outbox-Zustellung. */
    public const string DEDUPE_OUTBOX_FAILED = 'outbox-failed:';

    /** Schlüssel im `remote_snapshot` eines Outbox-Falls: sicher nicht ausgeführt oder Ausgang unklar (MVP-1892). */
    public const string SNAPSHOT_OUTBOX_OUTCOME = 'outbox_outcome';

    public const string OUTBOX_NOT_EXECUTED = 'not_executed';

    public const string OUTBOX_UNCLEAR = 'unclear';

    protected $fillable = [
        'organization_id',
        'plugin_id',
        'source',
        'target_type',
        'external_type',
        'external_id',
        'dedupe_key',
        'group_key',
        'case_type',
        'status',
        'referenceable_type',
        'referenceable_id',
        'candidate_ids',
        'resolved_to_type',
        'resolved_to_id',
        'remote_snapshot',
        'mapped_snapshot',
        'local_snapshot',
        'diff_fields',
        'display_title',
        'display_subtitle',
        'occurred_at',
        'resolved_by',
        'resolved_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'status' => IntegrationInboxStatus::class,
        'candidate_ids' => 'array',
        'remote_snapshot' => 'array',
        'mapped_snapshot' => 'array',
        'local_snapshot' => 'array',
        'diff_fields' => 'array',
        'occurred_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    public function isOpen(): bool {
        return $this->status === IntegrationInboxStatus::Open;
    }

    /** Fall aus einer endgültig gescheiterten Outbox-Zustellung. */
    public function isOutboxFailure(): bool {
        return str_starts_with((string) $this->dedupe_key, self::DEDUPE_OUTBOX_FAILED);
    }

    /**
     * Ausgang der gescheiterten Zustellung unklar (gesendet, Antwort fehlt)?
     * Fälle ohne Vermerk stammen aus der Zeit davor und gelten als unklar.
     */
    public function outboxOutcomeUnclear(): bool {
        return (($this->remote_snapshot ?? [])[self::SNAPSHOT_OUTBOX_OUTCOME] ?? null) !== self::OUTBOX_NOT_EXECUTED;
    }

    /** Verschwundener Kalendertermin: kein Fremdstand zum Übernehmen, nur Löschen oder Kenntnisnahme (MVP-1528). */
    public function isRemoteDeletion(): bool {
        return $this->case_type === self::CASE_CONFLICT
            && (($this->remote_snapshot ?? [])['reason'] ?? null) === self::REASON_REMOTE_DELETED;
    }

    /** Fremdstand in einem freigegebenen Monat: lokal bleibt alles stehen, bis der Monat wieder offen ist. */
    public function isLockedMonthCase(): bool {
        return in_array(($this->remote_snapshot ?? [])['reason'] ?? null, [
            self::REASON_LOCKED_MONTH_CHANGED,
            self::REASON_LOCKED_MONTH_CREATED,
            self::REASON_LOCKED_MONTH_DELETED,
        ], true);
    }

    /**
     * Führerschaftskonflikt (MVP-1592): nicht geschrieben, weil ein anderes
     * System den Bereich führt; „übernehmen“ schreibt einmal.
     *
     * @return array{domain: string, owner: string, kind: string}|null
     */
    public function ownershipMarker(): ?array {
        $marker = ($this->remote_snapshot ?? [])[self::SNAPSHOT_OWNERSHIP] ?? null;
        if (! is_array($marker) || ! is_string($marker['domain'] ?? null) || ! is_string($marker['kind'] ?? null)) {
            return null;
        }

        return ['domain' => $marker['domain'], 'owner' => (string) ($marker['owner'] ?? ''), 'kind' => $marker['kind']];
    }

    /**
     * Menschenlesbarer Titel: Outbox-Fehlschläge tragen den Operationsschlüssel
     * (`toggl.entry.create`, `task.update`, …) als Titel und werden übersetzt,
     * Import-Reason-Codes ebenso; alles andere kommt unverändert aus
     * `display_title`. Import-Konflikte setzen gar keinen Titel — dort trägt
     * der Reason-Code die Bedeutung.
     */
    public function displayTitleText(?string $pluginName = null): ?string {
        $title = trim((string) $this->display_title);

        if ($this->isOutboxFailure()) {
            $plugin = $pluginName ?? ucfirst((string) $this->plugin_id);

            return match (1) {
                preg_match('/\.time_entry\.delete$/', $title) => (string) __('Zeit-Löschung nicht nach :plugin übertragen', ['plugin' => $plugin]),
                preg_match('/\.time_entry\.update$/', $title) => (string) __('Zeit-Änderung nicht nach :plugin übertragen', ['plugin' => $plugin]),
                preg_match('/\.entry\.create$/', $title) => (string) __('Neuer Zeiteintrag nicht nach :plugin übertragen', ['plugin' => $plugin]),
                default => (string) __('Übertragung nach :plugin fehlgeschlagen', ['plugin' => $plugin]),
            };
        }

        if ($title === '') {
            $reason = (string) (($this->remote_snapshot ?? [])['reason'] ?? '');

            return match ($reason) {
                'remote_changed_after_export' => (string) __('Zeiteintrag extern geändert (bereits abgerechnet)'),
                'remote_deleted_after_export' => (string) __('Zeiteintrag extern gelöscht (bereits abgerechnet)'),
                self::REASON_LOCKED_MONTH_CHANGED => (string) __('integration.time_import.locked_month.changed'),
                self::REASON_LOCKED_MONTH_CREATED => (string) __('integration.time_import.locked_month.created'),
                self::REASON_LOCKED_MONTH_DELETED => (string) __('integration.time_import.locked_month.deleted'),
                self::REASON_PROJECT_UNMAPPED => (string) __('Projekt ohne Gegenstück in :plugin — Zeiten nicht übertragen', ['plugin' => $pluginName ?? ucfirst((string) $this->plugin_id)]),
                self::REASON_SUPPORTING_DOCUMENTS => (string) __('invoicing.supporting_documents.inbox_title', ['plugin' => $pluginName ?? ucfirst((string) $this->plugin_id)]),
                self::REASON_NUMBER_TAKEN => (string) __('numbering.conflict.title', [
                    'number' => (string) (($this->remote_snapshot ?? [])['number'] ?? ''),
                    'program' => $pluginName ?? ucfirst((string) $this->plugin_id),
                    'holder' => (string) (($this->remote_snapshot ?? [])['holder'] ?? '?'),
                ]),
                default => null,
            };
        }

        return $title;
    }

    /**
     * Der lokale (Haupt-)Kandidat bei conflict/ambiguous.
     *
     * @return MorphTo<Model, $this>
     */
    public function referenceable(): MorphTo {
        return $this->morphTo();
    }

    /**
     * Der lokale Datensatz, auf den der Eintrag aufgelöst wurde.
     *
     * @return MorphTo<Model, $this>
     */
    public function resolvedTo(): MorphTo {
        return $this->morphTo(__FUNCTION__, 'resolved_to_type', 'resolved_to_id');
    }

    /** Bezeichnung der Herkunft eines Falls (Plugin, CSV-Import, E-Mail-Eingang) — Inbox und Arbeitsvorrat. */
    public static function sourceLabel(string $pluginId): string {
        return match ($pluginId) {
            self::PLUGIN_CSV => (string) __('CSV-Import'),
            self::PLUGIN_ICAL_SUBSCRIPTION => (string) __('import.ical_subscription.source_label'),
            \App\Services\Mail\MailIntakeService::PLUGIN_ID => (string) __('E-Mail-Eingang'),
            default => app(\App\Plugins\PluginManager::class)->find($pluginId)?->name() ?? ucfirst($pluginId),
        };
    }

    /** Offene Fälle eines Plugins; `grouped` zählt nur Fälle mit Gruppenschlüssel (Import-Gruppen). */
    public static function openCount(int $organizationId, string $pluginId, bool $grouped = false): int {
        return self::query()
            ->where('organization_id', $organizationId)
            ->where('plugin_id', $pluginId)
            ->where('status', IntegrationInboxStatus::Open)
            ->when($grouped, static fn($query) => $query->whereNotNull('group_key'))
            ->count();
    }

    /**
     * Kandidaten eines Matchers so, wie die Inbox sie in `candidates`
     * speichert und der Zuordnungsdialog sie zeigt.
     *
     * @param  list<array{model: Model, confidence: string, reasons: list<string>}>  $candidates
     * @return list<array{id: int, sqid: string, label: string, confidence: string, reasons: list<string>}>
     */
    public static function candidatePayload(array $candidates): array {
        return array_map(static function (array $candidate): array {
            $model = $candidate['model'];
            $label = $model->getAttribute('name') ?? $model->getAttribute('company');

            return [
                'id' => (int) $model->getKey(),
                'sqid' => (string) $model->getRouteKey(),
                'label' => $label !== null && $label !== '' ? (string) $label : '#' . $model->getKey(),
                'confidence' => $candidate['confidence'],
                'reasons' => $candidate['reasons'],
            ];
        }, $candidates);
    }
}
