<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SenderContext.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Mail\Trust;

use App\Models\Contacts\ContactBankAccount;
use App\Models\Customer\Customer;
use App\Models\Finance\BankAccount;
use App\Models\Platform\{Organization, User};
use App\Models\Supplier\Supplier;
use App\Services\Mail\KnownSenders;
use App\Services\Stammdaten\ContactPersons;
use App\Support\Crypto\BlindIndex;
use App\Support\MorphMap;
use CommonToolkit\Helper\Data\{DomainHelper, EmailHelper};
use Illuminate\Database\Eloquent\Model;

/**
 * Wer schreibt (Feature 214, MVP-2059/2060): Adresse und Domain des
 * Absenders, ob sie der Organisation selbst gehört, ob Kunde oder Lieferant
 * dahinterstehen, deren Bankverbindungen und die eigenen — alles nur aus der
 * Organisation des Postfachs.
 */
final readonly class SenderContext {
    /**
     * @param  list<int>  $customerIds
     * @param  list<int>  $supplierIds
     * @param  list<string>  $partyIbanHashes  Blindindex der Bankverbindungen der Partei
     * @param  list<string>  $ownIbanHashes  Blindindex der eigenen Bankverbindungen
     * @param  list<string>  $ownDomains
     * @param  list<string>  $partyDomains
     */
    public function __construct(
        public int $organizationId,
        public string $email,
        public ?string $domain,
        public ?string $registrable,
        public bool $ownDomain,
        public array $customerIds,
        public array $supplierIds,
        public array $partyIbanHashes,
        public array $ownIbanHashes,
        public array $ownDomains,
        public array $partyDomains,
    ) {}

    public static function resolve(Organization $organization, string $email): self {
        $email = EmailHelper::normalize($email);
        $rawDomain = EmailHelper::extractDomain($email);
        $domain = $rawDomain !== null ? DomainHelper::normalize($rawDomain) : null;
        $registrable = $domain !== null ? DomainHelper::registrableDomain($domain) : null;
        $known = app(OrganizationMailDomains::class)->for($organization);
        $orgId = (int) $organization->id;

        $customers = $email !== '' ? self::partiesWithAddress(Customer::class, $orgId, $email) : [];
        $suppliers = $email !== '' ? self::partiesWithAddress(Supplier::class, $orgId, $email) : [];
        if ($email !== '') {
            // Portalzugänge gehören zum Kunden ({@see Customer::knownEmailAddresses()}).
            foreach (User::query()->withoutGlobalScopes()->where('organization_id', $orgId)->whereNotNull('customer_id')->whereRaw('LOWER(email) = ?', [$email])->pluck('customer_id') as $customerId) {
                $customers[(int) $customerId] ??= null;
            }
        }

        return new self(
            organizationId: $orgId,
            email: $email,
            domain: $domain,
            registrable: $registrable,
            ownDomain: $registrable !== null && in_array($registrable, $known['own'], true),
            customerIds: array_map('intval', array_keys($customers)),
            supplierIds: array_map('intval', array_keys($suppliers)),
            partyIbanHashes: self::partyIbanHashes($orgId, $customers, $suppliers),
            ownIbanHashes: self::ownIbanHashes($organization),
            ownDomains: $known['own'],
            partyDomains: $known['parties'],
        );
    }

    public function isCustomer(): bool {
        return $this->customerIds !== [];
    }

    public function isSupplier(): bool {
        return $this->supplierIds !== [];
    }

    /** IBANs aus Anhängen gehören zum Absender — nicht bei Kunden (Rechnungen Dritter) und nicht bei der eigenen Domain (weitergeleitete Belege). */
    public function attachmentsSpeakForSender(): bool {
        return ! $this->ownDomain && ($this->isSupplier() || ! $this->isCustomer());
    }

    public function isOwnIban(string $iban): bool {
        return array_intersect(BlindIndex::ibanCandidates($iban), $this->ownIbanHashes) !== [];
    }

    public function isPartyIban(string $iban): bool {
        return array_intersect(BlindIndex::ibanCandidates($iban), $this->partyIbanHashes) !== [];
    }

    /**
     * Kunden oder Lieferanten der Organisation mit dieser Adresse, auch über
     * Ansprechpartner. Die LIKE-Vorauswahl ist grob; entschieden wird exakt.
     *
     * @param  class-string<Customer|Supplier>  $class
     * @return array<int, Model|null>
     */
    public static function partiesWithAddress(string $class, int $organizationId, string $email): array {
        $found = [];
        $candidates = $class::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where(static fn ($query) => $query->whereRaw('LOWER(email) = ?', [$email])->orWhereRaw('LOWER(contact_persons) LIKE ?', ['%' . $email . '%']))
            ->limit(50)
            ->get();
        foreach ($candidates as $party) {
            $addresses = [(string) $party->getAttribute('email')];
            foreach (ContactPersons::normalizeAll((array) ($party->getAttribute('contact_persons') ?? [])) as $person) {
                $addresses[] = (string) ($person['email'] ?? '');
            }
            if (KnownSenders::contains($addresses, $email)) {
                $found[(int) $party->getKey()] = $party;
            }
        }

        return $found;
    }

    /**
     * @param  array<int, Model|null>  $customers
     * @param  array<int, Model|null>  $suppliers
     * @return list<string>
     */
    private static function partyIbanHashes(int $organizationId, array $customers, array $suppliers): array {
        $hashes = [];
        foreach ([Customer::class => $customers, Supplier::class => $suppliers] as $class => $parties) {
            if ($parties === []) {
                continue;
            }
            $ids = array_keys($parties);
            foreach (ContactBankAccount::query()->withoutGlobalScopes()
                ->where('organization_id', $organizationId)
                ->where('accountable_type', MorphMap::alias($class))
                ->whereIn('accountable_id', $ids)
                ->whereNotNull('iban_hash')
                ->pluck('iban_hash') as $hash) {
                $hashes[] = (string) $hash;
            }
            // Altbestand ohne Satellit: Bankverbindung nur in der Projektion.
            foreach ($class::query()->withoutGlobalScopes()->where('organization_id', $organizationId)->whereKey($ids)->get(['id', 'bank_iban']) as $party) {
                array_push($hashes, ...BlindIndex::ibanCandidates((string) $party->getAttribute('bank_iban')));
            }
        }

        return array_values(array_unique($hashes));
    }

    /** @return list<string> */
    private static function ownIbanHashes(Organization $organization): array {
        $hashes = array_map('strval', BankAccount::query()->withoutGlobalScopes()->withTrashed()
            ->where('organization_id', $organization->id)
            ->pluck('iban_hash')
            ->all());
        array_push($hashes, ...BlindIndex::ibanCandidates((string) data_get((array) ($organization->settings ?? []), 'einvoice.iban', '')));

        return array_values(array_unique(array_filter($hashes, static fn (string $hash): bool => $hash !== '')));
    }
}
