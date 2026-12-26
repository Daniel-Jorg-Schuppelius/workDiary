<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MigrationCsv.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Migration\Handlers;

use App\Services\MailClient\Migration\MailMigrationUpload;
use App\Support\Toolkit\CsvFacade;
use CommonToolkit\Enums\DateTimeFormat;
use CommonToolkit\Helper\Data\{DateHelper, StringHelper};
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * CSV-Ausfuhren von Outlook und anderen Programmen (Aufgaben, Notizen): Spalten
 * nach deutschen und englischen Namen, Text in UTF-8 — Outlook schreibt oft
 * Windows-1252. Datumsangaben im deutschen oder amerikanischen Format, je nach
 * Sprache der Kopfzeile.
 */
final class MigrationCsv {
    /** Kopfzeilen, an denen eine englische Ausfuhr erkennbar ist (Datum dann M/D/Y). */
    private const array ENGLISH_MARKERS = ['subject', 'due date', 'start date', 'notes', 'date completed'];

    /**
     * @param  array<string, list<string>>  $columns  Feld → Spaltennamen (klein)
     * @return array{rows: list<array<string, string>>, english: bool}
     *
     * @throws ValidationException
     */
    public static function read(string $path, array $columns, int $max): array {
        $rows = [];
        $english = null;
        try {
            foreach (CsvFacade::streamAssoc($path) as $raw) {
                $lower = [];
                foreach ($raw as $column => $value) {
                    $key = mb_strtolower(trim(StringHelper::repairInvalidUtf8((string) $column), " \t\n\r\0\x0B\u{FEFF}\""));
                    $lower[$key] ??= trim(StringHelper::repairInvalidUtf8($value));
                }
                $english ??= array_intersect(self::ENGLISH_MARKERS, array_keys($lower)) !== [];
                $row = [];
                foreach ($columns as $field => $aliases) {
                    foreach ($aliases as $alias) {
                        if (($lower[$alias] ?? '') !== '') {
                            $row[$field] = $lower[$alias];

                            break;
                        }
                    }
                }
                if ($row === []) {
                    continue;
                }
                $rows[] = $row;
                if (count($rows) > $max) {
                    throw MailMigrationUpload::reject('too_many', ['max' => $max]);
                }
            }
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable) {
            throw MailMigrationUpload::reject('unreadable');
        }
        if ($rows === []) {
            throw MailMigrationUpload::reject('empty');
        }

        return ['rows' => $rows, 'english' => (bool) $english];
    }

    /** Tag als `Y-m-d`; null, wenn der Wert kein Datum ist. */
    public static function day(?string $value, bool $english): ?string {
        $value = StringHelper::trimToNull($value);
        if ($value === null) {
            return null;
        }
        $iso = DateHelper::normalizeToIso($value, $english ? DateTimeFormat::US : DateTimeFormat::DE);

        return $iso !== null && preg_match('/^\d{4}-\d{2}-\d{2}/', $iso) === 1 ? substr($iso, 0, 10) : null;
    }
}
