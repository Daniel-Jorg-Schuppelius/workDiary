<?php
/*
 * Created on   : Tue May 26 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : LexofficeContactSync.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Plugins\Lexoffice\Services;

use APIToolkit\Exceptions\ApiException;
use App\Enums\Integration\{DataDomain, IntegrationInboxStatus};
use App\Enums\Numbering\ContactNumberOutcome;
use App\Models\Contacts\ContactAddress;
use App\Models\Customer\Customer;
use App\Models\Integration\{ExternalReference, ExternalReferenceAlias, IntegrationInboxItem};
use App\Models\Platform\Organization;
use App\Models\Supplier\Supplier;
use App\Plugins\Lexoffice\Api\LexofficeClientFactory;
use App\Plugins\Lexoffice\Enums\LexofficeMatchPolicy;
use App\Plugins\Lexoffice\Exceptions\LexofficeApiException;
use App\Plugins\Lexoffice\LexofficePlugin;
use App\Services\Integration\Attributes\WritesDataDomain;
use App\Services\Integration\Contracts\OwnershipConflictReplay;
use App\Services\Integration\DataOwnershipGuard;
use App\Services\Integration\Dto\OwnershipClaim;
use App\Services\Stammdaten\{ContactNumberAdopter, ContactPersons};
use CommonToolkit\Helper\Data\{EmailHelper, PersonNameHelper};
use CommonToolkit\ValueObjects\VatNumber;
use Illuminate\Database\Eloquent\{Builder, Model};
use Lexoffice\API\Endpoints\ContactsEndpoint;

/**
 * Pull-Sync für Lexoffice-Kontakte. Verbindet existierende workDiary-Datensätze
 * mit ihren Lexoffice-Pendants über mehrere Match-Strategien und entscheidet
 * anhand der konfigurierten {@see LexofficeMatchPolicy}, wie mit
 * Daten-Konflikten umzugehen ist.
 *
 * Rollen-bewusst: Lexoffice-Kontakte tragen `roles.customer` und/oder
 * `roles.vendor`. Kunden-Rollen werden auf {@see Customer}, Lieferanten-Rollen
 * auf {@see Supplier} gemappt. Ein Kontakt mit beiden Rollen erzeugt zwei
 * ExternalReference-Zeilen mit identischer external_id, aber unterschiedlichem
 * referenceable_type.
 *
 * Arbeitet mit der Array-Form der SDK-Kontakte (Konflikt-Vergleich Feld für
 * Feld).
 *
 * Datenführerschaft „Kunden und Lieferanten“ (MVP-1592): Feldübernahme
 * (`LexofficeWins`) und Neuanlage nur, wenn Lexoffice schreiben darf; sonst
 * Führerschaftskonflikt. Verknüpfen und die Lexoffice-Kontaktnummer
 * (Nummernvergabe, eigene Achse) bleiben.
 */
#[WritesDataDomain(DataDomain::Customers)]
class LexofficeContactSync implements OwnershipConflictReplay {
    public const string OWNERSHIP_KIND = 'lexoffice.contact';

    /** @var array<string, int> */
    private array $counters = [];

    /**
     * @param  'both'|'customers'|'suppliers'  $only
     * @param  bool  $stageUnmatched  Remote-Kontakte ohne lokalen Match nicht verwerfen,
     *                                 sondern als CASE_UNMATCHED in die Zuordnungs-Inbox stellen.
     *                                 Greift nur, wenn $createMissingLocal === false.
     * @return array{matched: int, linked: int, created: int, conflicts: int, updated: int, unmatched: int, ambiguous: int, supplier_matched: int, supplier_linked: int, supplier_created: int, supplier_conflicts: int, supplier_updated: int, supplier_unmatched: int}
     */
    public function sync(
        Organization $organization,
        LexofficeMatchPolicy $policy,
        bool $createMissingLocal = false,
        string $only = 'both',
        bool $stageUnmatched = false,
    ): array {
        $client = app(LexofficeClientFactory::class)->for((int) $organization->id);
        $this->resetCounters();

        $contacts = new ContactsEndpoint($client);

        $page = 0;
        $pageSize = 100;

        do {
            try {
                $found = $contacts->search(['page' => $page, 'size' => $pageSize]);
            } catch (ApiException $e) {
                throw LexofficeApiException::fromApiException($e, __('Kontakte'), __('Kontakte abrufen'));
            }

            foreach ($found->getValues() as $contact) {
                $remote = $contact->toArray();
                if (empty($remote['id'])) {
                    continue;
                }
                foreach ($this->kindsFor($remote, $only) as $kind) {
                    $this->processKind($kind, $organization, $remote, $policy, $createMissingLocal, $stageUnmatched);
                }
            }

            $totalPages = $found->getTotalPages();
            $page++;
        } while ($page < $totalPages);

        /** @var array{matched: int, linked: int, created: int, conflicts: int, updated: int, unmatched: int, ambiguous: int, supplier_matched: int, supplier_linked: int, supplier_created: int, supplier_conflicts: int, supplier_updated: int, supplier_unmatched: int} $result */
        $result = $this->counters;

        return $result;
    }

