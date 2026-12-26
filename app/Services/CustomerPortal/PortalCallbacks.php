<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PortalCallbacks.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\CustomerPortal;

use App\Enums\Communication\{CommunicationDirection, CommunicationNoteType};
use App\Models\Communication\CommunicationNote;
use App\Models\Customer\Customer;
use App\Models\Platform\User;
use App\Services\Communication\CommunicationNoteService;
use App\Support\{CarbonFmt, Tz};
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Validation\ValidationException;

/**
 * Rückrufbitte aus dem Kundenportal (Feature 218, MVP-2072): eine eingehende
 * Telefonnotiz am Kunden mit nächstem Schritt an die zuständige Person — sie
 * erscheint dort im Arbeitsvorrat unter den Wiedervorlagen.
 */
final class PortalCallbacks {
    public function __construct(
        private readonly CommunicationNoteService $notes,
        private readonly PortalResponsibility $responsibility,
    ) {}

    public function request(User $portalUser, Customer $customer, string $topic, string $phone, ?CarbonImmutable $wishAt, ?string $message): CommunicationNote {
        $recipient = $this->responsibility->callbackRecipient($customer);
        if ($recipient === null) {
            throw ValidationException::withMessages(['topic' => (string) __('portal_flow.callback.no_recipient')]);
        }
        $now = CarbonImmutable::now();
        $due = $wishAt !== null && $wishAt->greaterThan($now) ? $wishAt : null;
        $topic = StringHelper::truncate(trim($topic), 120, '…');
        $wish = $wishAt !== null ? CarbonFmt::fdatetime($wishAt, Tz::ofUser($recipient)) : (string) __('portal_flow.callback.wish_any');

        return $this->notes->create($customer, $portalUser, [
            'type' => CommunicationNoteType::Call->value,
            'direction' => CommunicationDirection::Inbound->value,
            'occurred_at' => $now->toIso8601String(),
            'subject' => (string) __('portal_flow.callback.subject', ['topic' => $topic]),
            'body' => implode("\n", array_filter([
                (string) __('portal_flow.callback.body_topic', ['topic' => $topic]),
                (string) __('portal_flow.callback.body_wish', ['wish' => $wish]),
                (string) __('portal_flow.callback.body_phone', ['phone' => $phone]),
                StringHelper::trimToNull($message) !== null ? "\n" . trim((string) $message) : null,
                "\n" . (string) __('portal_flow.callback.body_source', ['name' => $portalUser->name]),
            ])),
            'next_action' => StringHelper::truncate((string) __('portal_flow.callback.next_action', ['topic' => $topic, 'phone' => $phone]), 175, '…'),
            'next_action_due_at' => $due?->toIso8601String(),
            'next_action_user_id' => $recipient->id,
        ]);
    }
}
