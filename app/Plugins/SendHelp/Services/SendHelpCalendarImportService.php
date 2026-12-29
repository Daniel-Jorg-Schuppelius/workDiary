<?php
/*
 * Created on   : Tue Dec 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SendHelpCalendarImportService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\SendHelp\Services;

use App\Enums\Integration\IntegrationInboxStatus;
use App\Models\Integration\{ExternalReference, IntegrationInboxItem};
use App\Models\Platform\Organization;
use App\Plugins\SendHelp\Api\SendHelpClientFactory;
use App\Plugins\SendHelp\{SendHelpConfig, SendHelpPlugin};
use App\Plugins\Support\Calendar\{CalendarImportStager, RemoteCalendarPublishService};
use App\Support\ErrorText;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Termine aus SendHelp als Vorschläge im Integrations-Eingang — der Rückimport
 * der Kalender-Plugins ({@see CalendarImportStager}), nur dass SendHelp jeden
 * Termin einer Reihe einzeln nennt und Löschungen selbst meldet.
 *
 * - neu im Fenster → Vorschlag; ändert er sich vor der Entscheidung, zieht der Vorschlag mit;
 * - angenommen und in SendHelp geändert → Konflikt mit dem dortigen Stand;
 * - in SendHelp abgesagt → offener Vorschlag entfällt, ein angenommener Termin bekommt einen Hinweis.
 *
 * Gelesen wird jedes Mal alles: Ein wiederkehrender Termin steht in SendHelp
 * gut ein Jahr im Voraus, hier soll er erst kurz vorher zum Vorschlag werden.
 * Ein Abruf „nur Änderungen“ sähe ihn dann nie wieder.
 */
class SendHelpCalendarImportService {
    /** Schutz vor einer Gegenstelle, die immer „weitere“ meldet. */
    private const int MAX_PAGES = 50;

    /** So weit zurück wird ein Termin noch zum Vorschlag. */
    private const int DAYS_BACK = 7;

    public function __construct(
        private readonly CalendarImportStager $stager,
        private readonly SendHelpImportService $import,
    ) {}

    /**
     * @return array{proposals: int, conflicts: int, deleted: int, error?: string}
     */
    public function run(Organization $organization): array {
        $counters = ['proposals' => 0, 'conflicts' => 0, 'deleted' => 0];
        $config = SendHelpConfig::resolve((int) $organization->id);
        $client = app(SendHelpClientFactory::class)->for((int) $organization->id);
        if (! $config['import_calendar'] || ! $client->isConfigured()) {
            return $counters;
        }

        $rows = [];
        $cursor = 0;
        try {
            for ($page = 0; $page < self::MAX_PAGES; $page++) {
                $batch = $client->getAppointments($cursor);
                array_push($rows, ...$batch['termine']);
                if (! $batch['weitere'] || $batch['stand'] <= $cursor) {
                    break;
                }
                $cursor = $batch['stand'];
            }
        } catch (RuntimeException $e) {
            // Mit halber Liste nichts entscheiden.
            return $counters + ['error' => ErrorText::for($e)];
        }

        /** @var Collection<string, ExternalReference> $references */
        $references = ExternalReference::query()
            ->forPlugin($organization, SendHelpPlugin::ID, RemoteCalendarPublishService::EXTERNAL_TYPE)
            ->get()
            ->keyBy('external_id');
        $from = CarbonImmutable::now()->subDays(self::DAYS_BACK);
        $until = CarbonImmutable::now()->addDays($config['calendar_import_days']);

        foreach ($rows as $row) {
            $id = trim((string) ($row['kennung'] ?? ''));
            if ($id === '') {
                continue;
            }
            $reference = $references->get($id);

            if ((bool) ($row['geloescht'] ?? false)) {
                $this->stager->dismissRemote((int) $organization->id, SendHelpPlugin::ID, $id);
                $this->dismissConflicts($organization, $id);
                // Nur ein hier angenommener Termin ist ein Handlungsfall.
                if ($reference instanceof ExternalReference && $this->stager->stageCase((int) $organization->id, SendHelpPlugin::ID, $this->subtitle(), CalendarImportStager::DELETED_PREFIX . $id, IntegrationInboxItem::CASE_UNMATCHED, ['remote_id' => $id], (string) __('In SendHelp abgesagt'), $reference)) {
                    $counters['deleted']++;
                }

                continue;
            }

            $start = is_string($row['beginn'] ?? null) ? CarbonImmutable::parse($row['beginn']) : null;
            $minutes = is_numeric($row['minuten'] ?? null) ? (int) $row['minuten'] : 0;
            if ($start === null || $minutes < 1 || $start->lt($from) || $start->gt($until)) {
                continue;
            }
            $snapshot = $this->snapshot($id, $row, $start, $minutes);

            if ($reference instanceof ExternalReference) {
                if ($this->changed($reference, $snapshot) && $this->stager->stageCase((int) $organization->id, SendHelpPlugin::ID, $this->subtitle(), 'calendar-conflict:' . $id . ':' . (int) ($row['stand'] ?? 0), IntegrationInboxItem::CASE_CONFLICT, $snapshot, $snapshot['subject'], $reference)) {
                    $counters['conflicts']++;
                }

                continue;
            }

            if ($this->stager->upsertOccurrence((int) $organization->id, SendHelpPlugin::ID, $this->subtitle(), [
                'key' => 'calendar-proposal:' . $id,
                'title' => $snapshot['subject'],
                'snapshot' => $snapshot,
                'mapped' => $this->eventAttributes($organization, $row, $snapshot, $start, $minutes),
            ])) {
                $counters['proposals']++;
            }
        }

        return $counters;
    }