    private function resetCounters(): void {
        $this->counters = [
            'matched' => 0,
            'linked' => 0,
            'created' => 0,
            'conflicts' => 0,
            'updated' => 0,
            'unmatched' => 0,
            'ambiguous' => 0,
            'supplier_matched' => 0,
            'supplier_linked' => 0,
            'supplier_created' => 0,
            'supplier_conflicts' => 0,
            'supplier_updated' => 0,
            'supplier_unmatched' => 0,
        ];
    }

    /**
     * Ermittelt, für welche Rollen (customer/vendor) ein Remote-Kontakt
     * verarbeitet werden soll — unter Berücksichtigung des `$only`-Filters.
     *
     * @param  array<string, mixed>  $remote
     * @return array<int, 'customer'|'vendor'>
     */
    private function kindsFor(array $remote, string $only): array {
        $roles = (array) data_get($remote, 'roles', []);
        $hasCustomer = array_key_exists('customer', $roles);
        $hasVendor = array_key_exists('vendor', $roles);

        // Legacy-Fallback: Kontakte ohne Rollen werden als Kunde behandelt.
        if (! $hasCustomer && ! $hasVendor) {
            $hasCustomer = true;
        }

        $kinds = [];
        if ($hasCustomer && $only !== 'suppliers') {
            $kinds[] = 'customer';
        }
        if ($hasVendor && $only !== 'customers') {
            $kinds[] = 'vendor';
        }

        return $kinds;
    }

    /**
     * @param  'customer'|'vendor'  $kind
     * @param  array<string, mixed>  $remote
     */
    private function processKind(string $kind, Organization $organization, array $remote, LexofficeMatchPolicy $policy, bool $createMissingLocal, bool $stageUnmatched = false): void {
        $modelClass = $kind === 'vendor' ? Supplier::class : Customer::class;
        $morphClass = (new $modelClass)->getMorphClass();
        $externalId = (string) $remote['id'];

        $existingRef = ExternalReference::query()
            ->forPlugin($organization, LexofficePlugin::ID, LexofficePlugin::EXT_TYPE_CONTACT)
            ->forReferenceableType($modelClass)
            ->forExternalId($externalId)
            ->first();

        if ($existingRef instanceof ExternalReference) {
            /** @var Customer|Supplier|null $record */
            $record = $modelClass::query()->find($existingRef->referenceable_id);
            if ($record === null) {
                return;
            }
            // Bereits verknüpft: ein evtl. noch offenes Staging-Item ist erledigt.
            $this->resolveUnmatchedInbox($organization, $morphClass, $externalId, $record);
            $this->bump($kind, 'matched');
            // Unveränderte Lexoffice-Version: kein Abgleich von Feldern, Adressen und
            // Ansprechpartnern (perf-07) — nur die Kontaktnummer (lokal kann sie frei
            // geworden sein) und die Konfliktprüfung darunter bleiben.
            // Fremd geführt wie unverändert: nur die Nummer, die Felder warten auf das Übernehmen.
            if ($this->unchangedSince($existingRef, $remote) || ! $this->permits($organization, $kind, $remote, $policy, $createMissingLocal, $stageUnmatched, $record)) {
                if ($this->applyContactNumber($record, $remote)) {
                    $record->save();
                    $this->bump($kind, 'updated');
                }
            } elseif ($this->applyRemote($record, $remote, $policy, $externalId)) {
                $this->bump($kind, 'updated');
            }
            // Konflikt-Erfassung ist unabhängig vom (Metadaten-)Update: auch wenn
            // gerade die Kontaktnummer aktualisiert wurde, kann es offene
            // Nutzerdaten-Konflikte geben, die der Mensch prüfen muss.
            if ($policy === LexofficeMatchPolicy::ManualReview && $this->hasConflict($record, $remote)) {
                $this->recordConflict($record, $remote, $externalId, $organization);
                $this->bump($kind, 'conflicts');
            }

            return;
        }

        // Alias-Fallback: per Merge umgeleitete Kontakt-UUID zeigt aufs
        // Merge-Ziel. Nur als „matched" zählen — Stammdaten pflegt die
        // Primär-Referenz des Ziels; der Alias-Kontakt ist das in Lexoffice
        // verbliebene Duplikat und darf das Ziel nicht überschreiben.
        $aliased = ExternalReferenceAlias::resolveModel($organization->id, LexofficePlugin::ID, LexofficePlugin::EXT_TYPE_CONTACT, $externalId);
        if ($aliased instanceof $modelClass) {
            $this->resolveUnmatchedInbox($organization, $morphClass, $externalId, $aliased);
            $this->bump($kind, 'matched');

            return;
        }

        $match = $this->findLocalMatch($modelClass, $organization, $remote);
        if ($match instanceof Model) {
            // Phase-C-Schutz: Zwei verschiedene Remote-Kontakte können denselben
            // lokalen Datensatz matchen. Existiert bereits eine Contact-Ref mit
            // ANDERER external_id, würde ein zweiter Insert extref_unique verletzen.
            if ($this->hasConflictingRef($match, $externalId)) {
                $this->recordAmbiguous($organization, $morphClass, $externalId, $remote, $match);
                $this->bump($kind, 'ambiguous');

                return;
            }

            ExternalReference::create([
                'organization_id' => $organization->id,
                'plugin_id' => LexofficePlugin::ID,
                'external_type' => LexofficePlugin::EXT_TYPE_CONTACT,
                'referenceable_type' => $morphClass,
                'referenceable_id' => $match->getKey(),
                'external_id' => $externalId,
                'external_number' => $this->extractContactNumber($remote, $kind) ?: null,
                'payload' => $remote,
                'synced_at' => now(),
            ]);
            // Frischer Match: ein evtl. zuvor gestagtes Unmatched-Item ist erledigt.
            $this->resolveUnmatchedInbox($organization, $morphClass, $externalId, $match);
            $this->bump($kind, 'linked');
            if (! $this->permits($organization, $kind, $remote, $policy, $createMissingLocal, $stageUnmatched, $match)) {
                if ($this->applyContactNumber($match, $remote)) {
                    $match->save();
                    $this->bump($kind, 'updated');
                }
            } elseif ($this->applyRemote($match, $remote, $policy, $externalId)) {
                $this->bump($kind, 'updated');
            }
            if ($policy === LexofficeMatchPolicy::ManualReview && $this->hasConflict($match, $remote)) {
                $this->recordConflict($match, $remote, $externalId, $organization);
                $this->bump($kind, 'conflicts');
            }

            return;
        }

        if ($createMissingLocal) {
            if (! $this->permits($organization, $kind, $remote, $policy, $createMissingLocal, $stageUnmatched, null)) {
                return;
            }
            $new = $this->createFromRemote($kind, $organization, $remote);
            if ($new instanceof Model) {
                ExternalReference::create([
                    'organization_id' => $organization->id,
                    'plugin_id' => LexofficePlugin::ID,
                    'external_type' => LexofficePlugin::EXT_TYPE_CONTACT,
                    'referenceable_type' => $morphClass,
                    'referenceable_id' => $new->getKey(),
                    'external_id' => $externalId,
                    'external_number' => $this->extractContactNumber($remote, $kind) ?: null,
                    'payload' => $remote,
                    'synced_at' => now(),
                ]);
                // Vergibt Lexoffice die Nummern, trägt der neue Kontakt sie gleich (MVP-1131).
                /** @var Customer|Supplier $new */
                app(ContactNumberAdopter::class)->adopt($new, LexofficePlugin::ID, $this->extractContactNumber($remote, $kind));
                // Aus dem Staging heraus angelegt → offenes Unmatched-Item schließen.
                $this->resolveUnmatchedInbox($organization, $morphClass, $externalId, $new);
                $this->bump($kind, 'created');
            }

            return;
        }

        // Inbox-First: Remote-Kontakt ohne lokales Pendant nicht verwerfen,
        // sondern zur manuellen Zuordnung/Zusammenführung in die Inbox stellen.
        if ($stageUnmatched) {
            $this->recordUnmatched($organization, $morphClass, $externalId, $remote);
            $this->bump($kind, 'unmatched');
        }
    }

