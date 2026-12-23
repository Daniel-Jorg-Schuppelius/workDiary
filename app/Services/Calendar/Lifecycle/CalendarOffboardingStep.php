<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CalendarOffboardingStep.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Calendar\Lifecycle;

use App\Enums\Event\EventVisibility;
use App\Models\Calendar\{CalendarShare, Event};
use App\Models\Platform\User;
use App\Services\Org\Contracts\OffboardingStep;
use Illuminate\Database\Eloquent\Builder;

/**
 * Austritt (Feature 209, MVP-2084). Blockiert nie; beim Vollzug:
 *
 * - alle Kalenderfreigaben der Person enden, erteilte wie erhaltene;
 * - ihre privaten Termine ohne weitere Teilnehmende werden gelöscht — sie
 *   sieht niemand mehr, und sie sind persönliche Daten ohne Zweck. Private
 *   Termine mit weiteren Teilnehmenden bleiben, denn sie stehen auch in deren
 *   Kalendern.
 *
 * Nicht private Termine sind Daten der Organisation und bleiben. Idempotent.
 */
final class CalendarOffboardingStep implements OffboardingStep {
    public function blockers(User $member): array {
        return [];
    }

    public function onExit(User $member): void {
        $organizationId = (int) $member->organization_id;

        CalendarShare::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where(fn (Builder $q) => $q->where('owner_user_id', $member->id)->orWhere('grantee_user_id', $member->id))
            ->get()
            ->each(fn (CalendarShare $share): ?bool => $share->delete());

        Event::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('responsible_user_id', $member->id)
            ->where('visibility', EventVisibility::Private->value)
            ->whereDoesntHave('participants', fn (Builder $q) => $q->where('users.id', '!=', $member->id))
            ->get()
            ->each(fn (Event $event): ?bool => $event->delete());
    }
}
