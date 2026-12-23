<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PortalChangeWorkItemSource.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Customer\WorkQueue;

use App\Enums\Customer\PortalChangeRequestStatus;
use App\Enums\User\Permission;
use App\Enums\WorkQueue\WorkItemCategory;
use App\Models\Customer\PortalChangeRequest;
use App\Models\Platform\{Organization, User};
use App\Services\Licensing\FeatureFlagResolver;
use App\Services\WorkQueue\Contracts\WorkItemSource;
use App\Services\WorkQueue\Dto\WorkItem;
use Illuminate\Support\Facades\Gate;

/**
 * Offene Änderungsmeldungen aus dem Kundenportal (Feature 218, MVP-2071) für
 * Personen mit `portal.changes.decide`. Wer die erste Bestätigung einer
 * Bankverbindung gab, sieht die Meldung nicht mehr — die zweite gibt eine andere Person.
 * Der Schlüssel gleicht dem des Genehmigungs-Eingangs, der Vorrat zeigt den Fall einmal.
 */
final class PortalChangeWorkItemSource implements WorkItemSource {
    private const string ROUTE = 'customer-change-requests.show';

    public function __construct(private readonly FeatureFlagResolver $features) {}

    public function key(): string {
        return 'portal_change';
    }

    public function label(): string {
        return (string) __('portal_changes.work_queue.source');
    }

    public function category(): WorkItemCategory {
        return WorkItemCategory::Approval;
    }

    public function available(User $viewer): bool {
        return $this->features->routeEnabled(self::ROUTE)
            && Gate::forUser($viewer)->allows(Permission::PortalChangesDecide->value);
    }

    public function items(User $viewer, Organization $organization): iterable {
        $open = PortalChangeRequest::query()->withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->whereIn('status', PortalChangeRequestStatus::openValues())
            ->where(static fn ($query) => $query->whereNull('confirmed_user_id')->orWhere('confirmed_user_id', '!=', $viewer->id))
            ->with('customer:id,name')
            ->orderBy('created_at')
            ->get();

        foreach ($open as $request) {
            yield new WorkItem(
                source: $this->key(),
                key: $request->getMorphClass() . ':' . $request->id,
                title: (string) __('portal_changes.work_queue.item', ['kind' => $request->kind->label()]),
                url: route(self::ROUTE, $request),
                detail: $request->customer->name ?? null,
                movedAt: WorkItem::lastMoved($request->updated_at),
            );
        }
    }
}
