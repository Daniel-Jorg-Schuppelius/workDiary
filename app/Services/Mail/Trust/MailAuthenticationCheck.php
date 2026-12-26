<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAuthenticationCheck.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Mail\Trust;

use App\Enums\Mail\MailTrustReason;
use App\Models\Mail\EmailConnection;
use App\Services\Mail\ParsedMessage;
use CommonToolkit\Entities\Mail\{AuthenticationResult, AuthenticationResults};
use CommonToolkit\Helper\Data\DomainHelper;
use CommonToolkit\Parsers\AuthenticationResultsParser;

/**
 * Herkunft einer Mail (Feature 214, MVP-2059): DMARC und compauth zählen nur
 * aus der Bewertung des eigenen Eingangsservers, gewählt über dessen
 * authserv-id oder die oberste Kopfzeile bei Microsoft 365. Ohne Einstellung
 * am Postfach gilt nichts als bestätigt. Das Spam-Urteil des Servers kann
 * nur verschärfen; ein Fälscher gewinnt nichts, wenn er es selbst setzt.
 */
final class MailAuthenticationCheck {
    private const array FAILED = ['fail'];

    /** Ab diesem Spam Confidence Level stellt Microsoft 365 in Junk zu. */
    private const int SPAM_SCL = 5;

    /** @return array{reasons: list<MailTrustReason>, confirmed: bool} */
    public function check(EmailConnection $connection, ParsedMessage $message, SenderContext $sender): array {
        $reasons = [];
        if (self::mailboxCount($message->headers->values('from')) > 1) {
            $reasons[] = MailTrustReason::MultipleFrom;
        }
        if ($this->isSpam($message)) {
            $reasons[] = MailTrustReason::ServerSpam;
        }

        $ids = $connection->trustedAuthservIds();
        $topmost = (bool) $connection->is_topmost_auth_trusted && ! $connection->usesImap();
        if ($ids === [] && ! $topmost) {
            return ['reasons' => [...$reasons, MailTrustReason::AuthNotConfigured], 'confirmed' => false];
        }
        $results = AuthenticationResultsParser::selectTrusted($message->headers->values('authentication-results'), $ids, $topmost);
        if ($results === null || $sender->registrable === null) {
            return ['reasons' => [...$reasons, MailTrustReason::AuthMissing], 'confirmed' => false];
        }

        $dmarc = $this->current($results, 'dmarc');
        $compauth = $this->current($results, 'compauth');
        $evaluated = $dmarc?->getProperty('header.from') ?? $compauth?->getProperty('header.from');
        if ($evaluated !== null && self::registrable($evaluated) !== $sender->registrable) {
            $reasons[] = MailTrustReason::AuthDomainMismatch;
        }

        if (in_array($dmarc?->getResult(), self::FAILED, true) || in_array($compauth?->getResult(), self::FAILED, true)) {
            $reasons[] = MailTrustReason::AuthFailed;
            $confirmed = false;
        } else {
            $confirmed = $dmarc?->getResult() === 'pass' || $compauth?->getResult() === 'pass' || $this->aligned($results, $sender->registrable);
        }
        if (! $confirmed && ! in_array(MailTrustReason::AuthFailed, $reasons, true)) {
            $reasons[] = $sender->ownDomain ? MailTrustReason::OwnDomainForeignServer : MailTrustReason::AuthUnconfirmed;
        }

        return ['reasons' => $reasons, 'confirmed' => $confirmed && ! in_array(MailTrustReason::AuthDomainMismatch, $reasons, true)];
    }

    private function isSpam(ParsedMessage $message): bool {
        foreach ($message->headers->values('x-spam-flag') as $value) {
            if (strcasecmp(trim($value), 'yes') === 0) {
                return true;
            }
        }
        foreach ([...$message->headers->values('x-spam-status'), ...$message->headers->values('x-spam')] as $value) {
            if (preg_match('/^\s*yes\b/i', $value) === 1) {
                return true;
            }
        }
        foreach ($message->headers->values('x-ms-exchange-organization-scl') as $value) {
            if (is_numeric(trim($value)) && (int) trim($value) >= self::SPAM_SCL) {
                return true;
            }
        }
        foreach ($message->headers->values('x-forefront-antispam-report') as $value) {
            if (preg_match('/(?:^|;)\s*SCL:(\d+)/i', $value, $match) === 1 && (int) $match[1] >= self::SPAM_SCL) {
                return true;
            }
        }

        return false;
    }

    /** Ergebnis der Methode in Version 1; unbekannte Versionen zählen nicht (RFC 8601 Abschnitt 2.6). */
    private function current(AuthenticationResults $results, string $method): ?AuthenticationResult {
        foreach ($results->getResults($method) as $result) {
            if ($result->getMethodVersion() === 1) {
                return $result;
            }
        }

        return null;
    }

    /** DKIM- oder SPF-Pass mit der Domain des Absenders, wenn DMARC nichts sagt. */
    private function aligned(AuthenticationResults $results, string $registrable): bool {
        foreach ($results->getResults('dkim') as $dkim) {
            if ($dkim->getMethodVersion() === 1 && $dkim->getResult() === 'pass' && self::registrable((string) ($dkim->getProperty('header.d') ?? $dkim->getProperty('header.i') ?? '')) === $registrable) {
                return true;
            }
        }
        foreach ($results->getResults('spf') as $spf) {
            if ($spf->getMethodVersion() === 1 && $spf->getResult() === 'pass' && self::registrable((string) ($spf->getProperty('smtp.mailfrom') ?? '')) === $registrable) {
                return true;
            }
        }

        return false;
    }

    /**
     * Postfächer in allen From-Zeilen, nicht nur Zeilen: `Böse <x@a>, <rechnung@b>`
     * ist eine Zeile mit zwei Absendern. Anzeigenamen in Anführungszeichen und
     * Kommentare zählen nicht.
     *
     * @param  list<string>  $values
     */
    private static function mailboxCount(array $values): int {
        $count = 0;
        foreach ($values as $value) {
            $value = (string) preg_replace(['/"(?:[^"\\\\]|\\\\.)*"/u', '/\([^()]*\)/u'], ' ', $value);
            $count += max(1, (int) preg_match_all('/[^\s<>,;:"()\[\]@]+@[^\s<>,;:"()\[\]@]+/u', $value));
        }

        return $count;
    }

    /** Registrierbare Domain aus Adresse oder Domain (`@firma.de`, `a@firma.de`, `firma.de`). */
    private static function registrable(string $value): ?string {
        $value = trim($value);
        $domain = str_contains($value, '@') ? substr($value, (int) strrpos($value, '@') + 1) : $value;

        return $domain !== '' ? DomainHelper::registrableDomain($domain) : null;
    }
}
