<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_08_100000_add_lot_bin_owner_to_stock_count_lines.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Zählzeile der Inventur je Charge, Lagerplatz und Eigentümer: die Korrektur bucht mit denselben Merkmalen wie die
 * gezählte Ware. Zeilen bestehender Zählungen bleiben ohne Merkmale („ohne Charge/Platz“) gültig.
 */
return new class extends Migration {
    public function up(): void {
        Schema::table('stock_count_lines', function (Blueprint $table): void {
            $table->foreignId('stock_lot_id')->nullable()->after('article_variant_id')
                ->constrained('stock_lots', indexName: 'stock_count_lines_lot_fk')->nullOnDelete();
            $table->foreignId('bin_id')->nullable()->after('stock_lot_id')
                ->constrained('warehouse_bins', indexName: 'stock_count_lines_bin_fk')->restrictOnDelete();
            $table->string('owner_ref', 64)->nullable()->after('ownership_type');
        });
    }

    public function down(): void {
        Schema::table('stock_count_lines', function (Blueprint $table): void {
            $table->dropForeign('stock_count_lines_lot_fk');
            $table->dropForeign('stock_count_lines_bin_fk');
            $table->dropColumn(['stock_lot_id', 'bin_id', 'owner_ref']);
        });
    }
};
