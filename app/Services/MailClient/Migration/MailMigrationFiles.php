<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMigrationFiles.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Migration;

use App\Models\MailClient\MailMigrationItem;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\{Crypt, Storage};
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Rohdateien eines Umstiegs (Feature 209, MVP-2091): je Eintrag verschlüsselt
 * auf der privaten Platte unter `mailclient/migration/<Organisation>/<uuid>`,
 * bis der Lauf gelöscht oder ausgelaufen ist. Nach einem Schlüsseltausch ohne
 * alten Schlüssel sind sie unlesbar — dann scheitert nur der Eintrag.
 */
final class MailMigrationFiles {
    public const string DISK = 'local';

    public const string ROOT = 'mailclient/migration';

    public function put(int $organizationId, string $content): string {
        $path = self::ROOT . '/' . $organizationId . '/' . Str::uuid()->toString();
        if (! Storage::disk(self::DISK)->put($path, Crypt::encryptString($content))) {
            throw new RuntimeException('Migration file could not be stored.');
        }

        return $path;
    }

    /** Null, wenn die Datei fehlt oder nicht mehr zu entschlüsseln ist. */
    public function get(?string $path): ?string {
        if ($path === null || $path === '' || ! Storage::disk(self::DISK)->exists($path)) {
            return null;
        }
        try {
            return Crypt::decryptString((string) Storage::disk(self::DISK)->get($path));
        } catch (DecryptException) {
            return null;
        }
    }

    public function delete(?string $path): void {
        if ($path !== null && $path !== '') {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    /**
     * Dateien ohne Eintrag, älter als `$before`: Lauf oder Konto wurden
     * gelöscht, oder das Hochladen brach vor dem Anlegen der Einträge ab.
     *
     * @return int Anzahl gelöschter Dateien
     */
    public function pruneOrphans(int $organizationId, CarbonInterface $before): int {
        $disk = Storage::disk(self::DISK);
        $known = array_flip(MailMigrationItem::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->whereNotNull('file_path')
            ->pluck('file_path')
            ->all());

        $deleted = 0;
        foreach ($disk->files(self::ROOT . '/' . $organizationId) as $path) {
            if (isset($known[$path]) || $disk->lastModified($path) >= $before->getTimestamp()) {
                continue;
            }
            $disk->delete($path);
            $deleted++;
        }

        return $deleted;
    }

    /** @return list<int> Organisationen mit Dateien, auch gelöschte und solche mit abgeschaltetem Modul */
    public function organizationIds(): array {
        $ids = [];
        foreach (Storage::disk(self::DISK)->directories(self::ROOT) as $directory) {
            $id = basename($directory);
            if (ctype_digit($id)) {
                $ids[] = (int) $id;
            }
        }

        return $ids;
    }
}
