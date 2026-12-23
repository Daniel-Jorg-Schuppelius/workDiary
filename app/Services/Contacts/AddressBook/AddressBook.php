<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AddressBook.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Contacts\AddressBook;

use App\Models\Contacts\AddressBookContact;
use App\Models\Platform\User;
use App\Services\Contacts\AddressBook\Exceptions\AddressBookConflictException;
use App\Services\Stammdaten\ContactDetailsWriter;
use CommonToolkit\Helper\Data\EmailHelper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Schreibweg des Adressbuchs (MVP-2086). Neue Kontakte sind persönlich; in das
 * gemeinsame Adressbuch kommt ein Kontakt nur über {@see share()}. Jede
 * Änderung prüft den Stand (`version`) unter Sperre, damit zwei Personen sich
 * nicht still überschreiben.
 */
final class AddressBook {
    /** Freigabe trotz gleichnamigem gemeinsamem Eintrag als eigener Eintrag. */
    public const string SHARE_SEPARATE = 'separate';

    /** Freigabe als Ergänzung eines vorhandenen gemeinsamen Eintrags. */
    public const string SHARE_MERGE = 'merge';

    /** Eingabenamen der Postanschrift, wie sie {@see ContactDetailsWriter::writeInline()} kennt. */
    private const array ADDRESS_FIELDS = ['address_street', 'address_zip', 'address_city', 'country'];

    public function __construct(private readonly ContactDetailsWriter $writer) {}

