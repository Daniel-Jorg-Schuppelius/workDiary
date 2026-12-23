<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailHeaders.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Mail;

/**
 * Kopfzeilen einer Eingangsnachricht für die Echtheitsprüfung (Feature 214,
 * MVP-2059), in der Reihenfolge des Kopfs: oben zuerst. Die Reihenfolge trägt
 * die Sicherheit — `Authentication-Results` des eigenen Servers steht über
 * allem, was der Absender selbst geschrieben hat (RFC 8601 Abschnitt 4.1).
 * Behalten werden nur die Felder aus {@see self::TRUST_FIELDS}, gekappt auf
 * {@see self::MAX_LINES} Zeilen und {@see self::MAX_VALUE_BYTES} je Wert.
 */
final readonly class MailHeaders {
    /** @var list<string> */
    public const array TRUST_FIELDS = [
        'authentication-results',
        'from',
        'reply-to',
        'x-spam-flag',
        'x-spam-status',
        'x-spam',
        'x-forefront-antispam-report',
        'x-ms-exchange-organization-scl',
    ];

    public const int MAX_LINES = 200;

    public const int MAX_VALUE_BYTES = 32768;

    /** @param list<array{0: string, 1: string}> $fields Name (klein) und Wert */
    public function __construct(public array $fields = []) {}

    /** Aus einem rohen Kopfblock (RFC 5322): Faltung auflösen, gewünschte Felder behalten. */
    public static function fromRaw(string $raw): self {
        $unfolded = (string) preg_replace('/\r?\n[ \t]+/', ' ', $raw);
        $pairs = [];
        foreach (preg_split('/\r?\n/', $unfolded) ?: [] as $line) {
            $colon = strpos($line, ':');
            if ($colon === false || $colon === 0) {
                continue;
            }
            $pairs[] = [substr($line, 0, $colon), substr($line, $colon + 1)];
        }

        return self::fromPairs($pairs);
    }

    /** @param iterable<array{0: string, 1: string}> $pairs Name und Wert in Kopfreihenfolge */
    public static function fromPairs(iterable $pairs): self {
        $fields = [];
        foreach ($pairs as [$name, $value]) {
            $name = strtolower(trim($name));
            if (! in_array($name, self::TRUST_FIELDS, true)) {
                continue;
            }
            $fields[] = [$name, substr(trim($value), 0, self::MAX_VALUE_BYTES)];
            if (count($fields) >= self::MAX_LINES) {
                break;
            }
        }

        return new self($fields);
    }

    /** @return list<string> Werte eines Felds, oben zuerst */
    public function values(string $name): array {
        $name = strtolower($name);
        $values = [];
        foreach ($this->fields as [$field, $value]) {
            if ($field === $name) {
                $values[] = $value;
            }
        }

        return $values;
    }

    public function isEmpty(): bool {
        return $this->fields === [];
    }
}
