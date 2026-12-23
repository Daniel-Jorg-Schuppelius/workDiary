<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AddressBookImport.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Contacts\AddressBook\Transfer;

use App\Http\Requests\Contacts\SaveAddressBookContactRequest;
use App\Models\Contacts\AddressBookContact;
use App\Models\Platform\User;
use App\Services\Contacts\AddressBook\AddressBook;
use App\Support\SqidEncoder;
use CommonToolkit\Helper\Data\PersonNameHelper;
use CommonToolkit\Helper\FileSystem\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Import ins persönliche Adressbuch (MVP-2086) in zwei Schritten: die
 * Vorschau zeigt jede Zeile mit Befund, die Person entscheidet bei Dubletten;
 * erst die Bestätigung schreibt. Zwischen beiden liegt kein Speicher — die
 * Vorschau trägt die Zeilen im Formular, die Bestätigung prüft alles neu und
 * überspringt Zeilen, deren Befund sich seither geändert hat.
 */
final class AddressBookImport {
    public const int MAX_ROWS = 500;

    public const string NEW = 'new';

    public const string DUPLICATE_PERSONAL = 'duplicate_personal';

    public const string DUPLICATE_SHARED = 'duplicate_shared';

    public const string DUPLICATE_FILE = 'duplicate_file';

    public const string INVALID = 'invalid';

    public const string SKIP = 'skip';

    public const string UPDATE = 'update';

    public const string CREATE = 'create';

    /** Wählbare Entscheidungen je Befund; die erste ist die Vorgabe. */
    public const array DECISIONS = [
        self::DUPLICATE_PERSONAL => [self::SKIP, self::UPDATE, self::CREATE],
        self::DUPLICATE_SHARED => [self::SKIP, self::CREATE],
    ];

    /** Felder einer Importzeile; alles andere verwirft die Vorschau. */
    public const array FIELDS = [
        'contact_salutation', 'contact_title', 'contact_first_name', 'contact_middle_names', 'contact_last_name', 'contact_name',
        'company', 'job_title', 'email', 'phone', 'mobile', 'note',
        'address_street', 'address_zip', 'address_city', 'country',
    ];

    public function __construct(
        private readonly AddressBook $book,
        private readonly VCardContacts $vcards,
        private readonly CsvContacts $csv,
    ) {}

    /**
     * @return list<array<string, string|null>>
     *
     * @throws ValidationException
     */
    public function read(UploadedFile $file): array {
        $path = (string) $file->getRealPath();
        try {
            $raw = File::read($path);
            $rows = VCardContacts::looksLikeVCard($raw) ? $this->vcards->parse($raw, self::MAX_ROWS) : $this->csv->parse($path, self::MAX_ROWS);
        } catch (Throwable) {
            throw ValidationException::withMessages(['file' => (string) __('address_book.import.unreadable')]);
        }
        if ($rows === []) {
            throw ValidationException::withMessages(['file' => (string) __('address_book.import.empty')]);
        }
        if (count($rows) > self::MAX_ROWS) {
            throw ValidationException::withMessages(['file' => (string) __('address_book.import.too_many', ['max' => self::MAX_ROWS])]);
        }

        return array_map(self::clean(...), $rows);
    }

    /**
     * Befund je Zeile gegen das eigene und das gemeinsame Adressbuch.
     *
     * @param  array<int, mixed>  $rows  Importzeilen; aus dem Formular der Vorschau ungeprüft
     * @return list<array{data: array<string, string|null>, status: string, errors: list<string>, match: array{id: string, name: string, email: string|null, version: int}|null}>
     */
    public function preview(User $user, int $organizationId, array $rows): array {
        $seen = [];
        $result = [];
        foreach (array_slice(array_values($rows), 0, self::MAX_ROWS) as $row) {
            $data = self::clean(is_array($row) ? $row : []);
            $errors = $this->errors($data);
            $status = self::INVALID;
            $match = null;
            if ($errors === []) {
                $key = self::identity($data);
                $personal = $this->book->duplicatesIn(AddressBookContact::query()->where('organization_id', $organizationId)->personalOf($user), $data['email'], $this->name($data), $data['company']);
                $shared = $personal === [] ? $this->book->duplicatesIn(AddressBookContact::query()->where('organization_id', $organizationId)->shared(), $data['email'], $this->name($data), $data['company']) : [];
                [$status, $hit] = match (true) {
                    isset($seen[$key]) => [self::DUPLICATE_FILE, null],
                    $personal !== [] => [self::DUPLICATE_PERSONAL, $personal[0]],
                    $shared !== [] => [self::DUPLICATE_SHARED, $shared[0]],
                    default => [self::NEW, null],
                };
                $seen[$key] = true;
                $match = $hit !== null ? ['id' => $hit->sqid, 'name' => $hit->displayName(), 'email' => $hit->email, 'version' => $hit->version] : null;
            }
            $result[] = ['data' => $data, 'status' => $status, 'errors' => $errors, 'match' => $match];
        }

        return $result;
    }

