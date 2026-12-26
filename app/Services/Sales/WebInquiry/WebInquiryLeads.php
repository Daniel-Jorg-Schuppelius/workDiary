<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WebInquiryLeads.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Sales\WebInquiry;

use App\Enums\Communication\{CommunicationDirection, CommunicationNoteType};
use App\Enums\Sales\LeadStatus;
use App\Models\Platform\User;
use App\Models\Sales\{Lead, LeadIntake};
use App\Services\Communication\CommunicationNoteService;
use App\Services\Sales\Intake\LeadIntakeService;
use App\Services\Sales\LeadService;
use CommonToolkit\Helper\Data\EmailHelper;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * „Annehmen“ und „Absagen“ einer Website-Anfrage (Feature 219, MVP-2074).
 * Annehmen öffnet die Aufnahmeakte (bzw. die vorhandene) und qualifiziert den
 * Lead; Absagen schickt die geprüfte Mail, hält sie als ausgehende Notiz fest
 * und verwirft den Lead — ab da läuft die Löschfrist (Anonymisierung nach
 * `sales.lead_retention_months`, Feature 091).
 */
final class WebInquiryLeads {
    public const int SUBJECT_MAX = 200;

    public const int BODY_MAX = 10000;

    public function __construct(
        private readonly LeadService $leads,
        private readonly LeadIntakeService $intakes,
        private readonly WebInquiryMailer $mailer,
        private readonly CommunicationNoteService $notes,
    ) {}

    public function accept(Lead $lead, User $actor): LeadIntake {
        $intake = DB::transaction(function () use ($lead, $actor): LeadIntake {
            $locked = $this->lockOpen($lead);
            $intake = $this->intakes->open($locked, $actor);
            if ($locked->status === LeadStatus::New) {
                $this->leads->transition($locked, LeadStatus::Qualified);
            }
            $locked->audit('lead.web_inquiry_accepted', ['intake' => $intake->id]);

            return $intake;
        });
        $lead->refresh();

        return $intake;
    }

    /** Die Mail geht unter der Sperre hinaus: Ein doppelter Klick sendet keine zweite Absage. */
    public function decline(Lead $lead, User $actor, string $subject, string $body): void {
        DB::transaction(function () use ($lead, $actor, $subject, $body): void {
            $locked = $this->lockOpen($lead);
            $to = trim((string) $locked->email);
            if (! EmailHelper::isEmail($to)) {
                throw ValidationException::withMessages(['body' => (string) __('web_inquiry.error.no_email')]);
            }
            $this->mailer->sendDecline($to, $subject, $body);
            $this->notes->create($locked, $actor, [
                'type' => CommunicationNoteType::Email->value,
                'direction' => CommunicationDirection::Outbound->value,
                'subject' => $subject,
                'body' => $body,
                'occurred_at' => 'now',
            ]);
            $this->leads->transition($locked->refresh(), LeadStatus::Discarded, (string) __('web_inquiry.decline.reason'));
            $locked->audit('lead.web_inquiry_declined', ['by' => $actor->id]);
        });
        $lead->refresh();
    }

    /**
     * Weitere Leads derselben Organisation mit gleicher E-Mail — der Hinweis
     * auf Bestandskunden kommt aus {@see LeadService::duplicateCandidates()}.
     *
     * @return Collection<int, Lead>
     */
    public function duplicateLeads(Lead $lead): Collection {
        $email = trim((string) $lead->email);
        if ($email === '') {
            return new Collection;
        }

        return Lead::query()->where('organization_id', $lead->organization_id)
            ->whereKeyNot($lead->id)
            ->whereNull('anonymized_at')
            ->where('email', $email)
            ->orderByDesc('id')
            ->limit(5)
            ->get(['id', 'organization_id', 'company', 'contact_name', 'status', 'created_at']);
    }

    private function lockOpen(Lead $lead): Lead {
        $locked = Lead::query()->where('organization_id', $lead->organization_id)->whereKey($lead->id)->lockForUpdate()->first();
        if (! $locked instanceof Lead || ! $locked->isWebInquiry() || $locked->anonymized_at !== null
            || in_array($locked->status, [LeadStatus::Discarded, LeadStatus::Converted], true)) {
            throw new RuntimeException((string) __('web_inquiry.error.not_open'));
        }

        return $locked;
    }
}
