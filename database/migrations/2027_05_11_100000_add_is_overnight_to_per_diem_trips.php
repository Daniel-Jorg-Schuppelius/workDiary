<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_11_100000_add_is_overnight_to_per_diem_trips.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Auswärts übernachtet? (MVP-1962) Leer heißt: nicht angegeben, gerechnet wird wie mit Übernachtung. */
return new class extends Migration {
    public function up(): void {
        Schema::table('per_diem_trips', function (Blueprint $table): void {
            $table->boolean('is_overnight')->nullable()->after('accommodation_provided');
        });
    }

    public function down(): void {
        Schema::table('per_diem_trips', function (Blueprint $table): void {
            $table->dropColumn('is_overnight');
        });
    }
};