    /**
     * Schreibt Lexoffice hier Stammdaten? Nur die Feldübernahme (`LexofficeWins`)
     * und die Neuanlage fragen die Datenführerschaft; Verknüpfen und Nummer nicht.
     *
     * @param  'customer'|'vendor'  $kind
     * @param  array<string, mixed>  $remote
     */
    private function permits(Organization $organization, string $kind, array $remote, LexofficeMatchPolicy $policy, bool $createMissingLocal, bool $stageUnmatched, ?Model $record): bool {
        if ($record !== null && $policy !== LexofficeMatchPolicy::LexofficeWins) {
            return true;
        }
        $mapped = $this->buildChangesFromRemote($remote);

        return app(DataOwnershipGuard::class)->allows($organization, DataDomain::Customers, LexofficePlugin::ID, new OwnershipClaim(
            kind: self::OWNERSHIP_KIND,
            key: $kind . ':' . $remote['id'],
            title: (string) ($mapped['name'] ?? $remote['id']),
            target: $kind === 'vendor' ? Supplier::class : Customer::class,
            payload: ['role' => $kind, 'contact' => $remote, 'policy' => $policy->value, 'create_missing' => $createMissingLocal, 'stage_unmatched' => $stageUnmatched],
            externalId: (string) $remote['id'],
            local: $record,
            subtitle: isset($mapped['email']) ? (string) $mapped['email'] : null,
        ));
    }

    /** @return list<string> */
    public function ownershipKinds(): array {
        return [self::OWNERSHIP_KIND];
    }

    /** „Einmalig übernehmen“: den gespeicherten Lexoffice-Kontakt wie im Abgleich verarbeiten. */
    public function replayOwnershipConflict(Organization $organization, IntegrationInboxItem $item): ?Model {
        $payload = (array) (($item->remote_snapshot ?? [])['payload'] ?? []);
        $remote = (array) ($payload['contact'] ?? []);
        if (empty($remote['id'])) {
            return null;
        }
        $kind = ($payload['role'] ?? null) === 'vendor' ? 'vendor' : 'customer';
        $this->resetCounters();
        $this->processKind(
            $kind,
            $organization,
            $remote,
            LexofficeMatchPolicy::tryFrom((string) ($payload['policy'] ?? '')) ?? LexofficeMatchPolicy::LexofficeWins,
            (bool) ($payload['create_missing'] ?? false),
            (bool) ($payload['stage_unmatched'] ?? false),
        );

        return ExternalReference::query()
            ->forPlugin($organization, LexofficePlugin::ID, LexofficePlugin::EXT_TYPE_CONTACT)
            ->forReferenceableType($kind === 'vendor' ? Supplier::class : Customer::class)
            ->forExternalId((string) $remote['id'])
            ->first()?->referenceable;
    }

