<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_09_100000_add_blocked_from_and_installed_order_to_stock_serials.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Seriennummer: Status vor der Sperre (das Entsperren stellt ihn wieder her) und der Fertigungsauftrag, in dem das
 * Stück verbaut ist. Bestand bleibt leer; für gesperrte Altnummern leitet das Entsperren den Status ab.
 */
return new class extends Migration {
    public function up(): void {
        Schema::table('stock_serials', function (Blueprint $table): void {
            $table->string('blocked_from_status', 12)->nullable()->after('status');
            $table->foreignId('installed_manufacturing_order_id')->nullable()->after('manufacturing_order_id')
                ->constrained('manufacturing_orders', indexName: 'stock_serials_installed_order_fk')->nullOnDelete();
        });
    }

    public function down(): void {
        Schema::table('stock_serials', function (Blueprint $table): void {
            $table->dropForeign('stock_serials_installed_order_fk');
            $table->dropColumn(['blocked_from_status', 'installed_manufacturing_order_id']);
        });
    }
};
