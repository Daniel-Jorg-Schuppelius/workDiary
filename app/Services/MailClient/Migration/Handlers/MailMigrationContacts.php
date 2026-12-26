<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMigrationContacts.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Migration\Handlers;

use App\Enums\MailClient\MailMigrationKind;
use App\Models\Contacts\AddressBookContact;
use App\Models\MailClient\{MailMigrationItem, MailMigrationRun};
use App\Models\Platform\User;
use App\Services\Contacts\AddressBook\AddressBook;
use App\Services\Contacts\AddressBook\Transfer\AddressBookImport;
use App\Services\MailClient\Migration\Contracts\MailMigrationHandler;
use App\Services\MailClient\Migration\Dto\{MailMigrationEntry, MailMigrationOutcome};
use App\Services\MailClient\Migration\{MailMigrationOrigin, MailMigrationUpload};
use CommonToolkit\Helper\Data\CryptoHelper;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;

/**
 * Kontakte aus vCard oder CSV ins eigene Adressbuch, mit Lesen, Befund und
 * Dublettenregeln des Adressbuch-Imports (MVP-2086). Dubletten im eigenen oder
 * gemeinsamen Adressbuch werden nicht übernommen — zusammenführen bleibt dort.
 */
final class MailMigrationContacts implements MailMigrationHandler {
    public function __construct(
        private readonly AddressBookImport $import,
        private readonly AddressBook $book,
        private readonly MailMigrationOrigin $origin,
    ) {}

    public function read(User $owner, MailMigrationRun $run, UploadedFile $file): array {
        if (! Gate::forUser($owner)->allows('create', AddressBookContact::class)) {
            throw MailMigrationUpload::reject('forbidden');
        }
        $entries = [];
        foreach ($this->import->preview($owner, (int) $run->organization_id, $this->import->read($file)) as $row) {
            $data = $row['data'];
            $preview = ['data' => $data, 'match' => $row['match']['name'] ?? null];
            $identity = (string) CryptoHelper::hash('contact|' . implode('|', array_map('strval', $data)));
            $entries[] = match ($row['status']) {
                AddressBookImport::NEW => new MailMigrationEntry($preview, $identity),
                AddressBookImport::INVALID => MailMigrationEntry::failed($preview, 'invalid'),
                default => MailMigrationEntry::duplicate($preview + ['duplicate_of' => $row['status']], $identity),
            };
        }

        return $entries;
    }

    public function import(User $owner, MailMigrationRun $run, MailMigrationItem $item): MailMigrationOutcome {
        if (! Gate::forUser($owner)->allows('create', AddressBookContact::class)) {
            return MailMigrationOutcome::failed('forbidden');
        }
        $data = $item->detail('data');
        $organizationId = (int) $run->organization_id;
        $row = $this->import->preview($owner, $organizationId, [is_array($data) ? $data : []])[0] ?? null;
        if ($row === null || $row['status'] === AddressBookImport::INVALID) {
            return MailMigrationOutcome::failed('invalid');
        }
        if ($row['status'] !== AddressBookImport::NEW) {
            return MailMigrationOutcome::duplicate();
        }
        $contact = $this->book->create($owner, $organizationId, $row['data']);
        $this->origin->record($owner, MailMigrationKind::Contacts, $item, $contact);

        return MailMigrationOutcome::done($contact);
    }
}
