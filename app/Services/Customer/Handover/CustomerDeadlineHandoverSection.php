<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CustomerDeadlineHandoverSection.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Customer\Handover;

use App\Models\Customer\CustomerDeadline;
use App\Models\Scopes\OrganizationScope;
use App\Services\Customer\Deadlines\CustomerDeadlineOverview;
use App\Services\Delegation\Contracts\HandoverSection;
use App\Services\Delegation\Dto\{HandoverRow, HandoverRows, HandoverScope};
use App\Support\Query\DateRange;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;

/**
 * Übergabezettel (Feature 202, MVP-2056): offene Kundenfristen der
 * vertretenen Person, die bis zum Ende der Vertretung fällig werden —
 * überfällige eingeschlossen.
 */
final class CustomerDeadlineHandoverSection implements HandoverSection {
    private const int LIMIT = 200;

    public function __construct(private readonly CustomerDeadlineOverview $overview) {}

    public function key(): string {
        return 'customer_deadlines';
    }

    public function label(): string {
        return (string) __('handover.section.customer_deadlines');
    }

    public function icon(): string {
        return 'event_upcoming';
    }

    public function order(): int {
        return 30;
    }

    public function rows(HandoverScope $scope): HandoverRows {
        $gate = Gate::forUser($scope->viewer);
        $deadlines = CustomerDeadline::query()->withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $scope->organization->id)
            ->where('responsible_user_id', $scope->represented->id)
            ->open()
            ->where('due_on', '<', DateRange::dayAfter($scope->until))
            ->with(['customer:id,name', 'taxNotice:id,product_group_code'])
            ->orderBy('due_on')
            ->orderBy('id')
            ->limit(self::LIMIT)
            ->get();

        $rows = [];
        $hidden = 0;
        foreach ($deadlines as $deadline) {
            if (! $gate->allows('view', $deadline)) {
                $hidden++;

                continue;
            }
            $rows[] = new HandoverRow(
                title: $this->overview->title($scope->organization, $deadline),
                url: route('customer-deadlines.index', ['customer' => $deadline->customer?->sqid, 'status' => 'open', ...CustomerDeadlineOverview::monthOf($deadline)]),
                subject: $deadline,
                context: $deadline->customer?->name,
                due: CarbonImmutable::instance($deadline->due_on)->startOfDay(),
            );
        }

        return new HandoverRows($rows, $hidden);
    }
}
