<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : LeadWebInquiryController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Sales;

use App\Enums\User\Permission;
use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Models\Sales\Lead;
use App\Services\Sales\WebInquiry\{WebInquiryLeads, WebInquiryMailer};
use App\Support\ErrorText;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use RuntimeException;

/**
 * Website-Anfrage am Lead annehmen oder absagen (Feature 219, MVP-2074) —
 * mit dem Recht, Leads zu bearbeiten.
 */
final class LeadWebInquiryController extends Controller {
    use ResolvesCurrentOrganization;

    public function __construct(
        private readonly WebInquiryLeads $inquiries,
        private readonly WebInquiryMailer $mailer,
    ) {}

    public function accept(Lead $lead): RedirectResponse {
        $this->authorizeLead($lead);
        try {
            $intake = $this->inquiries->accept($lead, $this->authUser());
        } catch (RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }

        return redirect()->route('leads.intakes.show', [$lead, $intake])->with('success', __('web_inquiry.lead.flash.accepted'));
    }

    public function declineForm(Lead $lead): View {
        $this->authorizeLead($lead);
        abort_unless($lead->isWebInquiry() && $lead->anonymized_at === null && ! $lead->status->isFinal(), 404);

        return view('leads.web-inquiry._decline_dialog', ['lead' => $lead, 'draft' => $this->mailer->declineDraft($lead)]);
    }

    public function decline(Request $request, Lead $lead): RedirectResponse {
        $this->authorizeLead($lead);
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:' . WebInquiryLeads::SUBJECT_MAX],
            'body' => ['required', 'string', 'max:' . WebInquiryLeads::BODY_MAX],
        ], [], ['subject' => __('web_inquiry.decline.subject'), 'body' => __('web_inquiry.decline.body')]);
        try {
            $this->inquiries->decline($lead, $this->authUser(), trim((string) $data['subject']), (string) $data['body']);
        } catch (RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }

        return redirect()->route('leads.show', $lead)->with('success', __('web_inquiry.lead.flash.declined'));
    }

    private function authorizeLead(Lead $lead): void {
        Gate::authorize(Permission::CustomerUpdate->value);
        $this->assertSameOrganization($lead);
    }
}
