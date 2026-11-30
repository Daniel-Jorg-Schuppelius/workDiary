<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_07_100000_add_conversion_and_difference_to_stock_movements.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lagerbewegung: Einstand in Belegwährung mit Kurs (Zugang in Fremdwährung) und die Bewertungsdifferenz eines
 * Zugangs, der eine Unterdeckung ausgleicht. Die Bewegung ist unveränderlich — beides steht ab der Buchung fest.
 */
return new class extends Migration {
    public function up(): void {
        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->decimal('foreign_unit_amount', 18, 4)->nullable();
            $table->string('foreign_currency', 3)->nullable();
            $table->decimal('exchange_rate', 18, 6)->nullable();
            $table->decimal('valuation_difference_amount', 18, 4)->nullable();
        });
    }

    public function down(): void {
        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->dropColumn(['foreign_unit_amount', 'foreign_currency', 'exchange_rate', 'valuation_difference_amount']);
        });
    }
};
