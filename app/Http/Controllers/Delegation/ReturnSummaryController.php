<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ReturnSummaryController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Delegation;

use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Models\Delegation\WorkDelegation;
use App\Services\Delegation\Handover\ReturnSummary;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * „Während Sie weg waren“ (Feature 202, MVP-2056): nur für die vertretene
 * Person selbst — auch die Leitung sieht die Rückkehr-Übersicht anderer nicht.
 * Das Öffnen oder Ausblenden erledigt den Hinweis.
 */
class ReturnSummaryController extends Controller {
    use ResolvesCurrentOrganization;

    public function __construct(private readonly ReturnSummary $summary) {}

    public function show(WorkDelegation $workDelegation): View {
        $this->assertOwnReturn($workDelegation);
        $viewer = $this->authUser();
        $workDelegation->loadMissing('deputy:id,name');
        $report = $this->summary->report($workDelegation, $viewer);
        $this->summary->markSeen($viewer);

        return view('delegations.return', [
            'delegation' => $workDelegation,
            'since' => $report['since'],
            'subjects' => $report['subjects'],
        ]);
    }

    public function dismiss(WorkDelegation $workDelegation): RedirectResponse {
        $this->assertOwnReturn($workDelegation);
        $this->summary->markSeen($this->authUser());

        return redirect()->back();
    }

    private function assertOwnReturn(WorkDelegation $delegation): void {
        $this->assertSameOrganization($delegation);
        abort_unless((int) $delegation->represented_user_id === (int) $this->authUser()->id, 403);
    }
}