    /**
     * Prüft, ob der lokale Datensatz bereits eine Lexoffice-Contact-Ref mit
     * einer ABWEICHENDEN external_id besitzt (Mehrdeutigkeit).
     */
    private function hasConflictingRef(Model $record, string $externalId): bool {
        return ExternalReference::query()
            ->forPlugin((int) $record->getAttribute('organization_id'), LexofficePlugin::ID, LexofficePlugin::EXT_TYPE_CONTACT)
            ->forReferenceable($record)
            ->where('external_id', '!=', $externalId)
            ->exists();
    }

    /**
     * Versucht über vat_id → email → company+postcode → name einen lokalen
     * Datensatz (Customer oder Supplier) zu finden.
     *
     * @param  class-string<Customer|Supplier>  $modelClass
     * @param  array<string, mixed>  $remote
     */
    private function findLocalMatch(string $modelClass, Organization $organization, array $remote): ?Model {
        $vatId = $this->extractVatId($remote);
        $email = $this->extractEmail($remote);
        $company = (string) data_get($remote, 'company.name', '');
        $personName = PersonNameHelper::join(['first_name' => data_get($remote, 'person.firstName'), 'last_name' => data_get($remote, 'person.lastName')]);
        $zip = (string) data_get($remote, 'addresses.billing.0.zip', '');

        // Ein Sammelkontakt (MVP-1109) ist nie das Gegenstück eines Lexoffice-Kontakts.
        $base = fn() => $modelClass::query()->where('organization_id', $organization->id)->where('is_collective', false);

        if ($vatId !== '') {
            $byVat = $base()->whereIdentifier('vat_id', $vatId)->first();
            if ($byVat instanceof Model) {
                return $byVat;
            }
        }

        if ($email !== '') {
            $byEmail = $base()->where('email', $email)->first();
            if ($byEmail instanceof Model) {
                return $byEmail;
            }
        }

        if ($company !== '' && $zip !== '') {
            $byCompany = $base()->where('company', $company)->where('address_zip', $zip)->first();
            if ($byCompany instanceof Model) {
                return $byCompany;
            }
        }

        // Schwache Heuristiken (Name allein) nur akzeptieren, wenn sie EINDEUTIG
        // sind. Bei mehreren Gleichnamigen nicht raten → die Inbox entscheidet.
        if ($company !== '') {
            $byCompany = $this->uniqueMatch($base()->where('company', $company));
            if ($byCompany instanceof Model) {
                return $byCompany;
            }
        }

        if ($personName !== '') {
            $byName = $this->uniqueMatch($base()->where('name', $personName));
            if ($byName instanceof Model) {
                return $byName;
            }
        }

        return null;
    }

    /**
     * Liefert den Treffer nur, wenn er eindeutig ist (genau ein Datensatz).
     * Null bei null oder mehr als einem Kandidaten — verhindert das Raten bei
     * mehrdeutigen Namens-Matches.
     *
     * @param  Builder<Customer>|Builder<Supplier>  $query
     */
    private function uniqueMatch(Builder $query): ?Model {
        $hits = $query->limit(2)->get();

        return $hits->count() === 1 ? $hits->first() : null;
    }

    /**
     * @param  'customer'|'vendor'  $kind
     * @param  array<string, mixed>  $remote
     */
    private function createFromRemote(string $kind, Organization $organization, array $remote): ?Model {
        $isCompany = ! empty(data_get($remote, 'company.name'));
        $name = $isCompany
            ? (string) data_get($remote, 'company.name')
            : PersonNameHelper::join(['first_name' => data_get($remote, 'person.firstName'), 'last_name' => data_get($remote, 'person.lastName')]);

        if ($name === '') {
            return null;
        }

        $attributes = [
            'organization_id' => $organization->id,
            'name' => $name,
            'company' => $isCompany ? $name : null,
            'vat_id' => $this->extractVatId($remote) ?: null,
            'tax_number' => $this->extractTaxNumber($remote) ?: null,
            'email' => $this->extractEmail($remote) ?: null,
            'phone' => (string) data_get($remote, 'phoneNumbers.business.0', '') ?: null,
            'mobile' => (string) data_get($remote, 'phoneNumbers.mobile.0', '') ?: null,
            'fax' => (string) data_get($remote, 'phoneNumbers.fax.0', '') ?: null,
            'comment' => (string) data_get($remote, 'note', '') ?: null,
            // F8/E6: Adresse geht ausschließlich über syncAddresses() nach
            // contact_addresses; die Inline-Spalten füllt die Projektion.
            'currency' => 'EUR',
        ];

        $contactNumber = $this->extractContactNumber($remote, $kind);
        if ($kind === 'vendor') {
            if ($contactNumber !== '') {
                $attributes['vendor_number'] = $contactNumber;
            }
            $supplier = Supplier::create($attributes);
            $this->syncAddresses($supplier, $remote);
            $this->syncContactPersons($supplier, $remote);

            return $supplier;
        }

        $attributes['billable'] = true;

        $customer = Customer::create($attributes);
        $this->syncAddresses($customer, $remote);
        $this->syncContactPersons($customer, $remote);

        return $customer;
    }

