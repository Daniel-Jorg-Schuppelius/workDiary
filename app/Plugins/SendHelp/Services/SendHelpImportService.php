<?php
/*
 * Created on   : Tue Dec 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SendHelpImportService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Plugins\SendHelp\Services;

use App\Enums\Integration\IntegrationInboxStatus;
use App\Models\Customer\Customer;
use App\Models\Integration\{ExternalReference, IntegrationInboxItem};
use App\Models\Platform\Organization;
use App\Models\Project\Project;
use App\Models\Time\TimeEntry;
use App\Plugins\SendHelp\Api\{SendHelpApiClient, SendHelpClientFactory};
use App\Plugins\SendHelp\{SendHelpConfig, SendHelpPlugin};
use App\Plugins\Support\{ImportedTimeEntry, MatchingTimeImportService};
use App\Support\{ErrorText, Tz};
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Zeitimport aus SendHelp auf der gemeinsamen {@see MatchingTimeImportService}-
 * Pipeline. Anders als die Fenster-Importe fragt er nicht „alles der letzten
 * Tage“, sondern „alles seit dem letzten Stand“: SendHelp nennt Änderungen und
 * Löschungen selbst. Der Stand rückt je Seite erst weiter, wenn sie
 * verarbeitet ist ({@see SendHelpConfig::timesCursor()}).
 *
 * SendHelp führt je Kunde ein Projekt. Deshalb dient die Kundennummer von dort
 * auch als Fremd-Projekt-ID: Ist ein Kunde einmal im Integrations-Eingang
 * einem Projekt zugeordnet, buchen alle weiteren Zeiten von selbst dorthin.
 */
class SendHelpImportService extends MatchingTimeImportService {
    /** Schutz vor einer Gegenstelle, die immer „weitere“ meldet. */
    private const int MAX_PAGES = 200;

    /** So lange meldet jeder Lauf nach, was im Eingang gebucht wurde — auch wenn SendHelp zwischendurch nicht erreichbar war. */
    private const int BOOKED_REPORT_DAYS = 2;

    protected function pluginId(): string {
        return SendHelpPlugin::ID;
    }

    protected function resolveConfig(int $organizationId): array {
        return SendHelpConfig::resolve($organizationId);
    }

    protected function fallbackDescription(): string {
        return (string) __('SendHelp-Zeit');
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array{created: int, skipped: int, unmatched: int, unresolved_users: int, updated: int, conflicts: int, removed: int, error?: string}
     */
    public function importFromApi(Organization $organization, array $config): array {
        $total = ['created' => 0, 'skipped' => 0, 'unmatched' => 0, 'unresolved_users' => 0, 'updated' => 0, 'conflicts' => 0, 'removed' => 0];

        $client = app(SendHelpClientFactory::class)->for((int) $organization->id);
        if (! $client->isConfigured()) {
            return $total + ['error' => (string) __('SendHelp ist nicht eingerichtet (Adresse und Schlüssel in den Plugin-Einstellungen hinterlegen).')];
        }

        $cursor = SendHelpConfig::timesCursor((int) $organization->id);
        $start = (string) ($config['default_start'] ?? SendHelpConfig::DEFAULT_START);

        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            try {
                $batch = $client->getTimes($cursor);
            } catch (RuntimeException $e) {
                return $total + ['error' => ErrorText::for($e)];
            }

            $entries = [];
            $ids = [];
            $deleted = [];
            foreach ($batch['zeiten'] as $row) {
                $id = trim((string) ($row['kennung'] ?? ''));
                if ($id === '') {
                    continue;
                }
                if ((bool) ($row['geloescht'] ?? false)) {
                    $deleted[] = ImportedTimeEntry::apiKey($id);

                    continue;
                }
                $entry = $this->entryFromRow($organization, $id, $row, $start);
                if ($entry !== null) {
                    $entries[] = $entry;
                    $ids[$entry->entryKey] = $id;
                }
            }

            $result = $this->ingest($organization, $entries, $config);
            foreach ($result as $key => $count) {
                $total[$key] += $count;
            }
            foreach ($deleted as $entryKey) {
                match ($this->removeDeleted($organization, $entryKey)) {
                    'removed' => $total['removed']++,
                    'conflict' => $total['conflicts']++,
                    default => null,
                };
            }

            // Gemeldet wird nur, was hier wirklich als Zeiteintrag steht — nicht, was noch im Eingang wartet.
            $taken = array_values(array_filter($ids, fn (string $id, string $entryKey): bool => $this->alreadyImported($organization, $entryKey), ARRAY_FILTER_USE_BOTH));
            $this->reportTaken($client, $taken);

            // Ohne Fortschritt trotz „weitere“ gäbe es dieselbe Seite noch einmal.
            $advanced = $batch['stand'] > $cursor;
            if ($advanced) {
                $cursor = $batch['stand'];
                SendHelpConfig::rememberTimesCursor((int) $organization->id, $cursor);
            }

            if (! $batch['weitere'] || ! $advanced) {
                break;
            }
        }

        $this->reportTaken($client, $this->bookedFromInbox($organization));

        return $total;
    }

    /**
     * @param  list<string>  $ids
     */
    private function reportTaken(SendHelpApiClient $client, array $ids): void {
        if ($ids === []) {
            return;
        }
        try {
            $client->markTaken($ids);
        } catch (RuntimeException) {
            // Nur eine Anzeige in SendHelp: fehlt sie, ist hier trotzdem alles gebucht.
        }
    }

