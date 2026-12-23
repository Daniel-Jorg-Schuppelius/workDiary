<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DocumentSinceVisitSource.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Document\SinceVisit;

use App\Enums\User\Permission;
use App\Models\Customer\Customer;
use App\Models\Diary\DiaryEntry;
use App\Models\Document\Document;
use App\Models\Platform\User;
use App\Services\Timeline\Contracts\SinceVisitSource;
use App\Services\Timeline\SinceVisit\SinceVisitGroup;
use App\Services\Timeline\TimelineItem;
use App\Support\MorphMap;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Support\Facades\Gate;

/**
 * „Neu seit“: neue Dokumente (Feature 213) — beim Kunden die volle Trägerkette
 * wie im Dokumenten-Panel, ohne vertrauliche Dokumente Dritter und ohne
 * Dokumente an Aufträgen, die die Person nicht öffnen darf.
 */
final class DocumentSinceVisitSource implements SinceVisitSource {
    public function supports(Model $subject): bool {
        return $subject instanceof Customer || $subject instanceof DiaryEntry;
    }

    public function groups(Model $subject, User $viewer, CarbonImmutable $since, int $limit): array {
        if (! Gate::forUser($viewer)->allows('viewAny', Document::class)) {
            return [];
        }
        $query = Document::query()
            ->where('organization_id', $subject->getAttribute('organization_id'))
            ->visibleTo($viewer)
            ->ofCarrier($subject)
            ->where('created_at', '>', $since)
            ->where('created_by_user_id', '!=', $viewer->id);
        if (! $viewer->can(Permission::DiaryViewAny->value)) {
            $query->where(static function (Builder $carrier) use ($viewer): void {
                $carrier->where('documentable_type', '!=', MorphMap::alias(DiaryEntry::class))
                    ->orWhereIn('documentable_id', DiaryEntry::query()->visibleInBulkTo($viewer)->select('id'));
            });
        }

        $items = array_values((clone $query)->with('creator:id,name')->latest('created_at')->latest('id')->limit($limit)->get()
            ->map(static fn (Document $document): TimelineItem => new TimelineItem(
                id: 'document:' . $document->id,
                type: 'document',
                icon: 'description',
                occurredAt: $document->created_at,
                actor: $document->creator?->name,
                title: $document->title,
                url: route('documents.show', $document),
            ))->all());

        return [new SinceVisitGroup('documents', (string) __('since_visit.group.documents'), 'folder', 40, $items, $query->count())];
    }
}