    /**
     * Wendet Remote-Felder gemäß Policy auf den lokalen Datensatz an.
     *
     * @param  array<string, mixed>  $remote
     */
    private function applyRemote(Model $record, array $remote, LexofficeMatchPolicy $policy, string $externalId): bool {
        // Die offizielle Lexoffice-Kontaktnummer ist nicht nutzergepflegt und
        // wird daher unabhängig von der Policy immer übernommen (Referenz:
        // external_number, Supplier zusätzlich vendor_number; MVP-1028).
        $changed = $this->applyContactNumber($record, $remote);

        if ($policy === LexofficeMatchPolicy::LocalWins || $policy === LexofficeMatchPolicy::ManualReview) {
            if ($changed) {
                $record->save();
            }
            $this->touchSnapshot($record, $remote, $externalId);

            // Nutzerdaten bleiben unberührt, aber die Kontaktnummer (Metadaten)
            // kann sich geändert haben — das ist ein echtes Update und wird gezählt.
            return $changed;
        }

        $changes = $this->buildChangesFromRemote($remote);
        if ($changes !== []) {
            $record->fill($changes);
            $changed = true;
        }
        if ($changed) {
            $record->save();
        }
        $this->syncAddresses($record, $remote);
        $this->syncContactPersons($record, $remote);
        $this->touchSnapshot($record, $remote, $externalId);

        return $changed;
    }

    /**
     * Übernimmt die Lexoffice-Kontaktnummer in das rollenpassende Feld.
     *
     * @param  array<string, mixed>  $remote
     */
    private function applyContactNumber(Model $record, array $remote): bool {
        $kind = $record instanceof Supplier ? 'vendor' : 'customer';
        $number = $this->extractContactNumber($remote, $kind);
        if ($number === '') {
            return false;
        }
        $changed = false;
        if ($record instanceof Supplier && (string) $record->vendor_number !== $number) {
            $record->vendor_number = $number;
            $changed = true;
        }

        // Vergibt Lexoffice die Nummer, ersetzt sie die Entwurfsnummer; eine
        // schon vergebene Nummer wird zum Inbox-Fall (MVP-1132).
        /** @var Customer|Supplier $record */
        $outcome = app(ContactNumberAdopter::class)->adopt($record, LexofficePlugin::ID, $number);

        return $changed || $outcome === ContactNumberOutcome::Adopted;
    }

    /**
     * Normalisiert leere Strings zu null — Pflicht für `encrypted`-Felder, da
     * Laravel einen leeren String zu entschlüsseln versucht und mit
     * "The payload is invalid." abbricht.
     */
    private function nullIfBlank(mixed $value): ?string {
        if ($value === null) {
            return null;
        }
        $value = (string) $value;

        return $value === '' ? null : $value;
    }

    /**
     * Spiegelt die Lexoffice-Adressen (billing/shipping) in contact_addresses.
     * Lexoffice liefert keine Adress-IDs; die Fremd-ID ist Art und Position
     * (`billing-0`). Eine lokal angelegte Anschrift ohne Fremd-ID derselben Art
     * übernimmt sie (die primäre die erste Rechnungsanschrift), statt dass eine
     * zweite entsteht (MVP-1702). Danach ist nur die erste Rechnungsanschrift
     * aus Lexoffice primär. Anschriften mit Lexoffice-Fremd-ID, die der Kontakt
     * nicht mehr führt, entfallen (MVP-1740) — nur wenn er sein `addresses`-Objekt
     * mitliefert: fehlt es, ist „keine“ von „nicht geliefert“ nicht zu unterscheiden.
     *
     * @param  array<string, mixed>  $remote
     */
    private function syncAddresses(Model $record, array $remote): void {
        if (! ($record instanceof Customer) && ! ($record instanceof Supplier)) {
            return;
        }
        $orgId = $record->getAttribute('organization_id');
        $kept = [];

        foreach ([ContactAddress::KIND_BILLING, ContactAddress::KIND_SHIPPING] as $kind) {
            $list = (array) data_get($remote, 'addresses.' . $kind, []);
            foreach (array_values($list) as $i => $addr) {
                if (! is_array($addr)) {
                    continue;
                }
                $externalId = $kind . '-' . $i;
                $kept[] = $externalId;
                $primary = $i === 0 && $kind === ContactAddress::KIND_BILLING;
                $address = $record->addresses()->where('kind', $kind)->where('external_id', $externalId)->first()
                    ?? $this->unlinkedAddress($record, $kind)
                    ?? $record->addresses()->make();
                if ($primary) {
                    // Erst die übrigen abwerten: das Speichern der ersten zieht die Projektion nach.
                    $record->addresses()->where('kind', '!=', ContactAddress::KIND_SHIPPING)->where('is_primary', true)
                        ->when($address->exists, static fn ($q) => $q->whereKeyNot($address->getKey()))
                        ->update(['is_primary' => false]);
                }
                $address->fill([
                    'organization_id' => $orgId,
                    'kind' => $kind,
                    'external_id' => $externalId,
                    // Verschlüsselte Felder NIE als leeren String speichern:
                    // '' lässt sich nicht entschlüsseln und sprengt sonst
                    // jeden späteren Lese-/Save-Zugriff (DecryptException).
                    'supplement' => $this->nullIfBlank($addr['supplement'] ?? null),
                    'street' => $this->nullIfBlank($addr['street'] ?? null),
                    'zip' => $this->nullIfBlank($addr['zip'] ?? null),
                    'city' => $this->nullIfBlank($addr['city'] ?? null),
                    'country_code' => LexofficeMapper::countryFromRemote($addr['countryCode'] ?? null),
                    'is_primary' => $primary,
                ])->save();
            }
        }

        if (is_array($remote['addresses'] ?? null)) {
            $this->dropRemovedAddresses($record, $kept);
        }
    }

