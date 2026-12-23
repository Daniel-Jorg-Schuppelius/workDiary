<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ActivitySinceVisitSource.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Timeline\SinceVisit;

use App\Models\Platform\User;
use App\Services\Timeline\ActivityFeedService;
use App\Services\Timeline\Contracts\SinceVisitSource;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/** „Neu seit“: Änderungen und Journal-Ereignisse am Gegenstand selbst (Feature 213), sichtbar wie der Aktivitäts-Feed. */
final class ActivitySinceVisitSource implements SinceVisitSource {
    public function __construct(private readonly ActivityFeedService $feed) {}

    public function supports(Model $subject): bool {
        return true;
    }

    public function groups(Model $subject, User $viewer, CarbonImmutable $since, int $limit): array {
        if (! Gate::forUser($viewer)->allows('view', $subject)) {
            return [];
        }
        $feed = $this->feed->since($subject, $since, (int) $viewer->id, $limit);

        return [new SinceVisitGroup('activity', (string) __('since_visit.group.activity'), 'history', 90, $feed['items'], $feed['total'])];
    }
}
