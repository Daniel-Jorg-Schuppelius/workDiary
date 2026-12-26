<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAccountEventKind.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\MailClient;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

/** Ereignisse im Journal `mail_account_events` — immer ohne Mailinhalt. */
enum MailAccountEventKind: string implements HasLabel {
    use HasOptions;

    case Connected = 'connected';
    case Disconnected = 'disconnected';
    case Paused = 'paused';
    case Resumed = 'resumed';
    case AuthFailed = 'auth_failed';
    /** Verbindungstest fehlgeschlagen, außer abgelehnter Anmeldung mit Statuswechsel (dann `auth_failed`); Nutzlast nur der Code. */
    case TestFailed = 'test_failed';
    case MemberAdded = 'member_added';
    case MemberChanged = 'member_changed';
    case MemberRemoved = 'member_removed';
    case SyncFailed = 'sync_failed';
    case SyncRecovered = 'sync_recovered';
    case ResyncStarted = 'resync_started';
    case ProviderUnavailable = 'provider_unavailable';

    public function label(): string {
        return (string) __('mailclient.enum.account_event.' . $this->value);
    }
}