    /**
     * Entfernt gespiegelte Anschriften, die Lexoffice nicht mehr führt; einzeln,
     * damit die Projektion folgt. Bleibt keine primäre Rechnungsanschrift, wird
     * die erste übrige es.
     *
     * @param  list<string>  $kept  in diesem Abgleich gespiegelte Fremd-IDs
     */
    private function dropRemovedAddresses(Customer|Supplier $record, array $kept): void {
        $removed = $record->addresses()->whereNotNull('external_id')->get()
            ->filter(static fn (ContactAddress $address): bool => preg_match('/^(billing|shipping)-\d+$/', (string) $address->external_id) === 1
                && ! in_array($address->external_id, $kept, true));
        if ($removed->isEmpty()) {
            return;
        }
        foreach ($removed as $address) {
            $address->delete();
        }

        $billing = $record->addresses()->where('kind', '!=', ContactAddress::KIND_SHIPPING);
        if (! (clone $billing)->where('is_primary', true)->exists()) {
            $next = $billing->orderBy('id')->first();
            $next?->forceFill(['is_primary' => true])->save();
        }
    }

    /**
     * Lokal angelegte Anschrift ohne Fremd-ID derselben Art, die primäre zuerst;
     * eine Rechnungsanschrift kann auch die Vorgabeart tragen.
     */
    private function unlinkedAddress(Customer|Supplier $record, string $kind): ?ContactAddress {
        return $record->addresses()->whereNull('external_id')
            ->when(
                $kind === ContactAddress::KIND_SHIPPING,
                static fn ($q) => $q->where('kind', ContactAddress::KIND_SHIPPING),
                static fn ($q) => $q->where('kind', '!=', ContactAddress::KIND_SHIPPING),
            )
            ->orderByDesc('is_primary')->orderBy('id')->first();
    }

    /**
     * Übernimmt die Lexoffice-Ansprechpartner: die Liste einer Firma nach
     * contact_persons, dazu den Hauptansprechpartner (primär, sonst der erste;
     * bei einem Privatkontakt die Person selbst), solange er lokal leer ist.
     *
     * @param  array<string, mixed>  $remote
     */
    private function syncContactPersons(Model $record, array $remote): void {
        if (! ($record instanceof Customer) && ! ($record instanceof Supplier)) {
            return;
        }
        $changed = false;
        $list = LexofficeMapper::contactPersonsFromRemote($remote);
        if ($list !== []) {
            $record->contact_persons = $list;
            $changed = true;
        }
        if (ContactPersons::adoptPrimary($record, LexofficeMapper::personFromRemote($remote))) {
            $changed = true;
        }
        if ($changed) {
            $record->save();
        }
    }

    /**
     * @param  array<string, mixed>  $remote
     */
    /**
     * Lexoffice zählt `version` bei jeder Änderung hoch; gleicher Stand wie im Schnappschuss = nichts zu tun.
     *
     * @param  array<string, mixed>  $remote
     */
    private function unchangedSince(ExternalReference $reference, array $remote): bool {
        $known = $reference->payload['version'] ?? null;

        return $known !== null && isset($remote['version']) && (int) $known === (int) $remote['version'] && $reference->synced_at !== null;
    }

    /** @param  array<string, mixed>  $remote */
    private function touchSnapshot(Model $record, array $remote, string $externalId): void {
        ExternalReference::query()
            ->forPlugin((int) $record->getAttribute('organization_id'), LexofficePlugin::ID, LexofficePlugin::EXT_TYPE_CONTACT)
            ->forReferenceableType($record::class)
            ->forExternalId($externalId)
            ->update([
                'external_number' => $this->extractContactNumber($remote, $record instanceof Supplier ? 'vendor' : 'customer') ?: null,
                'payload' => $remote,
                'synced_at' => now(),
            ]);
    }

    /**
     * @param  array<string, mixed>  $remote
     */
    private function hasConflict(Model $record, array $remote): bool {
        return $this->diffFields($record, $remote) !== [];
    }

