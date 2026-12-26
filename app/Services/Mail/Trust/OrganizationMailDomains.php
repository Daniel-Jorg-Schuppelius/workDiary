<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrganizationMailDomains.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Mail\Trust;

use App\Enums\MailClient\MailAccountKind;
use App\Models\Customer\Customer;
use App\Models\Mail\EmailConnection;
use App\Models\MailClient\MailAccount;
use App\Models\Platform\Organization;
use App\Models\Supplier\Supplier;
use App\Services\Stammdaten\ContactPersons;
use App\Settings\SettingsRegistry;
use CommonToolkit\Helper\Data\{DomainHelper, EmailHelper};
use Illuminate\Support\Facades\Cache;

/**
 * Bekannte Domains einer Organisation für die Echtheitsprüfung (Feature 214,
 * MVP-2059): eigene (Eingangspostfächer, gemeinsame Mailkonten, Kontaktadresse der
 * E-Rechnung, weitere eigene Domains aus der Einstellung, MVP-2082) und die von
 * Kunden und Lieferanten samt Ansprechpartnern.
 * Freemail-Anbieter zählen nicht — sonst wäre jeder Absender dort „eigen“
 * oder „bekannt“. Eine Domain, die auch eine Partei nutzt, wird nicht eigen
 * (MVP-2103, MVP-2119). Zwischengespeichert nur als Arrays von Domains.
 */
final class OrganizationMailDomains {
    /** Weitere eigene Domains (MVP-2082); schreibt nur der Dialog der Echtheitsprüfung. */
    public const string OWN_DOMAINS_SETTING = 'mail.own_domains';

    private const string CACHE_PREFIX = 'mail-trust-domains:4:';

    private const int CACHE_SECONDS = 600;

    /**
     * `conflicts` sind abgeleitete oder eingetragene Domains, die auch einem Kunden oder Lieferanten gehören
     * (MVP-2103, MVP-2119): Sie zählen nicht als eigen, wie bei der Eingabe von Hand.
     *
     * @return array{own: list<string>, parties: list<string>, conflicts: list<string>} registrierbare Domains, ASCII
     */
    public function for(Organization $organization): array {
        $cached = Cache::get(self::CACHE_PREFIX . $organization->id);
        if (is_array($cached) && is_array($cached['own'] ?? null) && is_array($cached['parties'] ?? null) && is_array($cached['conflicts'] ?? null)) {
            return ['own' => self::strings($cached['own']), 'parties' => self::strings($cached['parties']), 'conflicts' => self::strings($cached['conflicts'])];
        }

        $parties = $this->partyDomains((int) $organization->id);
        // Auch eine von Hand eingetragene Domain (MVP-2119): sie kann nach dem Speichern einer Partei zugeordnet worden sein.
        $candidates = array_values(array_unique([...$this->derivedOwnDomains($organization), ...self::configuredDomains($organization)]));
        $conflicts = array_values(array_intersect($candidates, $parties));
        $own = array_values(array_diff($candidates, $parties));
        $domains = ['own' => $own, 'parties' => $parties, 'conflicts' => $conflicts];
        Cache::put(self::CACHE_PREFIX . $organization->id, $domains, self::CACHE_SECONDS);

        return $domains;
    }

    public static function forget(int $organizationId): void {
        Cache::forget(self::CACHE_PREFIX . $organizationId);
    }

    /** Registrierbare Domain einer Adresse (ASCII, IDN als A-Label); null bei Freemail oder ungültig. */
    public static function registrableOf(string $email, bool $skipFreemail = true): ?string {
        $email = EmailHelper::normalize($email);
        $domain = EmailHelper::extractDomain($email);
        if ($domain === null || ($skipFreemail && EmailHelper::isFreeEmailProvider($email))) {
            return null;
        }

        return DomainHelper::registrableDomain($domain);
    }

    /** @return list<string> Domains aus Postfächern, gemeinsamen Mailkonten und der Kontaktadresse der E-Rechnung */
    private function derivedOwnDomains(Organization $organization): array {
        $addresses = [(string) data_get((array) ($organization->settings ?? []), 'einvoice.contact_email', '')];
        foreach (EmailConnection::query()->withoutGlobalScopes()->where('organization_id', $organization->id)->get(['mailbox_address', 'username']) as $connection) {
            $addresses[] = (string) $connection->mailbox_address;
            $addresses[] = (string) $connection->username;
        }
        // Nur gemeinsame Postfächer: ein persönliches Konto bei einem Freemail-Anbieter, den die Liste nicht kennt, machte dessen Domain zur eigenen.
        foreach (MailAccount::query()->withoutGlobalScopes()->where('organization_id', $organization->id)->where('kind', MailAccountKind::Shared->value)->pluck('email_address') as $address) {
            $addresses[] = (string) $address;
        }

        return self::domainsOf($addresses);
    }

    /** @return list<string> weitere eigene Domains aus der Einstellung, registrierbar und ASCII */
    public static function configuredDomains(Organization $organization): array {
        $domains = [];
        foreach ((array) app(SettingsRegistry::class)->effective(self::OWN_DOMAINS_SETTING, $organization)->value as $value) {
            $domain = is_string($value) ? DomainHelper::registrableDomain($value) : null;
            if ($domain !== null) {
                $domains[$domain] = true;
            }
        }

        return array_map('strval', array_keys($domains));
    }

    /** @return list<string> */
    private function partyDomains(int $organizationId): array {
        $addresses = [];
        foreach ([Customer::class, Supplier::class] as $class) {
            $query = $class::query()->withoutGlobalScopes()->where('organization_id', $organizationId)->select(['id', 'email', 'contact_persons']);
            foreach ($query->cursor() as $party) {
                $addresses[] = (string) $party->getAttribute('email');
                foreach (ContactPersons::normalizeAll((array) ($party->getAttribute('contact_persons') ?? [])) as $person) {
                    $addresses[] = (string) ($person['email'] ?? '');
                }
            }
        }

        return self::domainsOf($addresses);
    }

    /**
     * @param  list<string>  $addresses
     * @return list<string>
     */
    private static function domainsOf(array $addresses): array {
        $domains = [];
        foreach ($addresses as $address) {
            $domain = str_contains($address, '@') ? self::registrableOf($address) : null;
            if ($domain !== null) {
                $domains[$domain] = true;
            }
        }

        return array_map('strval', array_keys($domains));
    }

    /**
     * @param  array<mixed>  $values
     * @return list<string>
     */
    private static function strings(array $values): array {
        return array_values(array_filter($values, 'is_string'));
    }
}
