<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : LeadIntakeLinkController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Models\Sales\{Lead, LeadIntake, LeadIntakeLink};
use App\Services\Sales\Intake\LeadIntakeLinkService;
use App\Support\ErrorText;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;
use RuntimeException;

/**
 * Link zum Aufnahmebogen an der Akte anlegen und widerrufen (Feature 219,
 * MVP-2075). Die Adresse erscheint einmal nach dem Anlegen (bzw. geht per
 * Mail an den Lead); gespeichert ist nur der Abdruck des Tokens.
 */
final class LeadIntakeLinkController extends Controller {
    use ResolvesCurrentOrganization;

    public function __construct(private readonly LeadIntakeLinkService $links) {}

    public function store(Request $request, Lead $lead, LeadIntake $intake): RedirectResponse {
        $this->assertBelongs($lead, $intake);
        Gate::authorize('update', $intake);
        $data = $request->validate([
            'days' => ['required', 'integer', 'min:1', 'max:' . LeadIntakeLinkService::MAX_DAYS],
            'send_mail' => ['nullable', 'boolean'],
        ], [], ['days' => __('web_inquiry.link.days')]);
        try {
            ['link' => $link, 'url' => $url] = $this->links->create($intake, $this->authUser(), (int) $data['days']);
        } catch (RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }
        $mailed = $request->boolean('send_mail') && $this->links->mail($link, $url);

        return redirect()->route('leads.intakes.show', [$lead, $intake])
            ->with('success', __($mailed ? 'web_inquiry.link.flash.mailed' : 'web_inquiry.link.flash.created'))
            ->with('intake_link_url', $url);
    }

    public function revoke(Lead $lead, LeadIntake $intake, LeadIntakeLink $link): RedirectResponse {
        $this->assertBelongs($lead, $intake);
        abort_unless((int) $link->lead_intake_id === (int) $intake->id, 404);
        Gate::authorize('revoke', $link);
        $this->links->revoke($link, $this->authUser());

        return redirect()->route('leads.intakes.show', [$lead, $intake])->with('success', __('web_inquiry.link.flash.revoked'));
    }

    private function assertBelongs(Lead $lead, LeadIntake $intake): void {
        $this->assertSameOrganization($lead);
        abort_unless((int) $intake->lead_id === (int) $lead->id, 404);
    }
}
