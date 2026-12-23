<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrderMailTag.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Mail;

use App\Models\Diary\DiaryEntry;
use App\Support\SqidEncoder;
use CommonToolkit\Helper\Data\{CryptoHelper, StringHelper};

/**
 * Kennung eines Auftrags im Betreff (Feature 215, MVP-2062):
 * `[#<Sqid>-<Prüfwert>]` am Ende des Betreffs. Eckige Klammern und `#`
 * lassen Mailprogramme beim Antworten stehen, sie setzen nur „AW:“/„Re:“
 * davor. Der Prüfwert ist ein HMAC über Organisation und Auftrag mit dem
 * App-Schlüssel: Eine Kennung lässt sich weder aus einem Sqid noch für eine
 * fremde Organisation bilden. Auflösen und prüfen nur über
 * {@see MailReferenceMatcher::order()}.
 */
final class OrderMailTag {
    private const string PATTERN = '/\[#([A-Za-z0-9]{4,64})-([0-9a-f]{8})\]/';

    private const int MAC_LENGTH = 8;

    /** Breite von `communication_notes.subject`, in die der Betreff als Nachweis geht. */
    public const int MAX_SUBJECT = 180;

    public static function for(DiaryEntry $entry): string {
        return '[#' . app(SqidEncoder::class)->encode(DiaryEntry::class, (int) $entry->id) . '-' . self::mac((int) $entry->organization_id, (int) $entry->id, self::key()) . ']';
    }

    /**
     * Betreff mit der Kennung des Auftrags; eine schon vorhandene bleibt allein.
     * Ein langer Betreff wird vor der Kennung gekürzt, damit sie auch in der
     * Notiz (Spalte mit {@see self::MAX_SUBJECT} Zeichen) erhalten bleibt.
     */
    public static function append(string $subject, DiaryEntry $entry): string {
        $tag = self::for($entry);
        $subject = trim($subject);
        if (str_contains($subject, $tag)) {
            return $subject;
        }
        if ($subject === '') {
            return $tag;
        }

        return StringHelper::truncate($subject, self::MAX_SUBJECT - mb_strlen($tag) - 1, '…') . ' ' . $tag;
    }

    /**
     * Gefundene Kennungen als Paare aus Sqid und Prüfwert, je Sqid einmal.
     *
     * @return list<array{0: string, 1: string}>
     */
    public static function parse(string $text): array {
        if (preg_match_all(self::PATTERN, $text, $matches, PREG_SET_ORDER) === 0) {
            return [];
        }
        $pairs = [];
        foreach ($matches as $match) {
            $pairs[$match[1] . '-' . $match[2]] = [$match[1], $match[2]];
        }

        return array_values($pairs);
    }

    /** Passt der Prüfwert zu Auftrag und Organisation (auch mit einem früheren App-Schlüssel)? */
    public static function verify(int $organizationId, int $orderId, string $mac): bool {
        foreach ([self::key(), ...self::previousKeys()] as $key) {
            if ($key !== '' && hash_equals(self::mac($organizationId, $orderId, $key), $mac)) {
                return true;
            }
        }

        return false;
    }

    private static function mac(int $organizationId, int $orderId, string $key): string {
        return substr(CryptoHelper::hmac('order-mail-tag|' . $organizationId . '|' . $orderId, $key), 0, self::MAC_LENGTH);
    }

    private static function key(): string {
        return (string) config('app.key');
    }

    /** @return list<string> */
    private static function previousKeys(): array {
        return array_values(array_filter(array_map('strval', (array) config('app.previous_keys', []))));
    }
}
