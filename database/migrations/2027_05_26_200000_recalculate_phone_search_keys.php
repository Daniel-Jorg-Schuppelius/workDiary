<?php
/*
 * Created on   : Sat Dec 26 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_26_200000_recalculate_phone_search_keys.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use App\Support\PhoneSearchKey;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Rufnummern-Suchschlüssel neu berechnen: Bis php-common-toolkit 2.30 ergab
 * „+49 (0) 30 …“ den Schlüssel „+49030…“, den kein Anruf trifft. Neue Einträge
 * stimmen seither, der Bestand erst nach dem nächsten Speichern.
 */
return new class extends Migration {
    private const array TABLES = ['customers', 'foreign_customers', 'suppliers'];

    public function up(): void {
        foreach (self::TABLES as $table) {
            DB::table($table)
                ->select(['id', 'phone', 'mobile', 'phone_e164', 'mobile_e164'])
                ->where(static fn ($query) => $query->whereNotNull('phone')->orWhereNotNull('mobile'))
                ->chunkById(500, static function (Collection $rows) use ($table): void {
                    foreach ($rows as $row) {
                        $keys = ['phone_e164' => PhoneSearchKey::of($row->phone), 'mobile_e164' => PhoneSearchKey::of($row->mobile)];
                        if ($keys !== ['phone_e164' => $row->phone_e164, 'mobile_e164' => $row->mobile_e164]) {
                            DB::table($table)->where('id', $row->id)->update($keys);
                        }
                    }
                });
        }
    }

    public function down(): void {
        // Die alten Schlüssel waren falsch; es gibt nichts wiederherzustellen.
    }
};
