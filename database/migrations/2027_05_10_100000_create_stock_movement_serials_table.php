<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_10_100000_create_stock_movement_serials_table.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Seriennummern einer Lagerbewegung über mehrere Stücke (MVP-1927): Fertigmeldung, Auslieferung und Verbrauch buchen
 * eine Bewegung über n Stück. Eine Bewegung je Stück änderte Rundung, Schichten und Journal.
 */
return new class extends Migration {
    public function up(): void {
        Schema::create('stock_movement_serials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_movement_id')->constrained('stock_movements')->cascadeOnDelete();
            $table->foreignId('stock_serial_id')->constrained('stock_serials')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['stock_movement_id', 'stock_serial_id'], 'stock_movement_serials_uniq');
        });
    }

    public function down(): void {
        Schema::dropIfExists('stock_movement_serials');
    }
};
