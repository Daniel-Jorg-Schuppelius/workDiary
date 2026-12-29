<?php
/*
 * Created on   : Tue Dec 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SendHelpCustomerPushService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\SendHelp\Services;

use App\Models\Customer\Customer;
use App\Models\Platform\Organization;
use App\Plugins\SendHelp\Api\SendHelpClientFactory;
use App\Services\Stammdaten\ContactPersons;
use App\Support\ErrorText;
use RuntimeException;

/**
 * workDiary führt die Kundenstammdaten, SendHelp bekommt sie. Übertragen wird
 * nur an Kunden, die es in SendHelp schon gibt und die hier einem Kunden
 * zugeordnet sind — neue legt der Lauf dort nicht an, denn die wenigsten
 * Kunden sind Supportkunden.
 *
 * Zugeordnet ist ein Kunde über eine gebuchte Zeit, über die Kennung, die ein
 * früherer Lauf in SendHelp hinterlegt hat, oder — einmalig — über denselben
 * Namen, wenn er hier genau einmal vorkommt.
 *
 * Ein Feld, das hier leer ist, löscht dort nichts: SendHelp behält seinen Wert.
 * Dasselbe gilt für die weiteren Ansprechpartner: Sie gehen als Liste mit,
 * sobald es hier welche gibt und SendHelp sie über die Schnittstelle nennt
 * (ältere Fassungen tun das nicht). Wofür jemand zuständig ist, pflegt man
 * dort; SendHelp behält es je Namen.
 */
class SendHelpCustomerPushService {
    /** Felder, die SendHelp von hier bekommt. `projekt` bleibt, wie es dort steht. */
    private const array PUSHED = ['name', 'fremdId', 'ansprechpartner', 'telefon', 'mail', 'anschrift'];

    /** Mehr weitere Ansprechpartner je Kunde nimmt SendHelp nicht an. */
    private const int MAX_PERSONS = 30;

    /** Längen, die SendHelp je Feld annimmt. */
    private const array PERSON_LENGTHS = ['name' => 200, 'telefon' => 50, 'mail' => 254];

    public function __construct(private readonly SendHelpImportService $import) {}

