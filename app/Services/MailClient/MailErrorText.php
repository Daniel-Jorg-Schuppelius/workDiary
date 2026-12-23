<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailErrorText.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient;

use App\Support\Trans;

/**
 * Text zu einem Fehlercode der Mailanbieter (`last_sync_error`, Verbindungstest,
 * Versand). Die Codes stammen aus drei Katalogen: Abgleich
 * (`mailclient.sync_error`), Verbindungstest (`mailclient_accounts.test_error`)
 * und Server-Stufen von IMAP/SMTP (`mailclient_sync.error`). Ein Zusatz nach
 * `:` (etwa der SMTP-Antwortcode in `smtp_recipient:550`) ist Diagnose und
 * wird nicht übersetzt; ein unbekannter oder unförmiger Code wird nie roh gezeigt.
 */
final class MailErrorText {
    /** Reihenfolge der Kataloge je Anlass: der Verbindungstest erklärt anders als der Abgleich. */
    private const array PREFIXES = [
        'sync' => ['mailclient.sync_error.', 'mailclient_sync.error.', 'mailclient_accounts.test_error.'],
        'test' => ['mailclient_accounts.test_error.', 'mailclient_sync.error.', 'mailclient.sync_error.'],
        'send' => ['mailclient_send.error.', 'mailclient_sync.error.', 'mailclient.sync_error.'],
    ];

    public static function forSync(?string $code): string {
        return self::resolve($code, self::PREFIXES['sync']);
    }

    public static function forTest(?string $code): string {
        return self::resolve($code, self::PREFIXES['test']);
    }

    /** Versandauftrag und Ablage der Gesendet-Kopie (MVP-2041). */
    public static function forSend(?string $code): string {
        return self::resolve($code, self::PREFIXES['send']);
    }

    /** @param list<string> $prefixes */
    private static function resolve(?string $code, array $prefixes): string {
        $base = strstr((string) $code, ':', true);
        $base = $base === false ? (string) $code : $base;
        if (preg_match('/^[a-z][a-z0-9_]*$/', $base) === 1) {
            foreach ($prefixes as $prefix) {
                $text = Trans::or($prefix . $base, '');
                if ($text !== '') {
                    return $text;
                }
            }
        }

        return (string) __($prefixes[0] . 'unknown');
    }
}
