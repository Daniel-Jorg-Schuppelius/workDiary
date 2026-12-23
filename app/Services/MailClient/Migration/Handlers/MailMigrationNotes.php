<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMigrationNotes.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Migration\Handlers;

use App\Enums\MailClient\MailMigrationKind;
use App\Models\MailClient\MailMigrationRun;
use App\Models\Platform\User;
use App\Services\Communication\CommunicationNoteService;
use App\Services\MailClient\Migration\Dto\MailMigrationEntry;
use App\Services\MailClient\Migration\{MailMigrationOrigin, MailMigrationUpload};
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Http\UploadedFile;

/**
 * Notizen als private Notizen: eine Textdatei je Notiz (erste Zeile = Titel),
 * mehrere als ZIP, oder eine CSV-Ausfuhr mit Titel und Text.
 */
final class MailMigrationNotes extends PrivateNoteMigration {
    private const array COLUMNS = [
        'title' => ['betreff', 'subject', 'titel', 'title'],
        'body' => ['notiz', 'note', 'notizen', 'notes', 'text', 'inhalt', 'body', 'note body'],
        'date' => ['geändert', 'modified', 'erstellt', 'created', 'datum', 'date'],
    ];

    /** Eine Notiz als Datei — größer ist sie keine Notiz mehr. */
    private const int MAX_TEXT_BYTES = 1024 * 1024;

    public function __construct(
        CommunicationNoteService $notes,
        MailMigrationOrigin $origin,
        private readonly MailMigrationUpload $upload,
    ) {
        parent::__construct($notes, $origin);
    }

    protected function kind(): MailMigrationKind {
        return MailMigrationKind::Notes;
    }

    public function read(User $owner, MailMigrationRun $run, UploadedFile $file): array {
        $this->assertAllowed($owner);
        $entries = [];
        $seen = [];
        if (strtolower($file->getClientOriginalExtension()) === 'csv') {
            $table = MigrationCsv::read((string) $file->getRealPath(), self::COLUMNS, MailMigrationUpload::MAX_ENTRIES);
            foreach ($table['rows'] as $row) {
                $entries[] = $this->entry($owner, $run, [
                    'title' => $row['title'] ?? null,
                    'body' => $row['body'] ?? null,
                    'date' => MigrationCsv::day($row['date'] ?? null, $table['english']),
                ], $seen);
            }

            return $entries;
        }

        foreach ($this->upload->entries($file, ['txt'], self::MAX_TEXT_BYTES) as $entry) {
            if ($entry['bytes'] === null) {
                $entries[] = MailMigrationEntry::failed(['title' => $entry['name']], 'too_large');

                continue;
            }
            $text = StringHelper::repairInvalidUtf8((string) preg_replace('/^\xEF\xBB\xBF/', '', $entry['bytes']));
            $entries[] = $this->entry($owner, $run, ['title' => null, 'body' => $text], $seen);
        }

        return $entries;
    }
}
