<?php
/*
 * Created on   : Tue Dec 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SendHelpCalendarGateway.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\SendHelp\Services;

use App\Plugins\SendHelp\Api\SendHelpApiClient;
use App\Plugins\Support\Calendar\{RemoteCalendarGateway, RemoteCalendarItem};
use RuntimeException;

/**
 * Bringt Termine aus workDiary als Fremdtermine nach SendHelp. Dort lassen sie
 * sich nur ansehen; anlegen und ändern ist dasselbe PUT unter derselben Kennung.
 * Fehler werden zu `null`/`false` — der Publish-Service zählt sie und versucht
 * es beim nächsten Lauf erneut.
 */
class SendHelpCalendarGateway implements RemoteCalendarGateway {
    public function __construct(private readonly SendHelpApiClient $client) {}

    public function createEvent(RemoteCalendarItem $event): ?string {
        if (! $event instanceof SendHelpCalendarItem) {
            return null;
        }

        return $this->put($event->remoteId(), $event) ? $event->remoteId() : null;
    }

    public function updateEvent(string $remoteId, RemoteCalendarItem $event): bool {
        return $event instanceof SendHelpCalendarItem && $this->put($remoteId, $event);
    }

    public function deleteEvent(string $remoteId): bool {
        try {
            $this->client->deleteForeignAppointment($remoteId);

            return true;
        } catch (RuntimeException) {
            return false;
        }
    }

    /** SendHelp kennt nur einen Kalender. */
    public function listCalendars(): array {
        return [];
    }

    public function probe(): void {
        $this->client->probe();
    }

    private function put(string $remoteId, SendHelpCalendarItem $item): bool {
        try {
            $this->client->putForeignAppointment($remoteId, $item->payload());

            return true;
        } catch (RuntimeException) {
            return false;
        }
    }
}
