<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAccountStatus.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\MailClient;

use App\Enums\Concerns\{HasOptions, HasTransitions};
use App\Enums\Contracts\{HasLabel, HasStatusTransitions};

/** Zustand eines Mailclient-Kontos (Feature 209). Abgeglichen und versendet wird nur im Zustand `active`. */
enum MailAccountStatus: string implements HasLabel, HasStatusTransitions {
    use HasOptions;
    use HasTransitions;

    /** Angelegt, Verbindung noch nicht bestätigt. */
    case Pending = 'pending';
    case Active = 'active';
    case Paused = 'paused';
    /** Anmeldung abgelehnt oder Token widerrufen: erst eine neue Anmeldung macht das Konto wieder aktiv. */
    case AuthFailed = 'auth_failed';
    case Disconnected = 'disconnected';

    public function label(): string {
        return (string) __('mailclient.enum.account_status.' . $this->value);
    }

    public function tone(): string {
        return match ($this) {
            self::Pending => 'info',
            self::Active => 'success',
            self::Paused => 'warning',
            self::AuthFailed => 'error',
            self::Disconnected => 'ghost',
        };
    }

    public function allowsSync(): bool {
        return $this === self::Active;
    }

    public function allowedTransitions(): array {
        return match ($this) {
            self::Pending => [self::Active, self::AuthFailed, self::Disconnected],
            self::Active => [self::Paused, self::AuthFailed, self::Disconnected],
            self::Paused => [self::Active, self::Disconnected],
            self::AuthFailed => [self::Active, self::Paused, self::Disconnected],
            // Neu verbinden: mit neuen Zugangsdaten erst prüfen (pending) oder direkt nach erfolgreicher Anmeldung.
            self::Disconnected => [self::Pending, self::Active],
        };
    }
}
