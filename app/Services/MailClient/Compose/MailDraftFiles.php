<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailDraftFiles.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Compose;

use App\Models\MailClient\{MailDraftAttachment, MailTemplateAttachment};
use Carbon\CarbonInterface;
use CommonToolkit\Helper\FileSystem\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Hochgeladene Anhänge von Entwürfen (Feature 209, MVP-2040) auf der privaten
 * Platte unter `mailclient/drafts/<Organisation>/<uuid>`, die von
 * Mailvorlagen (MVP-2090) unter `mailclient/templates/…`. Der Name kommt nie
 * aus der Eingabe; Anzeigename und Typ stehen nur am Modell. Eine eingefügte
 * Vorlage bekommt Kopien, damit Entwurf und Vorlage einander nichts löschen.
 * Was keine Zeile mehr trägt — Entwurf samt Konto gelöscht, Speichern
 * abgebrochen —, räumt {@see self::pruneOrphans()} nach einer Schonfrist ab.
 */
final class MailDraftFiles {
    public const string DISK = 'local';

    private const string ROOT = 'mailclient/drafts';

    private const string TEMPLATE_ROOT = 'mailclient/templates';

    /**
     * Legt die Datei ab und liefert die Spalten für {@see MailDraftAttachment}.
     *
     * @return array{filename: string, mime: string, size_bytes: int, storage_path: string}
     */
    public function store(int $organizationId, UploadedFile $file): array {
        return $this->put(self::directory($organizationId), $file);
    }

    /**
     * Anhang einer Mailvorlage; Spalten für {@see MailTemplateAttachment}.
     *
     * @return array{filename: string, mime: string, size_bytes: int, storage_path: string}
     */
    public function storeTemplate(int $organizationId, UploadedFile $file): array {
        return $this->put(self::directory($organizationId, self::TEMPLATE_ROOT), $file);
    }

    /** Kopie einer Vorlagendatei für einen Entwurf; null, wenn die Vorlagendatei fehlt. */
    public function copyTemplateFile(int $organizationId, string $templatePath): ?string {
        $disk = Storage::disk(self::DISK);
        if (! str_starts_with($templatePath, self::directory($organizationId, self::TEMPLATE_ROOT) . '/') || ! $disk->exists($templatePath)) {
            return null;
        }
        $target = self::directory($organizationId) . '/' . Str::uuid()->toString();

        return $disk->copy($templatePath, $target) ? $target : null;
    }

    /** @return array{filename: string, mime: string, size_bytes: int, storage_path: string} */
    private function put(string $directory, UploadedFile $file): array {
        $source = (string) $file->getRealPath();
        $path = Storage::disk(self::DISK)->putFileAs($directory, $file, Str::uuid()->toString());
        if (! is_string($path)) {
            throw new RuntimeException('Mail attachment could not be stored.');
        }

        return [
            'filename' => File::sanitizeDisplayName($file->getClientOriginalName(), 255, 'anhang'),
            'mime' => File::mimeType($source) ?: 'application/octet-stream',
            'size_bytes' => (int) $file->getSize(),
            'storage_path' => $path,
        ];
    }

    /** @param  iterable<string|null>  $paths */
    public function delete(iterable $paths): void {
        foreach ($paths as $path) {
            if (is_string($path) && $path !== '') {
                Storage::disk(self::DISK)->delete($path);
            }
        }
    }

    public function exists(MailDraftAttachment|MailTemplateAttachment $attachment): bool {
        return $attachment->storage_path !== null && Storage::disk(self::DISK)->exists($attachment->storage_path);
    }

    /**
     * Löscht Dateien der Organisation ohne Anhangszeile, die älter sind als
     * `$before`; jüngere könnten zu einem Speichern gehören, das gerade läuft.
     *
     * @return int Anzahl gelöschter Dateien
     */
    public function pruneOrphans(int $organizationId, CarbonInterface $before): int {
        $known = array_flip(MailDraftAttachment::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->whereNotNull('storage_path')
            ->pluck('storage_path')
            ->all());
        $templates = array_flip(MailTemplateAttachment::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->pluck('storage_path')
            ->all());

        return $this->prune(self::directory($organizationId), $known, $before)
            + $this->prune(self::directory($organizationId, self::TEMPLATE_ROOT), $templates, $before);
    }

    /** @param  array<string, int>  $known */
    private function prune(string $directory, array $known, CarbonInterface $before): int {
        $disk = Storage::disk(self::DISK);
        $deleted = 0;
        foreach ($disk->files($directory) as $path) {
            if (isset($known[$path]) || $disk->lastModified($path) >= $before->getTimestamp()) {
                continue;
            }
            $disk->delete($path);
            $deleted++;
        }

        return $deleted;
    }

    /**
     * Organisationen mit abgelegten Entwurfsdateien, auch gelöschte und solche
     * mit abgeschaltetem Modul.
     *
     * @return list<int>
     */
    public function organizationIds(): array {
        $ids = [];
        foreach ([self::ROOT, self::TEMPLATE_ROOT] as $root) {
            foreach (Storage::disk(self::DISK)->directories($root) as $directory) {
                $id = basename($directory);
                if (ctype_digit($id)) {
                    $ids[(int) $id] = (int) $id;
                }
            }
        }

        return array_values($ids);
    }

    private static function directory(int $organizationId, string $root = self::ROOT): string {
        return $root . '/' . $organizationId;
    }
}