    /**
     * Zeiten, die jemand im Eingang zugeordnet hat. Der Abruf nennt sie nicht
     * noch einmal, denn in SendHelp hat sich an ihnen nichts geändert. Mehrfach
     * melden schadet nicht: Dort zählt der erste Zeitpunkt.
     *
     * @return list<string>
     */
    private function bookedFromInbox(Organization $organization): array {
        $keys = IntegrationInboxItem::query()->withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->where('plugin_id', $this->pluginId())
            ->whereIn('status', [IntegrationInboxStatus::ResolvedCreated, IntegrationInboxStatus::ResolvedLinked])
            ->where('resolved_at', '>=', now()->subDays(self::BOOKED_REPORT_DAYS))
            ->whereLike('dedupe_key', self::EXT_TYPE_ENTRY . ':%')
            ->pluck('external_id')
            ->all();

        $ids = [];
        foreach ($keys as $key) {
            if (is_string($key) && $this->alreadyImported($organization, $key)) {
                $ids[] = Str::after($key, ImportedTimeEntry::apiKey(''));
            }
        }

        return $ids;
    }

    /** Der Kunde, dem eine Kundennummer aus SendHelp schon zugeordnet ist — durch eine gebuchte Zeit oder den Kundenabgleich. */
    public function linkedCustomer(Organization $organization, int $remoteId): ?Customer {
        $target = $this->resolveByReference($organization, self::EXT_TYPE_CLIENT_ID, (string) $remoteId);

        return $target instanceof Customer ? $target : null;
    }

    /** Das Projekt, in das die Zeiten dieses Kunden aus SendHelp laufen — SendHelp führt je Kunde eines. */
    public function linkedProject(Organization $organization, int $remoteId): ?Project {
        $target = $this->resolveByReference($organization, self::EXT_TYPE_PROJECT_ID, (string) $remoteId);

        return $target instanceof Project ? $target : null;
    }

    public function linkCustomer(Organization $organization, int $remoteId, Customer $customer): void {
        $this->rememberReference($organization, self::EXT_TYPE_CLIENT_ID, (string) $remoteId, $customer);
    }

    /**
     * SendHelp nennt Tag, Dauer und — wenn bekannt — die Uhrzeit beim Betreuer.
     *
     * @param  array<string, mixed>  $row
     */
    private function entryFromRow(Organization $organization, string $id, array $row, string $defaultStart): ?ImportedTimeEntry {
        $day = (string) ($row['tag'] ?? '');
        $minutes = is_numeric($row['minuten'] ?? null) ? (int) $row['minuten'] : 0;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) !== 1 || $minutes < 1) {
            return null;
        }

        $begin = is_string($row['beginn'] ?? null) && preg_match('/^\d{2}:\d{2}$/', $row['beginn']) === 1 ? $row['beginn'] : $defaultStart;
        $startedAt = CarbonImmutable::parse($day . ' ' . $begin, Tz::ofOrganization($organization));

        $customer = self::text($row['kunde'] ?? null);
        $customerId = is_numeric($row['kundeId'] ?? null) ? (int) $row['kundeId'] : null;

        return new ImportedTimeEntry(
            entryKey: ImportedTimeEntry::apiKey($id),
            clientName: $customer,
            projectName: self::text($row['projekt'] ?? null) ?? $customer,
            activity: null,
            description: self::text($row['wofuer'] ?? null),
            startedAt: $startedAt,
            endedAt: $startedAt->addMinutes($minutes),
            userEmail: self::text($row['betreuerMail'] ?? null),
            source: ImportedTimeEntry::SOURCE_API,
            clientId: $customerId,
            projectId: $customerId,
        );
    }

    /**
     * In SendHelp gelöscht. Nicht abgerechnete Zeiten verschwinden, abgerechnete
     * bleiben stehen und melden den Konflikt — wie beim Löschabgleich der
     * Fenster-Importe, nur je Eintrag statt je Zeitraum.
     *
     * @return 'removed'|'conflict'|'unknown'
     */
    private function removeDeleted(Organization $organization, string $entryKey): string {
        $reference = ExternalReference::query()
            ->forPlugin($organization, $this->pluginId(), self::EXT_TYPE_ENTRY)
            ->forExternalId($entryKey)
            ->first();
        $timeEntry = $reference?->referenceable;
        if ($reference === null || ! $timeEntry instanceof TimeEntry) {
            // Nie gebucht: höchstens ein Fall im Eingang, der sich damit erledigt hat.
            $this->dismissPending($organization, $entryKey);

            return 'unknown';
        }

        if ($timeEntry->exported) {
            $this->recordRemoteDeletionConflict($organization, $reference, $timeEntry, self::EXT_TYPE_ENTRY);

            return 'conflict';
        }

        if ($this->monthLocked((int) $timeEntry->user_id, $this->entryDay($organization, $timeEntry))) {
            $this->recordLockedMonthCase($organization, IntegrationInboxItem::REASON_LOCKED_MONTH_DELETED, self::EXT_TYPE_ENTRY, $entryKey, $timeEntry, []);

            return 'conflict';
        }

        $this->closeLockedMonthCase($organization, $entryKey, IntegrationInboxStatus::ResolvedRemote, null);
        $timeEntry->delete();
        $reference->delete();

        return 'removed';
    }

    /** Offene Zuordnungsfälle einer Zeit, die es drüben nicht mehr gibt. */
    private function dismissPending(Organization $organization, string $entryKey): void {
        IntegrationInboxItem::query()->withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->where('plugin_id', $this->pluginId())
            ->where('external_id', $entryKey)
            ->where('status', IntegrationInboxStatus::Open)
            ->get()
            ->each(fn (IntegrationInboxItem $item) => $this->resolveItem($item, IntegrationInboxStatus::Dismissed, null));
    }

    private static function text(mixed $value): ?string {
        $text = is_string($value) ? trim($value) : '';

        return $text === '' ? null : $text;
    }
}
