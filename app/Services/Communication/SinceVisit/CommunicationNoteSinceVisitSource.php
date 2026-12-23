<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CommunicationNoteSinceVisitSource.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Communication\SinceVisit;

use App\Enums\Communication\CommunicationNoteType;
use App\Models\Communication\CommunicationNote;
use App\Models\Customer\Customer;
use App\Models\Diary\DiaryEntry;
use App\Models\Platform\User;
use App\Services\Timeline\Contracts\SinceVisitSource;
use App\Services\Timeline\SinceVisit\SinceVisitGroup;
use App\Services\Timeline\TimelineItem;
use App\Support\MorphMap;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Support\Facades\Gate;

/**
 * „Neu seit“: zugeordnete Mails und Kommunikationsnotizen (Feature 213). Beim
 * Kunden auch die an seinen Aufträgen; sichtbar wie in der Notizliste
 * (privat, vertraulich, Aufträge ohne Leserecht fallen weg).
 */
final class CommunicationNoteSinceVisitSource implements SinceVisitSource {
    public function supports(Model $subject): bool {
        return $subject instanceof Customer || $subject instanceof DiaryEntry;
    }

    public function groups(Model $subject, User $viewer, CarbonImmutable $since, int $limit): array {
        if (! Gate::forUser($viewer)->allows('viewAny', CommunicationNote::class)) {
            return [];
        }
        $mails = $this->query($subject, $viewer, $since)->where('type', CommunicationNoteType::Email->value);
        $notes = $this->query($subject, $viewer, $since)->where('type', '!=', CommunicationNoteType::Email->value);

        return [
            new SinceVisitGroup('mails', (string) __('since_visit.group.mails'), 'mail', 20, $this->items($mails, $limit), (clone $mails)->count()),
            new SinceVisitGroup('notes', (string) __('since_visit.group.notes'), 'forum', 30, $this->items($notes, $limit), (clone $notes)->count()),
        ];
    }

    /** @return Builder<CommunicationNote> */
    private function query(Model $subject, User $viewer, CarbonImmutable $since): Builder {
        $query = CommunicationNote::query()
            ->where('organization_id', $subject->getAttribute('organization_id'))
            ->where('created_at', '>', $since)
            ->where('created_by_user_id', '!=', $viewer->id)
            ->visibleTo($viewer);
        if ($subject instanceof Customer) {
            return $query->where(static function (Builder $carrier) use ($subject): void {
                $carrier->where(static fn (Builder $own) => $own->where('notable_type', $subject->getMorphClass())->where('notable_id', $subject->id))
                    ->orWhere(static fn (Builder $order) => $order->where('notable_type', MorphMap::alias(DiaryEntry::class))
                        ->whereIn('notable_id', DiaryEntry::query()->where('customer_id', $subject->id)->select('id')));
            });
        }

        return $query->where('notable_type', $subject->getMorphClass())->where('notable_id', $subject->getKey());
    }

    /**
     * @param  Builder<CommunicationNote>  $query
     * @return list<TimelineItem>
     */
    private function items(Builder $query, int $limit): array {
        return array_values((clone $query)->with('creator:id,name')->latest('created_at')->latest('id')->limit($limit)->get()
            ->map(static fn (CommunicationNote $note): TimelineItem => new TimelineItem(
                id: 'note:' . $note->id,
                type: 'communication',
                icon: $note->type === CommunicationNoteType::Email ? 'mail' : 'forum',
                occurredAt: $note->created_at,
                actor: $note->creator?->name,
                title: $note->subject,
                url: route('communication-notes.show', $note),
            ))->all());
    }
}
