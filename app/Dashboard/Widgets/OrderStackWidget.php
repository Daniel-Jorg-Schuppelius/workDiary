<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrderStackWidget.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Dashboard\Widgets;

use App\Dashboard\Widget;
use App\Enums\Dashboard\WidgetGroup;
use App\Enums\User\Permission;
use App\Models\Platform\{Organization, User};
use App\Services\Diary\Distribution\OrderStack;
use App\Support\OrganizationContext;
use Illuminate\Contracts\View\View;

/**
 * Kachel „Zu vergeben“ (Feature 212, MVP-2053): Gesamtzahl und startklare
 * Aufträge im Stapel, je mit Link auf die gefilterte Liste. Nur mit
 * eingeschaltetem Stapel; keine Zahlen je Person.
 */
class OrderStackWidget extends Widget {
    public function __construct(private readonly OrderStack $stack) {}

    public function key(): string {
        return 'order-stack';
    }

    public function label(): string {
        return (string) __('order_stack.widget.title');
    }

    public function icon(): string {
        return 'move_to_inbox';
    }

    public function defaultOrder(): int {
        return 74;
    }

    public function defaultHidden(): bool {
        return true;
    }

    public function group(): WidgetGroup {
        return WidgetGroup::Tasks;
    }

    public function description(): ?string {
        return (string) __('order_stack.widget.description');
    }

    public function requiredAbility(): ?string {
        return Permission::OrderDistributionTake->value;
    }

    public function availableFor(User $user): bool {
        $organization = $this->organization($user);

        return parent::availableFor($user) && $organization !== null && $this->stack->enabled($organization);
    }

    public function render(User $user): View|string {
        $organization = $this->organization($user);

        return view('dashboard.widgets.order-stack', [
            'counts' => $organization !== null ? $this->stack->counts($user, $organization) : ['total' => 0, 'ready' => 0],
        ]);
    }

    private function organization(User $user): ?Organization {
        return OrganizationContext::current() ?? Organization::query()->find($user->organization_id);
    }
}
