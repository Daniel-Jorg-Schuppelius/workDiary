<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SentMimeStore.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Send;

use App\Models\MailClient\MailDispatch;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\{Crypt, Storage};
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Die tatsächlich übergebene Mail (MVP-2041), bis ihre Gesendet-Kopie
 * abgelegt ist: verschlüsselt auf der privaten Platte unter
 * `mailclient/sent/<Organisation>/<uuid>`. Nur die Ablage liest sie; nach
 * der Ablage oder dem Aufgeben wird sie gelöscht. Nach einem Schlüsseltausch
 * ohne alten Schlüssel ist sie unlesbar — dann scheitert nur die Ablage.
 */
final class SentMimeStore {
    public const string DISK = 'local';

    public const string ROOT = 'mailclient/sent';

    public function put(int $organizationId, string $mime): string {
        $path = self::ROOT . '/' . $organizationId . '/' . Str::uuid()->toString();
        if (! Storage::disk(self::DISK)->put($path, Crypt::encryptString($mime))) {
            throw new RuntimeException('Sent mail could not be stored.');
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
     * Dateien ohne Auftrag, älter als `$before`: Auftrag oder Konto wurden
     * gelöscht, oder das Sichern lief, während der Auftrag schon weiterzog.
     *
     * @return int Anzahl gelöschter Dateien
     */
    public function pruneOrphans(int $organizationId, CarbonInterface $before): int {
        $disk = Storage::disk(self::DISK);
        $known = array_flip(MailDispatch::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->whereNotNull('sent_mime_path')
            ->pluck('sent_mime_path')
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

    /**
     * Organisationen mit gesicherten Mails, auch gelöschte und solche mit
     * abgeschaltetem Modul.
     *
     * @return list<int>
     */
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
