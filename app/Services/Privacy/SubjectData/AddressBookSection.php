<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AddressBookSection.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Privacy\SubjectData;

use App\Models\Contacts\AddressBookContact;
use App\Models\Platform\User;
use CommonToolkit\Helper\Data\EmailHelper;
use Illuminate\Database\Eloquent\{Builder, Model};

/**
 * Adressbucheinträge mit der E-Mail-Adresse der betroffenen Person (MVP-2086),
 * auch aus persönlichen Adressbüchern anderer — mit Inhalt, nur hier in der
 * Auskunft. Deren Eigentümer benachrichtigt der Exporter ohne Inhalt.
 */
class AddressBookSection extends AbstractSubjectSection implements DisclosesPrivateRecords {
    public function key(): string {
        return 'address_book';
    }

    public function title(): string {
        return (string) __('address_book.privacy.title');
    }

    public function portable(): bool {
        return false;
    }

    public function build(Model $subject): array {
        return ['families' => [
            $this->contacts('address_book_personal', (string) __('address_book.privacy.personal'), $this->matches($subject)?->whereNotNull('owner_user_id')),
            $this->contacts('address_book_shared', (string) __('address_book.privacy.shared'), $this->matches($subject)?->whereNull('owner_user_id')),
        ]];
    }

    public function privateRecordOwners(Model $subject): array {
        $query = $this->matches($subject)?->whereNotNull('owner_user_id');
        if ($query === null) {
            return [];
        }
        if ($subject instanceof User) {
            $query->where('owner_user_id', '!=', $subject->getKey());
        }

        /** @var array<int, int> $owners */
        $owners = $query->toBase()->reorder()->groupBy('owner_user_id')->selectRaw('owner_user_id, COUNT(*) as cnt')
            ->pluck('cnt', 'owner_user_id')->map(static fn (mixed $count): int => (int) $count)->all();

        return $owners;
    }

    /** @return Builder<AddressBookContact>|null */
    private function matches(Model $subject): ?Builder {
        $email = EmailHelper::normalize((string) $subject->getAttribute('email'));
        if ($email === '') {
            return null;
        }

        return AddressBookContact::query()->withoutGlobalScopes()
            ->where('organization_id', (int) $subject->getAttribute('organization_id'))
            ->where('email', $email);
    }

    /**
     * @param  Builder<AddressBookContact>|null  $query
     * @return array{table: string, label: string, count: int, from: string|null, to: string|null, columns: array<string, string>, rows: list<list<string|null>>}
     */
    private function contacts(string $table, string $label, ?Builder $query): array {
        $columns = [
            'name' => (string) __('address_book.field.name'),
            'company' => (string) __('address_book.field.company'),
            'job_title' => (string) __('address_book.field.job_title'),
            'email' => (string) __('address_book.field.email'),
            'phone' => (string) __('address_book.field.phone'),
            'mobile' => (string) __('address_book.field.mobile'),
            'address' => (string) __('address_book.group.address'),
            'note' => (string) __('address_book.field.note'),
            'created_at' => (string) __('Angelegt'),
        ];
        $rows = [];
        $dates = [];
        foreach ($query === null ? [] : $query->orderBy('created_at')->orderBy('id')->cursor() as $contact) {
            /** @var AddressBookContact $contact */
            $rows[] = [
                $this->str($contact->contact_name),
                $this->str($contact->company),
                $this->str($contact->job_title),
                $this->str($contact->email),
                $this->str($contact->phone),
                $this->str($contact->mobile),
                $this->str(implode(', ', $contact->postalAddressLines())),
                $this->str($contact->note),
                $this->str($contact->created_at),
            ];
            $dates[] = $this->date($contact->created_at);
        }
        $dates = array_values(array_filter($dates));

        return [
            'table' => $table,
            'label' => $label,
            'count' => count($rows),
            'from' => $dates[0] ?? null,
            'to' => $dates === [] ? null : $dates[count($dates) - 1],
            'columns' => $columns,
            'rows' => $rows,
        ];
    }
}
