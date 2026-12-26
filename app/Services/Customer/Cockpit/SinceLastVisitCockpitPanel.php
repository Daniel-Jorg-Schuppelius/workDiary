<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SinceLastVisitCockpitPanel.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Customer\Cockpit;

use App\Models\Customer\Customer;
use App\Models\Platform\User;
use App\Services\Cockpit\Contracts\CockpitPanel;
use App\Services\Timeline\SinceVisit\SinceLastVisit;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * „Neu seit letztem Öffnen“ am Kunden-Cockpit (Feature 213, MVP-2055). Ohne
 * Neues seit dem letzten Besuch bleibt das Panel weg; eine gewählte Tageszahl
 * (`news_since` in der Adresse) zeigt es auch leer, damit die Wahl zurück geht.
 */
final class SinceLastVisitCockpitPanel implements CockpitPanel {
    public function __construct(private readonly SinceLastVisit $sinceLastVisit) {}

    public function order(): int {
        return 5;
    }

    public function supports(Model $subject): bool {
        return $subject instanceof Customer;
    }

    public function render(Model $subject, User $viewer): ?View {
        if (! $subject instanceof Customer || (int) $subject->organization_id !== (int) $viewer->organization_id || ! Gate::forUser($viewer)->allows('view', $subject)) {
            return null;
        }
        $report = $this->sinceLastVisit->report($subject, $viewer, request()->query('news_since'));
        if ($report->isEmpty() && $report->choice === SinceLastVisit::CHOICE_VISIT) {
            return null;
        }

        return view('since-visit._panel', ['report' => $report, 'subject' => $subject]);
    }
}