    /**
     * Liste der Felder, in denen sich lokaler Datensatz und Remote-Snapshot unterscheiden.
     *
     * @param  array<string, mixed>  $remote
     * @return list<string>
     */
    private function diffFields(Model $record, array $remote): array {
        $remoteVals = $this->buildChangesFromRemote($remote);
        $diff = [];
        foreach ($remoteVals as $field => $value) {
            $local = (string) ($record->getAttribute($field) ?? '');
            // Lexoffice liefert die Adresse in eigener Schreibweise; Groß/klein ist kein Konflikt.
            $same = $field === 'email' ? EmailHelper::equals($local, (string) $value) : $local === (string) $value;
            if (! $same) {
                $diff[] = $field;
            }
        }

        return $diff;
    }

    /**
     * @param  array<string, mixed>  $remote
     */
    private function recordConflict(Model $record, array $remote, string $externalId, Organization $organization): void {
        $diff = $this->diffFields($record, $remote);
        if ($diff === []) {
            return;
        }

        $mapped = $this->buildChangesFromRemote($remote);
        $this->upsertInboxItem(
            $organization,
            $record->getMorphClass(),
            $externalId,
            IntegrationInboxItem::CASE_CONFLICT,
            $remote,
            $mapped,
            $record,
            $record->only(array_keys($mapped)),
            $diff,
        );
    }

    /**
     * Schreibt ein unmatched-Inbox-Item: ein Remote-Kontakt ohne lokales
     * Pendant. Statt ihn zu verwerfen, wird er zur manuellen Zuordnung
     * (Zusammenführung) oder Neuanlage in die Inbox gestellt.
     *
     * @param  array<string, mixed>  $remote
     */
    private function recordUnmatched(Organization $organization, string $morphClass, string $externalId, array $remote): void {
        $this->upsertInboxItem(
            $organization,
            $morphClass,
            $externalId,
            IntegrationInboxItem::CASE_UNMATCHED,
            $remote,
            $this->buildChangesFromRemote($remote),
        );
    }

    /**
     * Schließt ein zuvor gestagtes, noch offenes Unmatched-Inbox-Item, sobald
     * der Remote-Kontakt einem lokalen Datensatz zugeordnet (oder daraus
     * angelegt) wurde — verhindert Karteileichen beim späteren Pull.
     */
    private function resolveUnmatchedInbox(Organization $organization, string $morphClass, string $externalId, Model $target): void {
        $dedupeKey = LexofficePlugin::EXT_TYPE_CONTACT . ':' . $externalId . ':' . class_basename($morphClass);

        IntegrationInboxItem::query()
            ->where('organization_id', $organization->id)
            ->where('plugin_id', LexofficePlugin::ID)
            ->where('dedupe_key', $dedupeKey)
            ->where('case_type', IntegrationInboxItem::CASE_UNMATCHED)
            ->where('status', IntegrationInboxStatus::Open)
            ->update([
                'status' => IntegrationInboxStatus::ResolvedLinked,
                'referenceable_type' => $target->getMorphClass(),
                'referenceable_id' => $target->getKey(),
                'resolved_to_type' => $target->getMorphClass(),
                'resolved_to_id' => $target->getKey(),
                'resolved_at' => now(),
            ]);
    }

    /**
     * Schreibt ein ambiguous-Inbox-Item: mehrere Remote-Kontakte zeigen auf
     * denselben lokalen Datensatz (zuvor still gezählt).
     *
     * @param  array<string, mixed>  $remote
     */
    private function recordAmbiguous(Organization $organization, string $morphClass, string $externalId, array $remote, Model $candidate): void {
        $this->upsertInboxItem(
            $organization,
            $morphClass,
            $externalId,
            IntegrationInboxItem::CASE_AMBIGUOUS,
            $remote,
            $this->buildChangesFromRemote($remote),
            $candidate,
        );
    }

    /**
     * Idempotentes Schreiben eines Lexoffice-Eintrags in die universelle
     * Zuordnungs-Inbox. Bereits aufgelöste/verworfene Items werden nicht
     * reaktiviert (nur Snapshots aktualisiert).
     *
     * @param  array<string, mixed>  $remote
     * @param  array<string, mixed>  $mapped
     * @param  array<string, mixed>|null  $localSnapshot
     * @param  list<string>  $diffFields
     */
    private function upsertInboxItem(
        Organization $organization,
        string $morphClass,
        string $externalId,
        string $caseType,
        array $remote,
        array $mapped,
        ?Model $referenceable = null,
        ?array $localSnapshot = null,
        array $diffFields = [],
    ): void {
        $dedupeKey = LexofficePlugin::EXT_TYPE_CONTACT . ':' . $externalId . ':' . class_basename($morphClass);
        $title = (string) ($mapped['name'] ?? $mapped['company'] ?? $externalId);
        $subtitle = (string) ($mapped['email'] ?? $mapped['vat_id'] ?? '');

        // $values (2. Arg) greifen nur bei Neuanlage — ein bereits vorhandenes
        // Item behält seinen Status (wird nicht reaktiviert).
        /** @var IntegrationInboxItem $item */
        $item = IntegrationInboxItem::query()->firstOrNew(
            [
                'organization_id' => $organization->id,
                'plugin_id' => LexofficePlugin::ID,
                'dedupe_key' => $dedupeKey,
            ],
            ['status' => IntegrationInboxStatus::Open],
        );
        $item->fill([
            'source' => 'api',
            'target_type' => $morphClass,
            'external_type' => LexofficePlugin::EXT_TYPE_CONTACT,
            'external_id' => $externalId,
            'case_type' => $caseType,
            'referenceable_type' => $referenceable?->getMorphClass(),
            'referenceable_id' => $referenceable?->getKey(),
            'remote_snapshot' => $remote,
            'mapped_snapshot' => $mapped,
            'local_snapshot' => $localSnapshot,
            'diff_fields' => $diffFields !== [] ? $diffFields : null,
            'display_title' => $title,
            'display_subtitle' => $subtitle !== '' ? $subtitle : null,
        ]);
        $item->save();
    }

