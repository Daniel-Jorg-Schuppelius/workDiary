<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PortalChangeCockpitPanel.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Customer\Cockpit;

use App\Enums\Customer\PortalChangeRequestStatus;
use App\Enums\User\Permission;
use App\Models\Customer\{Customer, PortalChangeRequest};
use App\Models\Platform\User;
use App\Services\Cockpit\Contracts\CockpitPanel;
use App\Support\CarbonFmt;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/** Offene Änderungsmeldungen aus dem Portal am Kunden-Cockpit (Feature 218, MVP-2071). */
final class PortalChangeCockpitPanel implements CockpitPanel {
    private const int LIMIT = 5;

    public function order(): int {
        return 22;
    }

    public function supports(Model $subject): bool {
        return $subject instanceof Customer;
    }

    public function render(Model $subject, User $viewer): ?View {
        if (! $subject instanceof Customer
            || (int) $viewer->organization_id !== (int) $subject->organization_id
            || Gate::forUser($viewer)->denies(Permission::PortalChangesDecide->value)) {
            return null;
        }
        $query = PortalChangeRequest::query()->withoutGlobalScopes()
            ->where('organization_id', $subject->organization_id)
            ->where('customer_id', $subject->id)
            ->whereIn('status', PortalChangeRequestStatus::openValues());
        $count = (clone $query)->count();
        if ($count === 0) {
            return null;
        }

        $rows = [];
        foreach ($query->orderBy('created_at')->limit(self::LIMIT)->get() as $request) {
            $rows[] = [
                'title' => $request->kind->label(),
                'url' => route('customer-change-requests.show', $request),
                'subtitle' => $request->iban_last4 !== null ? (string) __('portal_changes.iban_masked', ['last4' => $request->iban_last4]) : null,
                'badge' => $request->status->label(),
                'tone' => $request->status->tone(),
                'date' => $request->created_at !== null ? CarbonFmt::fdate(CarbonFmt::orgTz($request->created_at)) : null,
            ];
        }

        return view('cockpit._list', [
            'id' => 'cockpit-portal-changes',
            'title' => (string) __('portal_changes.cockpit.title'),
            'icon' => 'manage_accounts',
            'count' => $count,
            'rows' => $rows,
        ]);
    }
}
