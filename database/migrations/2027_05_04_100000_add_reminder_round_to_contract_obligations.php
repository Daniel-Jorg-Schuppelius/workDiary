<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_04_100000_add_reminder_round_to_contract_obligations.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Vertragspflicht verschieben: jede Terminfassung nach einer Erinnerung bekommt eigene Stufen im Versandprotokoll. */
return new class extends Migration {
    public function up(): void {
        Schema::table('contract_obligations', function (Blueprint $table): void {
            $table->unsignedSmallInteger('reminder_round')->default(0);
        });
    }

    public function down(): void {
        Schema::table('contract_obligations', function (Blueprint $table): void {
            $table->dropColumn('reminder_round');
        });
    }
};
