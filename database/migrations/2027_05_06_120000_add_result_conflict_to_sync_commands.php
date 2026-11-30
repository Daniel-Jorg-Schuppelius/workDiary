<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_06_120000_add_result_conflict_to_sync_commands.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Offline-Sync: Serverstand eines Konflikts, damit ein erneut gesendeter Befehl dieselbe Antwort bekommt. */
return new class extends Migration {
    public function up(): void {
        Schema::table('sync_commands', function (Blueprint $table): void {
            $table->json('result_conflict')->nullable();
        });
    }

    public function down(): void {
        Schema::table('sync_commands', function (Blueprint $table): void {
            $table->dropColumn('result_conflict');
        });
    }
};
