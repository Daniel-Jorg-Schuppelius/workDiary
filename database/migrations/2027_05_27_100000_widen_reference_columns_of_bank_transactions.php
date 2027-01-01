<?php
/*
 * Created on   : Fri Jan 01 2027
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_27_100000_widen_reference_columns_of_bank_transactions.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Referenzen aus dem Kontoauszug sind länger, als ISO 20022 vorsieht: MT940
 * führt die Ende-zu-Ende-Referenz über mehrere Unterfelder, OFX kennt keine
 * Grenze. Bei mehr als 64 Zeichen wies MariaDB den ganzen Auszug ab.
 */
return new class extends Migration {
    private const array COLUMNS = ['end_to_end_id', 'mandate_ref', 'return_reason'];

    public function up(): void {
        Schema::table('bank_transactions', function (Blueprint $table): void {
            foreach (self::COLUMNS as $column) {
                $table->string($column, 255)->nullable()->change();
            }
        });
    }

    public function down(): void {
        Schema::table('bank_transactions', function (Blueprint $table): void {
            foreach (self::COLUMNS as $column) {
                $table->string($column, 64)->nullable()->change();
            }
        });
    }
};