    /**
     * Schreibt nach den Entscheidungen. Eine Zeile, deren Befund oder Treffer
     * seit der Vorschau anders ist, wird übersprungen und gezählt.
     *
     * @param  array<int, mixed>  $previewed  Zeilen der Vorschau (data, status, match), aus dem Formular
     * @param  array<int|string, mixed>  $decisions  Zeilennummer → Entscheidung
     * @return array{created: int, updated: int, skipped: int, changed: int, invalid: int}
     */
    public function commit(User $user, int $organizationId, array $previewed, array $decisions): array {
        $counts = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'changed' => 0, 'invalid' => 0];
        $rows = array_map(static fn (mixed $row): array => is_array($row) && is_array($row['data'] ?? null) ? $row['data'] : [], array_values($previewed));

        DB::transaction(function () use ($user, $organizationId, $previewed, $decisions, $rows, &$counts): void {
            foreach ($this->preview($user, $organizationId, $rows) as $index => $current) {
                $before = is_array($previewed[$index] ?? null) ? $previewed[$index] : [];
                if ($current['status'] === self::INVALID) {
                    $counts['invalid']++;

                    continue;
                }
                if (($before['status'] ?? null) !== $current['status'] || self::matchKey($before['match'] ?? null) !== self::matchKey($current['match'])) {
                    $counts['changed']++;

                    continue;
                }

                $choices = self::DECISIONS[$current['status']] ?? null;
                $decision = $choices === null ? self::CREATE : (in_array($decisions[$index] ?? null, $choices, true) ? $decisions[$index] : $choices[0]);
                if ($current['status'] === self::DUPLICATE_FILE || $decision === self::SKIP) {
                    $counts['skipped']++;

                    continue;
                }
                if ($decision === self::UPDATE && $current['match'] !== null) {
                    $target = AddressBookContact::query()->personalOf($user)->whereKey(app(SqidEncoder::class)->decode(AddressBookContact::class, $current['match']['id']))->firstOrFail();
                    $this->book->update($user, $target, array_filter($current['data'], static fn (?string $v): bool => $v !== null), $current['match']['version']);
                    $counts['updated']++;

                    continue;
                }
                $this->book->create($user, $organizationId, $current['data']);
                $counts['created']++;
            }
        });

        return $counts;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, string|null>
     */
    private static function clean(array $row): array {
        $data = [];
        foreach (self::FIELDS as $field) {
            $value = $row[$field] ?? null;
            $value = is_scalar($value) ? trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', ' ', (string) $value)) : '';
            $data[$field] = $value !== '' ? $value : null;
        }
        $data['email'] = AddressBook::normalizeEmail($data['email']);

        return $data;
    }

    /**
     * @param  array<string, string|null>  $data
     * @return list<string>
     */
    private function errors(array $data): array {
        if (($data['contact_first_name'] ?? $data['contact_last_name'] ?? $data['contact_name'] ?? $data['company'] ?? $data['email']) === null) {
            return [(string) __('address_book.validation.identity_required')];
        }
        // Ein Gesamtname zerfällt beim Speichern in Teile; länger als ein Teil darf er nicht sein.
        $validator = Validator::make($data, SaveAddressBookContactRequest::fieldRules() + ['contact_name' => ['nullable', 'string', 'max:128']]);

        return array_values(array_map('strval', $validator->errors()->all()));
    }

    /**
     * Name so, wie das Modell ihn aus den Teilen bildet.
     *
     * @param  array<string, string|null>  $data
     */
    private function name(array $data): ?string {
        $joined = PersonNameHelper::join([
            'title' => $data['contact_title'],
            'first_name' => $data['contact_first_name'],
            'middle_names' => $data['contact_middle_names'],
            'last_name' => $data['contact_last_name'],
        ]);

        return $joined !== '' ? $joined : $data['contact_name'];
    }

    /** @param  array<string, string|null>  $data */
    private static function identity(array $data): string {
        if ($data['email'] !== null) {
            return 'e:' . $data['email'];
        }
        $parts = array_filter([$data['contact_first_name'], $data['contact_last_name'], $data['contact_name'], $data['company']]);

        return 'n:' . mb_strtolower(implode('|', $parts));
    }

    private static function matchKey(mixed $match): ?string {
        return is_array($match) ? (string) ($match['id'] ?? '') . '@' . (string) ($match['version'] ?? '') : null;
    }
}