    /** Ein offener Konflikt über einen Stand, den es in SendHelp nicht mehr gibt, hat sich erledigt: Es bleibt der Hinweis auf die Absage. */
    private function dismissConflicts(Organization $organization, string $id): void {
        IntegrationInboxItem::query()
            ->where('organization_id', $organization->id)
            ->where('plugin_id', SendHelpPlugin::ID)
            ->where('status', IntegrationInboxStatus::Open)
            ->whereLikeEscaped('dedupe_key', 'calendar-conflict:' . $id . ':', 'prefix')
            ->update(['status' => IntegrationInboxStatus::Dismissed, 'resolved_at' => now()]);
    }

    private function subtitle(): string {
        return 'SendHelp';
    }

    /**
     * Der Stand in SendHelp, wie ihn der Eingang zeigt und beim Annehmen an der Verknüpfung ablegt.
     *
     * @param  array<string, mixed>  $row
     * @return array{remote_id: string, subject: string, start: string, end: string, timezone: string, location: null, organizer: ?string, is_all_day: bool, recurrence: null, url: ?string}
     */
    private function snapshot(string $id, array $row, CarbonImmutable $start, int $minutes): array {
        $customer = self::text($row['kunde'] ?? null);
        $title = self::text($row['titel'] ?? null);

        return [
            'remote_id' => $id,
            'subject' => match (true) {
                $customer !== null && $title !== null => $customer . ': ' . $title,
                default => $title ?? $customer ?? (string) __('SendHelp-Termin'),
            },
            'start' => $start->utc()->toIso8601String(),
            'end' => $start->addMinutes($minutes)->utc()->toIso8601String(),
            'timezone' => 'UTC',
            'location' => null,
            'organizer' => self::text($row['betreuerMail'] ?? null),
            'is_all_day' => false,
            'recurrence' => null,
            'url' => self::text($row['adresse'] ?? null),
        ];
    }

    /**
     * Hat sich in SendHelp geändert, was hier beim Annehmen stand? Verglichen
     * wird mit dem Stand an der Verknüpfung, nicht mit dem Termin hier: Wer
     * ihn hier ändert, hat damit keinen Konflikt ausgelöst.
     *
     * @param  array<string, mixed>  $snapshot
     */
    private function changed(ExternalReference $reference, array $snapshot): bool {
        $known = (array) $reference->payload;
        foreach (['subject', 'start', 'end'] as $field) {
            if (! isset($known[$field]) || $known[$field] !== $snapshot[$field]) {
                // Ohne Stand von damals (etwa eine von Hand gesetzte Verknüpfung) gibt es nichts zu vergleichen.
                return isset($known[$field]);
            }
        }

        return false;
    }

    /**
     * Event-Attribute für „Neu anlegen“ aus der Inbox. Zeiten in der App-Zeitzone, wie bei den anderen Kalendern.
     *
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    private function eventAttributes(Organization $organization, array $row, array $snapshot, CarbonImmutable $start, int $minutes): array {
        $timezone = (string) config('app.timezone', 'Europe/Berlin');
        $attributes = [
            'title' => $snapshot['subject'],
            'event_type' => 'meeting',
            'started_at' => $start->setTimezone($timezone)->format('Y-m-d H:i:s'),
            'ended_at' => $start->addMinutes($minutes)->setTimezone($timezone)->format('Y-m-d H:i:s'),
            'is_all_day' => false,
            'timezone' => $timezone,
        ];

        $note = self::text($row['notiz'] ?? null);
        if ($note !== null) {
            $attributes['description'] = $note;
        }
        // Betreuer und Kunde über dieselben Zuordnungen wie bei den Zeiten.
        $userId = $this->import->resolveImportUser($organization, self::text($row['betreuerMail'] ?? null));
        if ($userId !== null) {
            $attributes['responsible_user_id'] = $userId;
        }
        $customer = is_numeric($row['kundeId'] ?? null) ? $this->import->linkedCustomer($organization, (int) $row['kundeId']) : null;
        if ($customer !== null) {
            $attributes['customer_id'] = $customer->getKey();
        }

        return $attributes;
    }

    private static function text(mixed $value): ?string {
        $text = is_string($value) ? trim($value) : '';

        return $text === '' ? null : $text;
    }
}
