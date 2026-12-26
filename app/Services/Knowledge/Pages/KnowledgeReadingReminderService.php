<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : KnowledgeReadingReminderService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Knowledge\Pages;

use App\Enums\Notification\NotificationEvent;
use App\Enums\User\Permission;
use App\Models\Knowledge\{KnowledgePage, KnowledgePageReminder};
use App\Models\Platform\{Organization, User};
use App\Services\Notification\NotificationDispatcher;
use App\Support\Tz;
use Carbon\CarbonImmutable;

/**
 * Erinnerung an befristete Pflichtlektüre (Feature 191, MVP-2077).
 *
 * Am Fälligkeitstag (Ortstag der Organisation) bekommt jede Person, die die
 * freigegebene Fassung noch nicht bestätigt hat, EINE gebündelte Meldung.
 * Jede Seite meldet je Person und Fassung höchstens einmal
 * (`knowledge_page_reminders`) — nicht täglich: Überfälliges bleibt im
 * Arbeitsvorrat der Person und in der Liste der Verantwortlichen sichtbar.
 * Holt ein Lauf einen verpassten Tag nach, erinnert er an alles, was bis heute
 * fällig geworden ist.
 */
final class KnowledgeReadingReminderService {
    private const int TITLES_IN_MESSAGE = 5;

    public function __construct(
        private readonly KnowledgeReadingService $readings,
        private readonly NotificationDispatcher $dispatcher,
    ) {}

    /** @return int erinnerte Personen */
    public function remind(Organization $organization): int {
        $today = Tz::today($organization);
        /** @var array<int, array{user: User, pages: list<array{page: KnowledgePage, due_on: CarbonImmutable}>}> $bundles */
        $bundles = [];
        foreach ($this->readings->pagesWithDeadline((int) $organization->id) as $page) {
            foreach ($this->readings->overdueReaders($page, $organization, $today) as $row) {
                if (! $this->claim($page, $row['user'], $row['due_on'])) {
                    continue;
                }
                $userId = (int) $row['user']->id;
                $bundles[$userId] ??= ['user' => $row['user'], 'pages' => []];
                $bundles[$userId]['pages'][] = ['page' => $page, 'due_on' => $row['due_on']];
            }
        }

        foreach ($bundles as $bundle) {
            $this->notify($bundle['user'], $bundle['pages']);
        }

        return count($bundles);
    }

    /** Der eindeutige Schlüssel (Seite, Person, Fassung) ist die Sperre gegen Doppelmeldungen. */
    private function claim(KnowledgePage $page, User $user, CarbonImmutable $dueOn): bool {
        return KnowledgePageReminder::query()->insertOrIgnore([
            'organization_id' => $page->organization_id,
            'knowledge_page_id' => $page->id,
            'user_id' => $user->id,
            'version' => (int) $page->approved_version,
            'due_on' => $dueOn->toDateString(),
            'reminded_at' => CarbonImmutable::now(),
        ]) === 1;
    }

    /** @param  list<array{page: KnowledgePage, due_on: CarbonImmutable}>  $pages */
    private function notify(User $user, array $pages): void {
        usort($pages, static fn (array $a, array $b): int => [$a['due_on']->toDateString(), $a['page']->title] <=> [$b['due_on']->toDateString(), $b['page']->title]);
        $first = $pages[0]['page'];
        $titles = implode(', ', array_slice(array_map(static fn (array $row): string => (string) $row['page']->title, $pages), 0, self::TITLES_IN_MESSAGE));
        $titleParams = ['count' => count($pages)];
        $messageParams = ['titles' => $titles];
        $this->dispatcher->notify(NotificationEvent::KnowledgePageReadingDue, $first, $user, [
            'title' => (string) __('knowledge_pages.notification.reading.title', $titleParams),
            'title_key' => 'knowledge_pages.notification.reading.title',
            'title_params' => $titleParams,
            'message' => (string) __('knowledge_pages.notification.reading.message', $messageParams),
            'message_key' => 'knowledge_pages.notification.reading.message',
            'message_params' => $messageParams,
            'url' => route('knowledge.readings.index'),
            'due_at' => $pages[0]['due_on'],
            // Persönliche Meldung: nicht an Webhook, Chat-Kanal oder Kalender der Organisation.
            'required_ability' => Permission::KnowledgePageViewAny->value,
        ]);
    }
}
