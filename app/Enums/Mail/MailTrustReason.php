<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailTrustReason.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\Mail;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

/**
 * Grund eines Echtheits-Urteils (Feature 214, MVP-2059/2060). Jeder Grund hat
 * eine feste Stufe; so lässt sich das Urteil nach einer Freigabe oder einem
 * Prüfvermerk aus den verbliebenen Gründen neu bilden.
 */
enum MailTrustReason: string implements HasLabel {
    use HasOptions;

    case AuthNotConfigured = 'auth_not_configured';
    case AuthMissing = 'auth_missing';
    case AuthUnconfirmed = 'auth_unconfirmed';
    case AuthFailed = 'auth_failed';
    case AuthDomainMismatch = 'auth_domain_mismatch';
    case OwnDomainForeignServer = 'own_domain_foreign_server';
    case ServerSpam = 'server_spam';
    case MultipleFrom = 'multiple_from';
    case LookalikeOwnDomain = 'lookalike_own_domain';
    case LookalikePartyDomain = 'lookalike_party_domain';
    case SimilarPartyDomain = 'similar_party_domain';
    case DisplayNameAddress = 'display_name_address';
    case DisplayNameKnownAddress = 'display_name_known_address';
    case ReplyToDiffers = 'reply_to_differs';
    case ReplyToDiffersKnown = 'reply_to_differs_known';
    case LinkMismatch = 'link_mismatch';
    case AttachmentExecutable = 'attachment_executable';
    case AttachmentDisguised = 'attachment_disguised';
    case AttachmentArchive = 'attachment_archive';
    case AttachmentMacro = 'attachment_macro';
    case AttachmentHtml = 'attachment_html';
    case AttachmentOneNote = 'attachment_onenote';
    case IbanChanged = 'iban_changed';
    case IbanOwnDomain = 'iban_own_domain';
    case IbanFirst = 'iban_first';
    case CheckFailed = 'check_failed';

    public function label(): string {
        return (string) __('enums.mail.trust_reason.' . $this->value);
    }

    public function level(): MailTrustLevel {
        return match ($this) {
            self::AuthFailed, self::AuthDomainMismatch, self::OwnDomainForeignServer, self::MultipleFrom,
            self::LookalikeOwnDomain, self::LookalikePartyDomain, self::DisplayNameKnownAddress, self::ReplyToDiffersKnown,
            self::AttachmentExecutable, self::AttachmentDisguised, self::IbanChanged, self::IbanOwnDomain => MailTrustLevel::Red,
            default => MailTrustLevel::Yellow,
        };
    }

    /** Gründe aus der Bankverbindung (MVP-2060); ein Prüfvermerk nimmt sie neu auf. */
    public function concernsBankDetails(): bool {
        return in_array($this, [self::IbanChanged, self::IbanOwnDomain, self::IbanFirst], true);
    }

    /**
     * Zweifel am Absender oder gefährlicher Inhalt: Dann übernimmt kein Handler die Mail.
     * Bankdaten allein sperren nicht — sie schützt die Zahlsperre der Eingangsrechnung,
     * und eine weitergeleitete Rechnung soll ihren Weg weiter nehmen. Unbekannte Gründe sperren.
     *
     * @param  iterable<string>  $keys
     */
    public static function blocksHandlers(iterable $keys): bool {
        foreach ($keys as $key) {
            $reason = self::tryFrom($key);
            if ($reason === null || ($reason->level() === MailTrustLevel::Red && ! $reason->concernsBankDetails())) {
                return true;
            }
        }

        return false;
    }

    /**
     * Stufe aus gespeicherten Gründen; unbekannte Schlüssel zählen rot,
     * damit ein fremder oder veralteter Eintrag nie Grün ergibt.
     *
     * @param  iterable<string>  $keys
     */
    public static function levelOf(iterable $keys): MailTrustLevel {
        $levels = [];
        foreach ($keys as $key) {
            $levels[] = self::tryFrom($key)?->level() ?? MailTrustLevel::Red;
        }

        return MailTrustLevel::worst(...$levels);
    }
}
