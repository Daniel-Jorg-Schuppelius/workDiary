<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailHandlingSnapshot.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Team\Dto;

use App\Enums\MailClient\MailHandlingStatus;
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\CryptoHelper;

/**
 * Stand einer Nachricht beim Öffnen zum Antworten oder Weiterleiten
 * (MVP-2043): Bearbeitung und Verlauf, gegen den die Prüfung vor dem Senden
 * vergleicht. `$threadWatermark` ist die höchste Nachrichtenzeile des
 * Verlaufs im Cache; was danach mit neuem stabilem Schlüssel erscheint, war
 * beim Öffnen nicht zu sehen.
 *
 * Als Token reist der Stand signiert durch Formular oder Entwurf. Er enthält
 * nur Kennungen und Zeiten, keinen Inhalt, und ist deshalb nicht
 * verschlüsselt; nach einem Schlüsseltausch gilt ein alter Token als fehlend.
 */
final readonly class MailHandlingSnapshot {
    /** Formularfeld, in dem das Verfassen-Formular den Stand beim Öffnen mitführt. */
    public const string FIELD = 'handling_snapshot';

    private const string VERSION = '1';

    private const string NONE = '-';

    /** Trennt die Signatur von anderen HMACs mit dem App-Schlüssel. */
    private const string CONTEXT = 'mail-handling-snapshot|';

    public function __construct(
        public int $messageId,
        public int $threadWatermark,
        public ?int $assigneeId,
        public ?MailHandlingStatus $status,
        public ?CarbonImmutable $lastReplyAt,
        public CarbonImmutable $openedAt,
    ) {}

    public function toToken(): string {
        $payload = implode('|', [
            self::VERSION,
            (string) $this->messageId,
            (string) $this->threadWatermark,
            $this->assigneeId !== null ? (string) $this->assigneeId : self::NONE,
            $this->status->value ?? self::NONE,
            $this->lastReplyAt !== null ? (string) $this->lastReplyAt->getTimestamp() : self::NONE,
            (string) $this->openedAt->getTimestamp(),
        ]);

        return CryptoHelper::base64UrlEncode($payload) . '.' . CryptoHelper::hmac(self::CONTEXT . $payload, (string) config('app.key'));
    }

    /** Null bei fehlendem, fremdem oder verändertem Token. */
    public static function fromToken(?string $token): ?self {
        [$encoded, $signature] = array_pad(explode('.', (string) $token, 2), 2, '');
        $payload = CryptoHelper::base64UrlDecode($encoded);
        if ($payload === false || $payload === '' || $signature === ''
            || ! hash_equals(CryptoHelper::hmac(self::CONTEXT . $payload, (string) config('app.key')), $signature)) {
            return null;
        }
        $parts = explode('|', $payload);
        if (count($parts) !== 7 || $parts[0] !== self::VERSION || ! ctype_digit($parts[1]) || ! ctype_digit($parts[2]) || ! ctype_digit($parts[6])) {
            return null;
        }

        return new self(
            messageId: (int) $parts[1],
            threadWatermark: (int) $parts[2],
            assigneeId: ctype_digit($parts[3]) ? (int) $parts[3] : null,
            status: MailHandlingStatus::tryFrom($parts[4]),
            lastReplyAt: ctype_digit($parts[5]) ? CarbonImmutable::createFromTimestampUTC((int) $parts[5]) : null,
            openedAt: CarbonImmutable::createFromTimestampUTC((int) $parts[6]),
        );
    }
}
