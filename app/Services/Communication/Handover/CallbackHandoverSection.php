<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CallbackHandoverSection.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Communication\Handover;

use App\Models\Communication\CommunicationNote;
use App\Services\Delegation\Contracts\HandoverSection;
use App\Services\Delegation\Dto\{HandoverRow, HandoverRows, HandoverScope};
use App\Support\Tz;
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Support\Facades\Gate;

/**
 * Übergabezettel (Feature 202, MVP-2056): offene Rückrufbitten und nächste
 * Schritte der vertretenen Person. Private Notizen anderer bleiben
 * unsichtbar ({@see CommunicationNote::scopeVisibleTo()}); was der Betrachter
 * nicht sieht, zählt der Abschnitt nicht einmal als verborgen.
 */
final class CallbackHandoverSection implements HandoverSection {
    private const int LIMIT = 200;

    public function key(): string {
        return 'callbacks';
    }

    public function label(): string {
        return (string) __('handover.section.callbacks');
    }

    public function icon(): string {
        return 'phone_callback';
    }

    public function order(): int {
        return 40;
    }

    public function rows(HandoverScope $scope): HandoverRows {
        $gate = Gate::forUser($scope->viewer);
        $represented = $scope->represented;
        $notes = CommunicationNote::query()
            ->where('organization_id', $scope->organization->id)
            ->openFollowUps()
            ->where(static fn ($q) => $q->where('next_action_user_id', $represented->id)
                ->orWhere(static fn ($own) => $own->whereNull('next_action_user_id')->where('created_by_user_id', $represented->id)))
            ->visibleTo($scope->viewer)
            ->orderByRaw('next_action_due_at is null')
            ->orderBy('next_action_due_at')
            ->limit(self::LIMIT)
            ->get();

        $rows = [];
        $hidden = 0;
        foreach ($notes as $note) {
            if (! $gate->allows('view', $note)) {
                $hidden++;

                continue;
            }
            $rows[] = new HandoverRow(
                title: StringHelper::truncate((string) $note->next_action, 120, '…'),
                url: route('communication-notes.index', ['note' => $note->sqid, 'open_followups' => 1]),
                subject: $note,
                context: $note->notableKindLabel(),
                due: $note->next_action_due_at !== null ? CarbonImmutable::instance($note->next_action_due_at)->setTimezone(Tz::current()) : null,
            );
        }

        return new HandoverRows($rows, $hidden);
    }
}
