<?php
/*
 * Created on   : Fri Dec 25 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_25_400000_widen_launch_href_of_learning_scorm_packages.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Die Startadresse eines SCORM-Pakets trägt seit php-elearning-toolkit 0.1.4 auch
 * die `parameters` des Eintrags. Der Standard erlaubt dafür 1000 Zeichen und für
 * den Verweis 2000 — die bisherigen 500 reichen nicht.
 */
return new class extends Migration {
    public function up(): void {
        Schema::table('learning_scorm_packages', function (Blueprint $table): void {
            $table->text('launch_href')->nullable()->change();
        });
    }

    public function down(): void {
        Schema::table('learning_scorm_packages', function (Blueprint $table): void {
            $table->string('launch_href', 500)->nullable()->change();
        });
    }
};
