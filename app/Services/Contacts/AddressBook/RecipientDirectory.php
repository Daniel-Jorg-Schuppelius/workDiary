<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RecipientDirectory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Contacts\AddressBook;

use App\Enums\User\Permission;
use App\Models\Contacts\{AddressBookContact, ExternalContact};
use App\Models\Customer\Customer;
use App\Models\Platform\User;
use App\Models\Supplier\Supplier;
use App\Services\Contacts\AddressBook\Dto\RecipientSuggestion;
use App\Services\Licensing\FeatureFlagResolver;
use App\Services\Stammdaten\ContactPersons;
use CommonToolkit\Helper\Data\EmailHelper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/**
 * Empfängervorschläge aus den Kontakten, die die Person sehen darf: eigenes
 * Adressbuch, gemeinsames Adressbuch, Ansprechpartner von Kunden und
 * Lieferanten, externe Beteiligte (nur mit deren Recht). Bewusst ohne Cache:
 * die Liste hängt an der Person, ein geteilter Schlüssel gäbe persönliche
 * Kontakte weiter (MVP-2086).
 */
final class RecipientDirectory {
    public const int MIN_TERM = 2;

    /** Kandidaten je Quelle, bevor gemischt und gekürzt wird. */
    private const int PER_SOURCE = 25;

    public function __construct(private readonly FeatureFlagResolver $features) {}

    /** @return list<RecipientSuggestion> eigene vor gemeinsamen vor Stammdaten, jede Adresse einmal */
    public function search(User $user, int $organizationId, string $term, int $limit = 10): array {
        $term = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $term));
        if (mb_strlen($term) < self::MIN_TERM || $user->isCustomer() || $user->isDeactivated()) {
            return [];
        }

        $suggestions = [
            ...$this->addressBook(AddressBookContact::query()->where('organization_id', $organizationId)->personalOf($user), 'personal', $term),
            ...$this->addressBook(AddressBookContact::query()->where('organization_id', $organizationId)->shared(), 'shared', $term),
            ...$this->parties($user, Customer::class, 'customers.index', 'customer', $organizationId, $term),
            ...$this->parties($user, Supplier::class, 'suppliers.index', 'supplier', $organizationId, $term),
            ...$this->externalContacts($user, $organizationId, $term),
        ];

        return self::unique($suggestions, $limit);
    }

    /**
     * Erste Fundstelle je Adresse gewinnt; die Reihenfolge der Quellen ist die Rangfolge.
     *
     * @param  list<RecipientSuggestion>  $suggestions
     * @return list<RecipientSuggestion>
     */
    public static function unique(array $suggestions, int $limit): array {
        $byAddress = [];
        foreach ($suggestions as $suggestion) {
            $byAddress[$suggestion->address] ??= $suggestion;
            if (count($byAddress) >= $limit) {
                break;
            }
        }

        return array_values($byAddress);
    }

    /** Vorschlag nur mit gültiger Adresse; Namen ohne Steuerzeichen. */
    public static function suggestion(?string $address, ?string $name, string $source, ?string $hint, string $term): ?RecipientSuggestion {
        $address = EmailHelper::normalize((string) $address);
        if ($address === '' || ! EmailHelper::validateEmail($address)) {
            return null;
        }
        $clean = static function (?string $value): ?string {
            $value = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) $value));

            return $value !== '' ? $value : null;
        };
        $name = $clean($name);
        $hint = $clean($hint);
        if ($hint !== null && $name !== null && mb_strtolower($hint) === mb_strtolower($name)) {
            $hint = null;
        }
        foreach ([$address, $name, $hint] as $haystack) {
            if ($haystack !== null && mb_stripos($haystack, $term) !== false) {
                return new RecipientSuggestion($address, $name, $source, $hint);
            }
        }

        return null;
    }

    /**
     * @param  Builder<AddressBookContact>  $query
     * @return list<RecipientSuggestion>
     */
    private function addressBook(Builder $query, string $source, string $term): array {
        $found = [];
        foreach ($query->whereNotNull('email')->matching($term)->orderBy('contact_name')->orderBy('company')->limit(self::PER_SOURCE)->get() as $contact) {
            $found[] = self::suggestion($contact->email, $contact->contact_name ?: $contact->company, $source, $contact->company, $term);
        }

        return array_values(array_filter($found));
    }

    /**
     * Stammadresse und Ansprechpartner; archivierte Parteien und Sammelkontakte nicht.
     *
     * @param  class-string<Customer|Supplier>  $model
     * @return list<RecipientSuggestion>
     */
    private function parties(User $user, string $model, string $route, string $source, int $organizationId, string $term): array {
        if (! Gate::forUser($user)->allows('viewAny', $model) || ! $this->features->routeEnabled($route)) {
            return [];
        }

        $parties = $model::query()
            ->where('organization_id', $organizationId)
            ->whereNull('archived_at')
            ->withoutCollective()
            ->where(fn (Builder $q) => $q->whereLikeEscaped('name', $term)
                ->orWhereLikeEscaped('contact_name', $term)
                ->orWhereLikeEscaped('email', $term)
                ->orWhereLikeEscaped('contact_persons', $term, 'both', true))
            ->orderBy('name')
            ->limit(self::PER_SOURCE)
            ->get(['id', 'name', 'contact_name', 'email', 'contact_persons']);

        $found = [];
        foreach ($parties as $party) {
            $found[] = self::suggestion($party->email, $party->contact_name ?: $party->name, $source, $party->name, $term);
            foreach (ContactPersons::normalizeAll($party->contact_persons ?? []) as $person) {
                $found[] = self::suggestion($person['email'] ?? null, $person['name'] ?? null, $source, $party->name, $term);
            }
        }

        return array_values(array_filter($found));
    }

    /** @return list<RecipientSuggestion> */
    private function externalContacts(User $user, int $organizationId, string $term): array {
        if (! $user->can(Permission::ExternalParticipantManage->value)) {
            return [];
        }

        $found = [];
        foreach (ExternalContact::query()
            ->where('organization_id', $organizationId)
            ->whereNotNull('email')
            ->where(fn (Builder $q) => $q->whereLikeEscaped('name', $term)->orWhereLikeEscaped('email', $term))
            ->orderBy('name')
            ->limit(self::PER_SOURCE)
            ->get() as $contact) {
            $found[] = self::suggestion($contact->email, $contact->name, 'external', $contact->party->label(), $term);
        }

        return array_values(array_filter($found));
    }
}
