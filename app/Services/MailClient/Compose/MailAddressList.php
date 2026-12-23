<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAddressList.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Compose;

use App\Services\MailClient\Compose\Exceptions\InvalidMailAddressException;
use App\Services\MailClient\Dto\MailAddress;
use CommonToolkit\Helper\Data\EmailHelper;
use InvalidArgumentException;
use Symfony\Component\Mime\Address;

/**
 * Empfängerfeld des Verfassen-Dialogs (Feature 209, MVP-2040): eine durch
 * Komma oder Semikolon getrennte Liste aus `adresse` oder
 * `Name <adresse>`, Namen mit Komma in Anführungszeichen. Geprüft wird an
 * der Systemgrenze: kein Steuerzeichen (Header-Injection), jede Adresse
 * nach dem Toolkit gültig und für symfony/mime baubar, sonst scheiterte
 * erst der Versand.
 */
final class MailAddressList {
    /**
     * @return list<MailAddress> ohne doppelte Adressen, kleingeschrieben
     *
     * @throws InvalidMailAddressException
     */
    public static function parse(?string $raw): array {
        $raw = (string) $raw;
        if (preg_match('/[\x00-\x1F\x7F]/', $raw) === 1) {
            throw InvalidMailAddressException::controlCharacters();
        }

        $addresses = [];
        foreach (self::split($raw) as $token) {
            $address = self::address($token);
            $addresses[$address->address] ??= $address;
        }

        return array_values($addresses);
    }

    /** Adressen aus empfangenen Mails: nur übernehmen, was der Entwurf später auch speichern kann. */
    public static function isAcceptable(string $address): bool {
        try {
            self::address($address);

            return preg_match('/[\x00-\x1F\x7F<>,;"]/', $address) !== 1;
        } catch (InvalidMailAddressException) {
            return false;
        }
    }

    /**
     * Gespeicherte Liste als Feldwert.
     *
     * @param  list<array{address: string, name: string|null}>|null  $stored
     */
    public static function format(?array $stored): string {
        return implode(', ', array_map(
            static fn (array $entry): string => self::display(new MailAddress((string) $entry['address'], $entry['name'] ?? null)),
            $stored ?? [],
        ));
    }

    /**
     * @param  list<MailAddress>  $addresses
     * @return list<array{address: string, name: string|null}>
     */
    public static function toStored(array $addresses): array {
        return array_map(static fn (MailAddress $address): array => $address->toArray(), $addresses);
    }

    private static function display(MailAddress $address): string {
        $name = trim((string) $address->name);
        if ($name === '') {
            return $address->address;
        }

        return '"' . addcslashes($name, '"\\') . '" <' . $address->address . '>';
    }

    /** @throws InvalidMailAddressException */
    private static function address(string $token): MailAddress {
        try {
            $parsed = Address::create($token);
        } catch (InvalidArgumentException) {
            throw InvalidMailAddressException::invalid($token);
        }

        $address = EmailHelper::normalize($parsed->getAddress());
        if (! EmailHelper::validateEmail($address)) {
            throw InvalidMailAddressException::invalid($token);
        }
        $name = trim($parsed->getName());

        return new MailAddress($address, $name !== '' ? $name : null);
    }

    /**
     * Trennt an Komma und Semikolon außerhalb von Anführungszeichen und spitzen Klammern.
     *
     * @return list<string>
     */
    private static function split(string $raw): array {
        $tokens = [];
        $current = '';
        $quoted = false;
        $angle = false;
        $length = strlen($raw);
        for ($i = 0; $i < $length; $i++) {
            $char = $raw[$i];
            if ($quoted && $char === '\\' && $i + 1 < $length) {
                $current .= $char . $raw[++$i];
                continue;
            }
            if ($char === '"') {
                $quoted = ! $quoted;
            } elseif (! $quoted && $char === '<') {
                $angle = true;
            } elseif (! $quoted && $char === '>') {
                $angle = false;
            } elseif (! $quoted && ! $angle && ($char === ',' || $char === ';')) {
                $tokens[] = $current;
                $current = '';
                continue;
            }
            $current .= $char;
        }
        $tokens[] = $current;

        return array_values(array_filter(array_map('trim', $tokens), static fn (string $token): bool => $token !== ''));
    }
}
