<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailIdentityCheck.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Mail\Trust;

use App\Enums\Mail\MailTrustReason;
use App\Services\Mail\ParsedMessage;
use CommonToolkit\Enums\DomainSimilarityReason;
use CommonToolkit\Helper\Data\{DomainSimilarityIndex, EmailHelper};
use Throwable;

/**
 * Wer zu sein vorgibt (Feature 214, MVP-2059): Absenderdomain, die einer
 * eigenen oder bekannten ähnelt, fremde Adresse im Anzeigenamen, Antworten an
 * eine andere Domain.
 */
final class MailIdentityCheck {
    /** Verwechslungen, die kein Tippfehler sind; bei Kunden- und Lieferantendomains rot. */
    private const array DECEPTIVE = [
        DomainSimilarityReason::Confusable,
        DomainSimilarityReason::MixedScript,
        DomainSimilarityReason::AsciiLookalike,
        DomainSimilarityReason::EmbeddedDomain,
    ];

    /** @return list<MailTrustReason> */
    public function check(ParsedMessage $message, SenderContext $sender): array {
        return [
            ...$this->lookalike($sender),
            ...$this->displayName($message, $sender),
            ...$this->replyTo($message, $sender),
        ];
    }

    /** @return list<MailTrustReason> */
    private function lookalike(SenderContext $sender): array {
        if ($sender->domain === null || ($sender->ownDomains === [] && $sender->partyDomains === [])) {
            return [];
        }
        try {
            $similarity = (new DomainSimilarityIndex([...$sender->ownDomains, ...$sender->partyDomains]))->check($sender->domain);
        } catch (Throwable $e) {
            // Ohne Ähnlichkeitsprüfung nie grün, wie bei einer gescheiterten Gesamtprüfung.
            report($e);

            return [MailTrustReason::CheckFailed];
        }
        if (! $similarity->isSimilar()) {
            return [];
        }
        if (in_array($similarity->getKnownDomain(), $sender->ownDomains, true)) {
            return [MailTrustReason::LookalikeOwnDomain];
        }
        foreach (self::DECEPTIVE as $reason) {
            if ($similarity->hasReason($reason)) {
                return [MailTrustReason::LookalikePartyDomain];
            }
        }

        return [$similarity->getDistance() === 0 ? MailTrustReason::LookalikePartyDomain : MailTrustReason::SimilarPartyDomain];
    }

    /** @return list<MailTrustReason> */
    private function displayName(ParsedMessage $message, SenderContext $sender): array {
        if (preg_match_all('/[^\s<>()"\'\[\],;:@]+@[^\s<>()"\'\[\],;:@]+\.[^\s<>()"\'\[\],;:@]{2,}/u', $message->fromName, $matches) < 1) {
            return [];
        }
        $reason = null;
        foreach ($matches[0] as $address) {
            $address = EmailHelper::normalize($address);
            if ($address === $sender->email) {
                continue;
            }
            $registrable = OrganizationMailDomains::registrableOf($address, false);
            if ($registrable !== null && $registrable !== $sender->registrable && (in_array($registrable, $sender->ownDomains, true) || in_array($registrable, $sender->partyDomains, true))) {
                return [MailTrustReason::DisplayNameKnownAddress];
            }
            $reason = MailTrustReason::DisplayNameAddress;
        }

        return $reason !== null ? [$reason] : [];
    }

    /**
     * Antwort an eine andere Domain; bei Freemail an eine andere Adresse,
     * weil dort jeder unter derselben Domain schreibt.
     *
     * @return list<MailTrustReason>
     */
    private function replyTo(ParsedMessage $message, SenderContext $sender): array {
        $freemail = $sender->email !== '' && EmailHelper::isFreeEmailProvider($sender->email);
        foreach ($message->replyTo as $address) {
            $address = EmailHelper::normalize($address);
            if ($address === '' || $address === $sender->email) {
                continue;
            }
            $registrable = OrganizationMailDomains::registrableOf($address, false);
            if ($registrable !== null && in_array($registrable, $sender->ownDomains, true)) {
                continue; // Antworten landen bei uns selbst.
            }
            if (! $freemail && $registrable !== null && $registrable === $sender->registrable) {
                continue;
            }

            return [$sender->isCustomer() || $sender->ownDomain ? MailTrustReason::ReplyToDiffersKnown : MailTrustReason::ReplyToDiffers];
        }

        return [];
    }
}