    /** @param  array<string, mixed>  $data  geprüfte Formular- oder Importwerte */
    public function create(User $actor, int $organizationId, array $data): AddressBookContact {
        return DB::transaction(function () use ($actor, $organizationId, $data): AddressBookContact {
            $contact = new AddressBookContact;
            $contact->fill($this->details($data));
            $contact->forceFill([
                'organization_id' => $organizationId,
                'owner_user_id' => $actor->id,
                'version' => 1,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ])->save();
            $this->writeAddress($contact, $data);

            return $contact;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws AddressBookConflictException
     */
    public function update(User $actor, AddressBookContact $contact, array $data, ?int $expectedVersion): AddressBookContact {
        return DB::transaction(function () use ($actor, $contact, $data, $expectedVersion): AddressBookContact {
            $locked = $this->lock($contact, $expectedVersion);
            $locked->fill($this->details($data));
            $locked->forceFill(['version' => $locked->version + 1, 'updated_by' => $actor->id])->save();
            $this->writeAddress($locked, $data);

            return $locked;
        });
    }

    /** @throws AddressBookConflictException */
    public function delete(AddressBookContact $contact, ?int $expectedVersion): void {
        DB::transaction(function () use ($contact, $expectedVersion): void {
            $this->lock($contact, $expectedVersion)->delete();
        });
    }

    /**
     * Persönlichen Kontakt in das gemeinsame Adressbuch geben. Gibt es dort
     * schon einen Eintrag mit derselben Adresse (ohne Adresse: demselben Namen),
     * muss die Person entscheiden: als eigenen Eintrag freigeben oder den
     * vorhandenen ergänzen — dabei füllt sie nur leere Felder, der Eintrag der
     * anderen bleibt sonst unverändert, und der persönliche Kontakt entfällt.
     *
     * @throws AddressBookConflictException
     * @throws ValidationException
     */
    public function share(User $actor, AddressBookContact $contact, ?int $expectedVersion, ?string $resolution, ?AddressBookContact $mergeTarget): AddressBookContact {
        return DB::transaction(function () use ($actor, $contact, $expectedVersion, $resolution, $mergeTarget): AddressBookContact {
            $locked = $this->lock($contact, $expectedVersion);
            if (! $locked->isOwnedBy($actor)) {
                throw new AddressBookConflictException($locked->version);
            }

            $duplicates = $this->sharedDuplicates($locked);
            if ($resolution === self::SHARE_MERGE) {
                $target = $mergeTarget !== null ? collect($duplicates)->first(fn (AddressBookContact $d): bool => $d->is($mergeTarget)) : null;
                if ($target === null) {
                    throw ValidationException::withMessages(['resolution' => (string) __('address_book.share.merge_target_invalid')]);
                }

                return $this->mergeInto($actor, $locked, $target);
            }

            if ($duplicates !== [] && $resolution !== self::SHARE_SEPARATE) {
                throw ValidationException::withMessages(['resolution' => (string) __('address_book.share.duplicate_decision_required')]);
            }

            $locked->forceFill([
                'owner_user_id' => null,
                'shared_at' => now(),
                'shared_by' => $actor->id,
                'version' => $locked->version + 1,
                'updated_by' => $actor->id,
            ])->save();

            return $locked;
        });
    }

    /**
     * Gemeinsame Einträge, die dieselbe Person beschreiben.
     *
     * @return list<AddressBookContact>
     */
    public function sharedDuplicates(AddressBookContact $contact): array {
        return $this->duplicatesIn(
            AddressBookContact::query()->where('organization_id', $contact->organization_id)->shared()->whereKeyNot($contact->getKey()),
            $contact->email,
            $contact->contact_name,
            $contact->company,
        );
    }

    /**
     * Dubletten in einem Bestand: gleiche Adresse; ohne Adresse gleicher Name
     * bei gleicher Firma. Groß/klein zählt nicht.
     *
     * @param  Builder<AddressBookContact>  $pool
     * @return list<AddressBookContact>
     */
    public function duplicatesIn(Builder $pool, ?string $email, ?string $name, ?string $company): array {
        $email = self::normalizeEmail($email);
        if ($email !== null) {
            return array_values($pool->where('email', $email)->orderBy('id')->get()->all());
        }

        $name = trim((string) $name);
        if ($name === '') {
            return [];
        }
        $lower = static fn (?string $value): string => mb_strtolower(trim((string) $value));

        return array_values($pool->whereNull('email')->whereLikeEscaped('contact_name', $name, 'both', 'and', true)->orderBy('id')->get()
            ->filter(fn (AddressBookContact $c): bool => $lower($c->contact_name) === $lower($name) && $lower($c->company) === $lower($company))
            ->all());
    }

    public static function normalizeEmail(?string $email): ?string {
        $email = EmailHelper::normalize((string) $email);

        return $email !== '' ? $email : null;
    }

    private function mergeInto(User $actor, AddressBookContact $personal, AddressBookContact $target): AddressBookContact {
        $target = AddressBookContact::query()->whereKey($target->getKey())->lockForUpdate()->firstOrFail();
        $filled = [];
        foreach (AddressBookContact::DETAIL_FIELDS as $field) {
            if (blank($target->getAttribute($field)) && ! blank($personal->getAttribute($field))) {
                $filled[$field] = $personal->getAttribute($field);
            }
        }
        if ($filled !== []) {
            $target->fill($filled);
            $target->forceFill(['version' => $target->version + 1, 'updated_by' => $actor->id])->save();
        }
        if (! $target->postalAddress()['has_any']) {
            $address = $personal->postalAddress();
            $this->writer->writeAddress($target, ['street' => $address['street'], 'zip' => $address['zip'], 'city' => $address['city'], 'country' => $address['country']]);
        }
        $personal->delete();

        return $target;
    }

    /**
     * Frisch und gesperrt lesen, dann den Stand vergleichen.
     *
     * @throws AddressBookConflictException
     */
    private function lock(AddressBookContact $contact, ?int $expectedVersion): AddressBookContact {
        $locked = AddressBookContact::query()->whereKey($contact->getKey())->lockForUpdate()->first();
        if ($locked === null) {
            throw new AddressBookConflictException(0);
        }
        if ($expectedVersion !== null && $locked->version !== $expectedVersion) {
            throw new AddressBookConflictException($locked->version);
        }
        // Freigabe durch den Eigentümer in einem anderen Fenster: die Sichtbarkeit hat sich geändert.
        if ($contact->isPersonal() !== $locked->isPersonal()) {
            throw new AddressBookConflictException($locked->version);
        }

        return $locked;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function details(array $data): array {
        $details = array_intersect_key($data, array_flip(AddressBookContact::DETAIL_FIELDS));
        if (array_key_exists('email', $details)) {
            $details['email'] = self::normalizeEmail(is_string($details['email']) ? $details['email'] : null);
        }
        foreach ($details as $field => $value) {
            if (is_string($value)) {
                $value = trim($value);
                $details[$field] = $value !== '' ? $value : null;
            }
        }
        // Der Name wird aus den Teilen gebildet; ein mitgegebener Gesamtname nur ohne Teile (Import).
        if (array_intersect_key($details, array_flip(AddressBookContact::CONTACT_NAME_PARTS)) !== []) {
            unset($details['contact_name']);
        }

        return $details;
    }

    /**
     * Nur gelieferte Felder ändern sich: ein Import mit Ort ohne Straße lässt
     * die Straße stehen, das Formular liefert immer alle.
     *
     * @param  array<string, mixed>  $data
     */
    private function writeAddress(AddressBookContact $contact, array $data): void {
        $fields = array_intersect_key($data, array_flip(self::ADDRESS_FIELDS));
        if ($fields !== []) {
            $this->writer->writeInline($contact, $fields);
        }
    }
}
