<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PortalChangeSubmission.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Customer\PortalChanges;

use App\Enums\Customer\{PortalChangeKind, PortalChangeRequestStatus};
use App\Enums\Notification\NotificationEvent;
use App\Enums\User\Permission;
use App\Models\Customer\{Customer, PortalChangeRequest};
use App\Models\Platform\User;
use App\Services\Approval\ApprovalService;
use App\Services\Notification\NotificationDispatcher;
use App\Support\Database\DeadlockRetry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Portalseite der Änderungsmeldungen (Feature 218, MVP-2071): eine Meldung
 * wird ein Prüffall mit Freigabekette, nie eine Änderung am Stamm. Je Kunde
 * und Art ist höchstens eine Meldung offen.
 */
final class PortalChangeSubmission {
    public function __construct(
        private readonly PortalChangeFields $fields,
        private readonly ApprovalService $approvals,
        private readonly NotificationDispatcher $notifications,
    ) {}

    /**
     * @param  array<string, mixed>  $input  validierte Eingabe ({@see PortalChangeFields::rules()})
     *
     * @throws ValidationException offene Meldung derselben Art oder keine Änderung
     */
    public function submit(User $portalUser, Customer $customer, PortalChangeKind $kind, array $input): PortalChangeRequest {
        $this->assertOwnCustomer($portalUser, $customer);

        $request = DB::transaction(function () use ($portalUser, $customer, $kind, $input): PortalChangeRequest {
            // Sperre am Kunden: zwei gleichzeitige Meldungen derselben Art legen nicht zwei offene Fälle an.
            $locked = Customer::query()->withoutGlobalScopes()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
            $open = PortalChangeRequest::query()->withoutGlobalScopes()
                ->where('organization_id', $locked->organization_id)
                ->where('customer_id', $locked->id)
                ->where('kind', $kind->value)
                ->whereIn('status', PortalChangeRequestStatus::openValues())
                ->exists();
            if ($open) {
                throw ValidationException::withMessages(['kind' => (string) __('portal_changes.portal.already_open')]);
            }

            $previous = $this->fields->current($locked, $kind);
            $proposed = $this->fields->normalize($kind, $input);
            if (! $this->fields->differs($kind, $previous, $proposed)) {
                throw ValidationException::withMessages(['kind' => (string) __('portal_changes.portal.unchanged')]);
            }

            $request = new PortalChangeRequest([
                'organization_id' => $locked->organization_id,
                'customer_id' => $locked->id,
                'portal_user_id' => $portalUser->id,
                'kind' => $kind,
                'status' => PortalChangeRequestStatus::Submitted,
                'previous_values' => $previous,
                'proposed_values' => $proposed,
                'iban_last4' => $kind === PortalChangeKind::BankAccount ? PortalChangeFields::last4((string) $proposed['bank_iban']) : null,
                'note' => is_string($input['note'] ?? null) && trim($input['note']) !== '' ? trim($input['note']) : null,
            ]);
            $request->save();

            $step = ['type' => 'permission', 'value' => Permission::PortalChangesDecide->value];
            $this->approvals->createChain($request, $kind->requiresSecondConfirmation() ? [$step, $step] : [$step]);

            return $request;
        }, DeadlockRetry::ATTEMPTS);

        $this->notify($request, $customer);

        return $request;
    }

    /** Zieht eine offene Meldung des eigenen Kunden zurück; false, wenn sie nicht mehr offen ist. */
    public function withdraw(PortalChangeRequest $request, User $portalUser): bool {
        return DB::transaction(function () use ($request, $portalUser): bool {
            $locked = PortalChangeRequest::query()->withoutGlobalScopes()->whereKey($request->id)
                ->where('organization_id', $portalUser->organization_id)
                ->where('customer_id', $portalUser->customer_id)
                ->lockForUpdate()->first();
            if (! $locked instanceof PortalChangeRequest || ! $locked->status->canTransitionTo(PortalChangeRequestStatus::Withdrawn)) {
                return false;
            }
            $locked->forceFill(['status' => PortalChangeRequestStatus::Withdrawn, 'closed_at' => Carbon::now()])->save();

            return true;
        }, DeadlockRetry::ATTEMPTS);
    }

    private function assertOwnCustomer(User $portalUser, Customer $customer): void {
        if ($portalUser->customer_id === null
            || (int) $portalUser->customer_id !== (int) $customer->id
            || (int) $portalUser->organization_id !== (int) $customer->organization_id) {
            abort(403);
        }
    }

    /** Nur Art und Kunde, nie gemeldete Werte: Mail- und Push-Kanäle verlassen das Haus. */
    private function notify(PortalChangeRequest $request, Customer $customer): void {
        $titleKey = 'portal_changes.notification.title';
        $titleParams = ['kind' => $request->kind->label()];
        $messageKey = $request->kind->requiresSecondConfirmation() ? 'portal_changes.notification.message_bank' : 'portal_changes.notification.message';
        $messageParams = ['customer' => (string) $customer->name, 'kind' => $request->kind->label()];

        $this->notifications->notify(NotificationEvent::CustomerPortalChangeSubmitted, $request, null, [
            'title' => (string) __($titleKey, $titleParams),
            'title_key' => $titleKey,
            'title_params' => $titleParams,
            'message' => (string) __($messageKey, $messageParams),
            'message_key' => $messageKey,
            'message_params' => $messageParams,
            'url' => route('customer-change-requests.show', $request),
            'required_ability' => Permission::PortalChangesDecide->value,
        ]);
    }
}
