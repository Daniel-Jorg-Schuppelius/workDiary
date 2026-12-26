<?php
/*
 * Created on   : Sat Dec 26 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_26_100000_add_ordinal_mask_to_bill_of_quantities.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aufteilung der Ordnungszahl in der Herkunftsdatei (`1122PPPPI`). GAEB 90,
 * GAEB 2000 und DA11 schreiben sie ohne Trennzeichen; geht das LV in anderer
 * Aufteilung zurück, findet die Vergabestelle ihre Positionen nicht wieder.
 */
return new class extends Migration {
    public function up(): void {
        Schema::table('bill_of_quantities', function (Blueprint $table): void {
            $table->string('ordinal_mask', 32)->nullable()->after('source_format');
        });
    }

    public function down(): void {
        Schema::table('bill_of_quantities', function (Blueprint $table): void {
            $table->dropColumn('ordinal_mask');
        });
    }
};
