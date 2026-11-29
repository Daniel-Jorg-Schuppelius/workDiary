<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_03_110000_add_is_active_to_service_templates.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Leistungsvorlagen (Feature 199): abgeschaltete Vorlagen benennen ihre Leistung weiter, werden aber nicht mehr angeboten. */
return new class extends Migration {
    public function up(): void {
        Schema::table('service_templates', function (Blueprint $table): void {
            $table->boolean('is_active')->default(true);
        });
    }

    public function down(): void {
        Schema::table('service_templates', function (Blueprint $table): void {
            $table->dropColumn('is_active');
        });
    }
};
