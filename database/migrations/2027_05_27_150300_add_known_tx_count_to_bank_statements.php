<?php
/*
 * Created on   : Fri Jan 01 2027
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_27_150300_add_known_tx_count_to_bank_statements.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Überlappende Auszüge desselben Kontos legen einen Umsatz nur einmal an. Der
 * Auszug nennt, wie viele Umsätze seiner Datei schon vorlagen — sonst gingen
 * Datei und Bestand ohne Erklärung auseinander.
 */
return new class extends Migration {
    public function up(): void {
        Schema::table('bank_statements', function (Blueprint $table): void {
            $table->unsignedInteger('known_tx_count')->default(0)->after('tx_count');
        });
    }

    public function down(): void {
        Schema::table('bank_statements', function (Blueprint $table): void {
            $table->dropColumn('known_tx_count');
        });
    }
};
