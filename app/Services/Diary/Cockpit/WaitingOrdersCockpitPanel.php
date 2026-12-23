<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WaitingOrdersCockpitPanel.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Diary\Cockpit;

use App\Enums\User\Permission;
use App\Models\Customer\Customer;
use App\Models\Diary\CustomerDocumentExpectation;
use App\Models\Platform\{Organization, User};
use App\Services\Cockpit\Contracts\CockpitPanel;
use App\Services\Diary\Documents\WaitingForCustomer;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * Unterlagen am Kunden-Cockpit (Feature 211): Aufträge, die auf den Kunden
 * warten, und der Weg zum Datenblatt. Ohne beides kein Panel.
 */
final class WaitingOrdersCockpitPanel implements CockpitPanel {
    private const int LIMIT = 8;

    public function __construct(private readonly WaitingForCustomer $waiting) {}

    public function order(): int {
        return 27;
    }

    public function supports(Model $subject): bool {
        return $subject instanceof Customer;
    }

    public function render(Model $subject, User $viewer): ?View {
        $gate = Gate::forUser($viewer);
        if (! $subject instanceof Customer || ! $gate->allows(Permission::DiaryViewOwn->value) || (int) $viewer->organization_id !== (int) $subject->organization_id) {
            return null;
        }
        $organization = Organization::query()->find($subject->organization_id);
        $orders = $this->waiting->query((int) $subject->organization_id, $gate->allows(Permission::DiaryViewAny->value) ? null : (int) $viewer->id)
            ->where('diary_entries.customer_id', $subject->id)
            ->get()
            ->filter(static fn ($entry): bool => $gate->allows('view', $entry))
            ->values();
        $sheet = CustomerDocumentExpectation::query()->where('customer_id', $subject->id)->count();
        if ($orders->isEmpty() && $sheet === 0 && ! $gate->allows(Permission::DiaryDocumentChecklistManage->value)) {
            return null;
        }

        return view('diary.flow._cockpit_panel', [
            'customer' => $subject,
            'rows' => $this->waiting->rows($orders->take(self::LIMIT), $organization instanceof Organization ? $organization : null),
            'count' => $orders->count(),
            'sheet' => $sheet,
        ]);
    }
}
