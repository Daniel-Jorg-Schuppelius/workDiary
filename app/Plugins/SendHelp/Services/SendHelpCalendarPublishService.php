<?php
/*
 * Created on   : Tue Dec 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SendHelpCalendarPublishService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\SendHelp\Services;

use App\Models\Calendar\Event;
use App\Models\Customer\Customer;
use App\Models\Integration\ExternalReference;
use App\Models\Platform\Organization;
use App\Plugins\SendHelp\Api\{SendHelpApiClient, SendHelpClientFactory};
use App\Plugins\SendHelp\{SendHelpConfig, SendHelpPlugin};
use App\Plugins\Support\Calendar\{OrganizationEventSource, RemoteCalendarEvent, RemoteCalendarPublishService};
use App\Plugins\Support\MatchingTimeImportService;
use RuntimeException;
use Throwable;

/**
 * Termine aus workDiary stehen in SendHelp in der Wochenansicht und warnen
 * dort vor Überschneidungen. Ändern lassen sie sich nur hier — jeder Termin
 * gehört dem Programm, in dem er angelegt wurde.
 *
 * Übertragen wird nur, was einen Betreuer von SendHelp betrifft: Termine,
 * deren Verantwortlicher dort mit derselben E-Mail-Adresse geführt wird.
 * Alles andere, und private Termine ohnehin, bleibt hier — ebenso Termine,
 * die aus SendHelp angenommen wurden. Der Abgleich selbst
 * ist der gemeinsame {@see RemoteCalendarPublishService}.
 */
class SendHelpCalendarPublishService {
    public function __construct(
        private readonly RemoteCalendarPublishService $publisher,
        private readonly OrganizationEventSource $events,
    ) {}

    /**
     * Vollabgleich: anlegen, ändern und in SendHelp entfernen, was hier abgesagt, gelöscht oder umgehängt wurde.
     *
     * @return array{published: int, deleted: int, unchanged: int, failed: int}
     */
    public function publish(Organization $organization): array {
        return $this->run($organization, fn (): array => $this->events->itemsFor($organization), removeOrphans: true);
    }

    /**
     * Ein einzelner Termin, sofort nach seiner Änderung.
     *
     * @return array{published: int, deleted: int, unchanged: int, failed: int}
     */
    public function publishItem(Organization $organization, RemoteCalendarEvent $item): array {
        return $this->run($organization, fn (): array => [$item], removeOrphans: false);
    }

    /**
     * @param  \Closure(): list<RemoteCalendarEvent>  $events
     * @return array{published: int, deleted: int, unchanged: int, failed: int}
     */
    private function run(Organization $organization, \Closure $events, bool $removeOrphans): array {
        $counters = RemoteCalendarPublishService::NO_COUNTS;
        $client = app(SendHelpClientFactory::class)->for((int) $organization->id);
        if (! SendHelpConfig::resolve((int) $organization->id)['publish_calendar'] || ! $client->isConfigured()) {
            return $counters;
        }

        try {
            $items = $this->itemsFor($organization, $events(), $client);

            return $this->publisher->publish(SendHelpPlugin::ID, new SendHelpCalendarConnection((int) $organization->id), new SendHelpCalendarGateway($client), $items, removeOrphans: $removeOrphans);
        } catch (Throwable) {
            // Etwa die Betreuerliste nicht abrufbar: nichts anfassen, der nächste Lauf holt es nach.
            $counters['failed']++;

            return $counters;
        }
    }

    /**
     * @param  list<RemoteCalendarEvent>  $events
     * @return list<SendHelpCalendarItem>
     *
     * @throws RuntimeException wenn SendHelp die Betreuer nicht nennt
     */
    private function itemsFor(Organization $organization, array $events, SendHelpApiClient $client): array {
        if ($events === []) {
            return [];
        }

        $supporters = $client->getSupporters();
        $eventType = (new Event)->getMorphClass();
        $models = Event::query()->withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->whereIn('id', array_map(static fn (RemoteCalendarEvent $e): int => $e->referenceableId(), array_filter($events, static fn (RemoteCalendarEvent $e): bool => $e->referenceableType() === $eventType)))
            ->with('responsibleUser')
            ->get()
            ->keyBy('id');
        $customers = $this->customerIds($organization);
        $imported = $this->importedEventIds($organization, $eventType);

        $items = [];
        foreach ($events as $event) {
            // Aus SendHelp angenommen: Dort steht der Termin schon, als eigener. Ihn zurückzuschicken, zeigte ihn doppelt.
            if ($event->referenceableType() === $eventType && isset($imported[$event->referenceableId()])) {
                continue;
            }
            $model = $event->referenceableType() === $eventType ? $models->get($event->referenceableId()) : null;
            $mail = mb_strtolower(trim((string) $model?->responsibleUser?->email));
            $items[] = new SendHelpCalendarItem(
                $event,
                $mail !== '' ? ($supporters[$mail] ?? null) : null,
                $model?->customer_id !== null ? ($customers[(int) $model->customer_id] ?? null) : null,
                $model instanceof Event ? $this->url($model) : null,
            );
        }

        return $items;
    }

    /**
     * Kunden, die einer Kundennummer von SendHelp zugeordnet sind — dieselbe
     * Zuordnung wie bei Zeiten und Stammdaten.
     *
     * @return array<int, int> Kunde hier → Kundennummer in SendHelp
     */
    private function customerIds(Organization $organization): array {
        $map = [];
        $references = ExternalReference::query()
            ->forPlugin($organization, SendHelpPlugin::ID, MatchingTimeImportService::EXT_TYPE_CLIENT_ID)
            ->forReferenceableType(Customer::class)
            ->get(['referenceable_id', 'external_id']);
        foreach ($references as $reference) {
            if (is_numeric($reference->external_id)) {
                $map[(int) $reference->referenceable_id] = (int) $reference->external_id;
            }
        }

        return $map;
    }

    /**
     * Termine, die über den Integrations-Eingang aus SendHelp kamen. Ihre
     * Verknüpfung trägt den Stand von dort, die veröffentlichter Termine den
     * Fingerabdruck des Publish.
     *
     * @return array<int, true>
     */
    private function importedEventIds(Organization $organization, string $eventType): array {
        $ids = [];
        $references = ExternalReference::query()
            ->forPlugin($organization, SendHelpPlugin::ID, RemoteCalendarPublishService::EXTERNAL_TYPE)
            ->where('referenceable_type', $eventType)
            ->get(['referenceable_id', 'payload']);
        foreach ($references as $reference) {
            if (! isset(((array) $reference->payload)['hash'])) {
                $ids[(int) $reference->referenceable_id] = true;
            }
        }

        return $ids;
    }

    private function url(Event $event): ?string {
        try {
            $url = route('calendar.appointments.show', $event);
        } catch (Throwable) {
            return null;
        }

        return str_starts_with($url, 'http') ? $url : null;
    }
}