    /**
     * Übersetzt das Remote-JSON in das workDiary-Customer-Schema.
     *
     * @param  array<string, mixed>  $remote
     * @return array<string, mixed>
     */
    private function buildChangesFromRemote(array $remote): array {
        $isCompany = ! empty(data_get($remote, 'company.name'));
        $name = $isCompany
            ? (string) data_get($remote, 'company.name')
            : PersonNameHelper::join(['first_name' => data_get($remote, 'person.firstName'), 'last_name' => data_get($remote, 'person.lastName')]);

        $out = array_filter([
            'name' => $name !== '' ? $name : null,
            'company' => $isCompany ? (string) data_get($remote, 'company.name') : null,
            'vat_id' => $this->extractVatId($remote) ?: null,
            'tax_number' => $this->extractTaxNumber($remote) ?: null,
            'email' => $this->extractEmail($remote) ?: null,
            'phone' => (string) data_get($remote, 'phoneNumbers.business.0', '') ?: null,
            'mobile' => (string) data_get($remote, 'phoneNumbers.mobile.0', '') ?: null,
            'fax' => (string) data_get($remote, 'phoneNumbers.fax.0', '') ?: null,
            'comment' => (string) data_get($remote, 'note', '') ?: null,
            // F8/E6: Adresse nur noch über syncAddresses() → Projektion.
        ], static fn($v) => $v !== null);

        return $out;
    }

    /**
     * @param  array<string, mixed>  $remote
     */
    private function extractVatId(array $remote): string {
        // NUR die USt-IdNr. — kein Fallback auf company.taxNumber, sonst
        // landet eine Steuernummer im vat_id-Feld (Fehl-Beschriftung) und
        // verschmutzt obendrein den vat_id-Match in findLocalMatch().
        $value = trim((string) data_get($remote, 'company.vatRegistrationId', ''));

        // Auch das Feld selbst ist drüben oft fehlbeschriftet (Steuernummer in
        // der USt-IdNr.). Ein solcher Wert wird nicht übernommen: bei der
        // Aktualisierung fällt er aus den Änderungen (Bestand bleibt), bei der
        // Neuanlage bleibt das Feld leer. Sichtbar wird er über den
        // Stammdaten-Hinweis am Kontakt; der Rohwert bleibt im
        // `remote_snapshot` der Inbox-Fälle nachvollziehbar.
        return $value !== '' && VatNumber::tryFrom($value) === null ? '' : $value;
    }

    /**
     * Steuernummer (getrennt von der USt-IdNr.).
     *
     * @param  array<string, mixed>  $remote
     */
    private function extractTaxNumber(array $remote): string {
        return (string) data_get($remote, 'company.taxNumber', '');
    }

    /**
     * Offizielle Lexoffice-Kontaktnummer für die gerade verarbeitete Rolle.
     * Bei Doppel-Rollen (customer + vendor) haben beide i. d. R. eigene
     * Nummern — daher rollenbewusst: zuerst die passende Rolle, erst dann
     * (als Notnagel) die andere.
     *
     * @param  array<string, mixed>  $remote
     * @param  'customer'|'vendor'  $kind
     */
    private function extractContactNumber(array $remote, string $kind): string {
        $primary = $kind === 'vendor' ? 'vendor' : 'customer';
        $secondary = $kind === 'vendor' ? 'customer' : 'vendor';

        $number = (string) data_get($remote, 'roles.' . $primary . '.number', '');
        if ($number !== '') {
            return $number;
        }

        return (string) data_get($remote, 'roles.' . $secondary . '.number', '');
    }

    /**
     * @param  array<string, mixed>  $remote
     */
    private function extractEmail(array $remote): string {
        $mails = (array) data_get($remote, 'emailAddresses.business', []);

        return (string) ($mails[0] ?? data_get($remote, 'emailAddresses.private.0', ''));
    }

    /**
     * Inkrementiert den passenden Zähler je nach Rolle.
     */
    private function bump(string $kind, string $metric): void {
        if ($metric === 'ambiguous') {
            $this->counters['ambiguous']++;

            return;
        }
        $key = $kind === 'vendor' ? 'supplier_' . $metric : $metric;
        $this->counters[$key] = ($this->counters[$key] ?? 0) + 1;
    }
}
