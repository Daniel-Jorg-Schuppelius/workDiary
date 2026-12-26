<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMigrationUpload.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Migration;

use CommonToolkit\Exceptions\Parsers\DocumentLimitExceededException;
use CommonToolkit\Helper\FileSystem\File;
use CommonToolkit\Helper\FileSystem\FileTypes\ZipFile;
use Generator;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Einträge einer hochgeladenen Datei: die Datei selbst oder die Dateien eines
 * ZIP-Archivs. Archive liest das Toolkit (Zip-Slip-Schutz, Grenzen für Anzahl
 * und entpackte Größe) in Blöcken, damit nie das ganze Archiv im Speicher liegt.
 * Namen von Einträgen gehen nie in eine Meldung.
 */
final class MailMigrationUpload {
    public const int MAX_UPLOAD_KB = 32 * 1024;

    public const int MAX_ENTRIES = 2000;

    /** Entpackte Gesamtgröße eines Archivs. */
    public const int MAX_UNPACKED_BYTES = 128 * 1024 * 1024;

    /** Entpackte Bytes je Lesevorgang. */
    private const int CHUNK_BYTES = 16 * 1024 * 1024;

    /**
     * @param  list<string>  $extensions  Endungen der Einträge (klein, ohne Punkt)
     * @return Generator<int, array{name: string, extension: string, bytes: string|null}> `bytes` null = größer als `$maxEntryBytes`
     *
     * @throws ValidationException
     */
    public function entries(UploadedFile $file, array $extensions, int $maxEntryBytes): Generator {
        $path = (string) $file->getRealPath();
        $extension = strtolower($file->getClientOriginalExtension());
        if ($extension !== 'zip') {
            if (! in_array($extension, $extensions, true)) {
                throw self::reject('format');
            }
            $size = (int) $file->getSize();
            yield 0 => ['name' => File::sanitizeDisplayName($file->getClientOriginalName()), 'extension' => $extension, 'bytes' => $size > $maxEntryBytes ? null : File::read($path)];

            return;
        }

        try {
            $listing = ZipFile::listContents($path);
        } catch (Throwable) {
            throw self::reject('unreadable');
        }
        $wanted = [];
        $total = 0;
        foreach ($listing as $entry) {
            $name = (string) $entry['name'];
            $entryExtension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if ($entry['isDirectory'] || self::isNoise($name) || ! in_array($entryExtension, $extensions, true)) {
                continue;
            }
            $wanted[$name] = (int) $entry['size'];
            $total += (int) $entry['size'];
        }
        if ($wanted === []) {
            throw self::reject('empty');
        }
        if (count($wanted) > self::MAX_ENTRIES) {
            throw self::reject('too_many', ['max' => self::MAX_ENTRIES]);
        }
        if ($total > self::MAX_UNPACKED_BYTES) {
            throw self::reject('too_large');
        }

        $index = 0;
        foreach (self::chunks($wanted, $maxEntryBytes) as $chunk) {
            $first = (string) array_key_first($chunk);
            if (count($chunk) === 1 && $wanted[$first] > $maxEntryBytes) {
                yield $index++ => ['name' => File::sanitizeDisplayName(basename($first)), 'extension' => strtolower(pathinfo($first, PATHINFO_EXTENSION)), 'bytes' => null];

                continue;
            }
            try {
                // Die Grenze je Block fängt Einträge ab, deren angegebene Größe nicht stimmt.
                $read = ZipFile::readEntriesFromFile($path, count($chunk), max(self::CHUNK_BYTES, $maxEntryBytes), static fn (string $name): bool => ! isset($chunk[$name]));
            } catch (DocumentLimitExceededException) {
                throw self::reject('too_large');
            } catch (Throwable) {
                throw self::reject('unreadable');
            }
            foreach (array_keys($chunk) as $name) {
                $bytes = $read[$name] ?? null;
                yield $index++ => [
                    'name' => File::sanitizeDisplayName(basename($name)),
                    'extension' => strtolower(pathinfo($name, PATHINFO_EXTENSION)),
                    'bytes' => $bytes !== null && strlen($bytes) <= $maxEntryBytes ? $bytes : null,
                ];
            }
        }
    }

    /**
     * Einträge in Blöcken bis {@see CHUNK_BYTES}; zu große Einträge allein, sie
     * werden nicht gelesen.
     *
     * @param  array<string, int>  $sizes
     * @return list<array<string, true>>
     */
    private static function chunks(array $sizes, int $maxEntryBytes): array {
        $chunks = [];
        $current = [];
        $bytes = 0;
        foreach ($sizes as $name => $size) {
            if ($size > $maxEntryBytes) {
                $chunks[] = [$name => true];

                continue;
            }
            if ($current !== [] && $bytes + $size > self::CHUNK_BYTES) {
                $chunks[] = $current;
                $current = [];
                $bytes = 0;
            }
            $current[$name] = true;
            $bytes += $size;
        }
        if ($current !== []) {
            $chunks[] = $current;
        }

        return $chunks;
    }

    /** Begleitdateien von macOS und versteckte Dateien. */
    private static function isNoise(string $name): bool {
        return str_starts_with($name, '__MACOSX/') || str_starts_with(basename($name), '.');
    }

    /** @param  array<string, int|string>  $replace */
    public static function reject(string $code, array $replace = []): ValidationException {
        return ValidationException::withMessages(['file' => (string) __('mailclient_migration.upload.' . $code, $replace)]);
    }
}
