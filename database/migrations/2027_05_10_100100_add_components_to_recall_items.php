<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_10_100100_add_components_to_recall_items.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Warum ein Gerät betroffen ist (MVP-1928): verbaute Bauteile der Rückrufvariante, beim Aktivieren festgeschrieben. */
return new class extends Migration {
    public function up(): void {
        Schema::table('recall_items', function (Blueprint $table): void {
            $table->json('components')->nullable()->after('quantity');
        });
    }

    public function down(): void {
        Schema::table('recall_items', function (Blueprint $table): void {
            $table->dropColumn('components');
        });
    }
};
