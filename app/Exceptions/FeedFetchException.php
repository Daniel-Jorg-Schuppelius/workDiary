<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : FeedFetchException.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Ein Feed ließ sich nicht abrufen ({@see \App\Services\Platform\Feeds\FeedFetcher}).
 * `reason` unterscheidet die Fälle für Anzeige und Tests, ohne den Text zu lesen.
 */
final class FeedFetchException extends RuntimeException {
    public const string BLOCKED = 'blocked';

    public const string REDIRECTS = 'redirects';

    public const string HTTP = 'http';

    public const string TOO_LARGE = 'too_large';

    public const string ENCODED = 'encoded';

    public const string UNREACHABLE = 'unreachable';

    public function __construct(public readonly string $reason, string $message, ?Throwable $previous = null) {
        parent::__construct($message, 0, $previous);
    }

    public static function blocked(?Throwable $previous = null): self {
        return new self(self::BLOCKED, 'Die Feed-Adresse ist nicht öffentlich erreichbar.', $previous);
    }

    public static function redirects(): self {
        return new self(self::REDIRECTS, 'Der Feed leitet zu oft oder ohne Ziel weiter.');
    }

    public static function http(int $status): self {
        return new self(self::HTTP, 'Der Feed konnte nicht geladen werden (HTTP ' . $status . ').');
    }

    public static function tooLarge(): self {
        return new self(self::TOO_LARGE, 'Der Feed überschreitet die erlaubte Größe.');
    }

    public static function encoded(): self {
        return new self(self::ENCODED, 'Der Feed kam komprimiert, obwohl er unkomprimiert angefordert war.');
    }

    public static function unreachable(Throwable $previous): self {
        return new self(self::UNREACHABLE, 'Der Feed ist nicht erreichbar.', $previous);
    }
}
