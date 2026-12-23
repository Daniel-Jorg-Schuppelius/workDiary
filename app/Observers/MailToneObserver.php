<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailToneObserver.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Observers;

use App\Enums\Mail\MailToneLevel;
use App\Enums\Notification\NotificationEvent;
use App\Models\Integration\IntegrationInboxItem;
use App\Services\Mail\Dto\MailToneVerdict;
use App\Services\Mail\MailIntakeService;
use App\Services\Notification\NotificationDispatcher;

/**
 * Rote Ton-Ampel (Feature 216, MVP-2065) sofort an die Rollen der
 * Benachrichtigungsregel. Erst nach dem Speichern, damit die Meldung auf den
 * Fall zeigt; der Text nennt nur das Postfach, nie Absender, Betreff oder Grund.
 */
class MailToneObserver {
    public function __construct(private readonly NotificationDispatcher $notifications) {}

    public function created(IntegrationInboxItem $item): void {
        if ($item->plugin_id !== MailIntakeService::PLUGIN_ID || MailToneVerdict::fromSnapshot($item->remote_snapshot)?->level !== MailToneLevel::Red) {
            return;
        }
        $params = ['mailbox' => (string) (($item->remote_snapshot ?? [])['mailbox'] ?? '')];

        $this->notifications->notify(NotificationEvent::CommunicationMailToneRed, $item, null, [
            'title' => (string) __('mail_tone.notification.red_title'),
            'title_key' => 'mail_tone.notification.red_title',
            'message' => (string) __('mail_tone.notification.red', $params),
            'message_key' => 'mail_tone.notification.red',
            'message_params' => $params,
            'url' => route('admin.integration.inbox', ['plugin' => MailIntakeService::PLUGIN_ID]),
            'icon' => NotificationEvent::CommunicationMailToneRed->icon(),
        ]);
    }
}
