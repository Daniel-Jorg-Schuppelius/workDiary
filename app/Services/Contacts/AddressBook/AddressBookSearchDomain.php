<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AddressBookSearchDomain.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Contacts\AddressBook;

use App\Models\Contacts\AddressBookContact;
use App\Models\Platform\User;
use App\Services\Search\Contracts\SearchDomain;
use App\Services\Search\Dto\SearchDomainFilters;
use Illuminate\Support\Facades\Gate;

/**
 * Adressbuch in der globalen Suche: eigene und gemeinsame Kontakte, nie die
 * persönlichen Kontakte anderer. Kein Personen- oder Kundenbezug, diese Filter
 * ergeben keine Treffer.
 */
final class AddressBookSearchDomain implements SearchDomain {
    public function key(): string {
        return 'address_book';
    }

    public function label(): string {
        return (string) __('address_book.title');
    }

    public function icon(): string {
        return 'contacts';
    }

    public function order(): int {
        return 16;
    }

    public function available(User $user): bool {
        return Gate::forUser($user)->allows('viewAny', AddressBookContact::class);
    }

    public function search(User $user, int $organizationId, string $term, SearchDomainFilters $filters, int $limit): array {
        if ($filters->person !== null || $filters->customer !== null) {
            return [];
        }
        $query = AddressBookContact::query()
            ->where('organization_id', $organizationId)
            ->visibleTo($user)
            ->matching($term);
        $filters->range($query, 'created_at');

        return array_values($query->orderBy('contact_name')->orderBy('company')->limit($limit)->get()
            ->map(fn (AddressBookContact $c): array => [
                'id' => $c->sqid,
                'title' => $c->displayName(),
                'subtitle' => implode(' · ', array_filter([$c->company !== $c->displayName() ? $c->company : null, $c->email, (string) __($c->isPersonal() ? 'address_book.book.personal' : 'address_book.book.shared')])) ?: null,
                'url' => route('address-book.index', ['contact' => $c->sqid]),
            ])
            ->all());
    }
}
