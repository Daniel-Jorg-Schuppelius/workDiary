<?php
/*
 * Created on   : Fri Dec 25 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : LexofficeVoucherUpload.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\Lexoffice\Services;

use APIToolkit\Entities\ID;
use Lexoffice\API\Endpoints\VouchersEndpoint;
use Lexoffice\Entities\Files\File;

/**
 * Dateien an einen angelegten Beleg hängen. Lexware nimmt PDF, JPG, PNG und XML
 * bis 5 MB; alles andere weist jeder weitere Versuch genauso ab. Solche Dateien
 * gehen deshalb nicht hinaus, sondern werden genannt, damit sie jemand von Hand
 * nachträgt — der Beleg selbst steht schon und lässt sich nicht zurücknehmen.
 */
final class LexofficeVoucherUpload {
    /**
     * Lexware erkennt Dubletten an der Prüfsumme: eine Wiederholung legt nichts doppelt an.
     *
     * @param  list<array{path: string, name: string}>  $files
     * @return list<string> Namen der Dateien, die Lexware nicht annimmt
     */
    public static function attach(VouchersEndpoint $vouchers, string $voucherId, array $files): array {
        $rejected = [];
        foreach ($files as $entry) {
            $file = new File(['filePath' => $entry['path'], 'fileName' => $entry['name']]);
            if (! $file->isValid()) {
                $rejected[] = $entry['name'];

                continue;
            }
            $vouchers->addFile(new ID($voucherId), $file);
        }

        return $rejected;
    }
}
