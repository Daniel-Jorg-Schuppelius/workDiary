<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_22_400000_create_contact_areas_and_birth_dates.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ansprechpartner je Bereich und Geburtstage (Feature 217, MVP-2066/2067):
 * Katalog der Bereiche je Organisation und das Geburtsdatum des Kunden als
 * Person. Bereiche und Geburtsdatum der Ansprechpartner stehen im Eintrag
 * der Liste `contact_persons`.
 */
return new class extends Migration {
    public function up(): void {
        Schema::create('contact_areas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('key', 64);
            $table->string('label', 120);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['organization_id', 'key'], 'contact_areas_org_key_unique');
        });

        Schema::table('customers', function (Blueprint $table): void {
            $table->date('birth_date')->nullable()->after('is_consumer');
        });
    }

    public function down(): void {
        Schema::table('customers', function (Blueprint $table): void {
            $table->dropColumn('birth_date');
        });
        Schema::dropIfExists('contact_areas');
    }
};