    /**
     * @return array{pushed: int, unchanged: int, unlinked: int, failed: int, error?: string}
     */
    public function push(Organization $organization): array {
        $result = ['pushed' => 0, 'unchanged' => 0, 'unlinked' => 0, 'failed' => 0];

        $client = app(SendHelpClientFactory::class)->for((int) $organization->id);
        if (! $client->isConfigured()) {
            return $result;
        }

        try {
            $remote = $client->getCustomers();
        } catch (RuntimeException $e) {
            return $result + ['error' => ErrorText::for($e)];
        }

        foreach ($remote as $row) {
            if (! is_numeric($row['id'] ?? null)) {
                continue;
            }
            $remoteId = (int) $row['id'];
            $customer = $this->customerFor($organization, $remoteId, $row);
            if ($customer === null) {
                $result['unlinked']++;

                continue;
            }

            $data = $this->dataOf($customer, $row);
            if ($this->same($data, $row)) {
                $result['unchanged']++;

                continue;
            }

            try {
                $client->updateCustomer($remoteId, $data);
                $result['pushed']++;
            } catch (RuntimeException $e) {
                // Etwa ein Name, den SendHelp schon bei einem anderen Kunden führt: Die übrigen laufen weiter.
                $result['failed']++;
                $result['error'] ??= $customer->name . ': ' . ErrorText::for($e);
            }
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function customerFor(Organization $organization, int $remoteId, array $row): ?Customer {
        $linked = $this->import->linkedCustomer($organization, $remoteId);
        if ($linked !== null) {
            return $linked;
        }

        $customer = $this->byForeignId($organization, $row['fremdId'] ?? null) ?? $this->byUniqueName($organization, $row['name'] ?? null);
        if ($customer !== null) {
            $this->import->linkCustomer($organization, $remoteId, $customer);
        }

        return $customer;
    }

    /** Die Kennung hat ein früherer Lauf in SendHelp hinterlegt (etwa vor einer Neuinstallation hier). */
    private function byForeignId(Organization $organization, mixed $foreignId): ?Customer {
        if (! is_string($foreignId) || ! ctype_digit($foreignId)) {
            return null;
        }

        return Customer::query()->withoutGlobalScopes()->where('organization_id', $organization->id)->whereKey((int) $foreignId)->first();
    }

    /** Gleicher Name reicht nur, wenn er hier eindeutig ist — sonst bekäme womöglich der falsche Kunde die Zeiten. */
    private function byUniqueName(Organization $organization, mixed $name): ?Customer {
        $name = is_string($name) ? mb_strtolower(trim($name)) : '';
        if ($name === '') {
            return null;
        }

        $matches = Customer::query()->withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->whereNull('archived_at')
            ->where(function ($q) use ($name): void {
                $q->whereRaw('LOWER(name) = ?', [$name])->orWhereRaw('LOWER(company) = ?', [$name]);
            })
            ->limit(2)
            ->get();

        return $matches->count() === 1 ? $matches->first() : null;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{name: string, fremdId: string, ansprechpartner: ?string, telefon: ?string, mail: ?string, anschrift: ?string, projekt: ?string, personen?: list<array{name: string, telefon: ?string, mail: ?string}>}
     */
    private function dataOf(Customer $customer, array $row): array {
        $persons = $this->personsOf($customer);

        return [
            'name' => trim((string) $customer->name),
            'fremdId' => (string) $customer->getKey(),
            // Hier leer heißt „hier nicht gepflegt“: Dann geht der Wert von dort unverändert zurück.
            'ansprechpartner' => self::text($customer->contact_name) ?? self::text($row['ansprechpartner'] ?? null),
            'telefon' => self::text($customer->phone) ?? self::text($customer->mobile) ?? self::text($row['telefon'] ?? null),
            'mail' => self::text($customer->email) ?? self::text($row['mail'] ?? null),
            'anschrift' => self::text(implode("\n", $customer->postalAddressLines())) ?? self::text($row['anschrift'] ?? null),
            // Das Projekt pflegt man in SendHelp selbst; ohne es mitzuschicken, würde es dort geleert.
            'projekt' => self::text($row['projekt'] ?? null),
            // Nur wenn es hier welche gibt und SendHelp die Liste schon kennt: Eine ältere Fassung überginge sie, und jeder Lauf schickte sie erneut.
            ...($persons !== [] && is_array($row['personen'] ?? null) ? ['personen' => $persons] : []),
        ];
    }

    /**
     * Die weiteren Ansprechpartner — ohne den ersten, der schon in den Stammdaten steht.
     *
     * @return list<array{name: string, telefon: ?string, mail: ?string}>
     */
    private function personsOf(Customer $customer): array {
        $persons = [];
        foreach (ContactPersons::normalizeAll($customer->contact_persons ?? []) as $entry) {
            $name = self::text($entry['name']) ?? self::text($entry['email']) ?? self::text($entry['phone']);
            if ($name === null || $entry['primary'] || $name === self::text($customer->contact_name)) {
                continue;
            }
            $phone = self::text($entry['phone']);
            $mail = self::text($entry['email']);
            $persons[] = [
                'name' => mb_substr($name, 0, self::PERSON_LENGTHS['name']),
                // Was nicht hineinpasst, bleibt weg, statt den ganzen Kunden scheitern zu lassen.
                'telefon' => $phone !== null && mb_strlen($phone) <= self::PERSON_LENGTHS['telefon'] ? $phone : null,
                'mail' => $mail !== null && mb_strlen($mail) <= self::PERSON_LENGTHS['mail'] ? $mail : null,
            ];
        }
        usort($persons, static fn (array $a, array $b): int => strcmp(self::personKey($a), self::personKey($b)));

        return array_slice($persons, 0, self::MAX_PERSONS);
    }

    /** @param array<string, mixed> $person */
    private static function personKey(array $person): string {
        return mb_strtolower(self::normal($person['name'] ?? null)) . '|' . self::normal($person['telefon'] ?? null) . '|' . mb_strtolower(self::normal($person['mail'] ?? null));
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $row
     */
    private function same(array $data, array $row): bool {
        foreach (self::PUSHED as $field) {
            // SendHelp liefert Zeilenumbrüche, wie es sie bekam; verglichen wird ohne Rücksicht auf deren Schreibweise.
            if (self::normal($data[$field] ?? null) !== self::normal($row[$field] ?? null)) {
                return false;
            }
        }
        if (! isset($data['personen'])) {
            return true;
        }

        // Reihenfolge und Aufgabe zählen nicht: Die Aufgabe gehört SendHelp, geordnet wird dort nach Namen.
        $remote = array_map(self::personKey(...), array_filter((array) ($row['personen'] ?? []), 'is_array'));
        $local = array_map(self::personKey(...), $data['personen']);
        sort($remote);
        sort($local);

        return $remote === $local;
    }

    private static function normal(mixed $value): string {
        return is_string($value) ? trim(str_replace(["\r\n", "\r"], "\n", $value)) : '';
    }

    private static function text(mixed $value): ?string {
        $text = is_string($value) ? trim($value) : '';

        return $text === '' ? null : $text;
    }
}
