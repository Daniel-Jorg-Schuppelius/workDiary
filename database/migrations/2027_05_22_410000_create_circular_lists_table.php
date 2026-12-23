<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_22_410000_create_circular_lists_table.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Benannte Verteiler und formatierter Text der Rundschreiben (Feature 119,
 * MVP-2068). Ein Rundschreiben übernimmt den Verteiler beim Anlegen in seine
 * Filter; die Verknüpfung nennt nur, woher er kam.
 */
return new class extends Migration {
    public function up(): void {
        Schema::create('circular_lists', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('name', 120);
            $table->json('filters')->nullable();
            $table->json('included_customer_ids')->nullable();
            $table->json('excluded_customer_ids')->nullable();
            $table->string('contact_area_key', 64)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'name'], 'circular_lists_org_name_idx');
        });

        Schema::table('customer_circulars', function (Blueprint $table): void {
            $table->foreignId('circular_list_id')->nullable()->after('filters')->constrained('circular_lists')->nullOnDelete();
            $table->longText('body_html')->nullable()->after('body');
        });
    }

    public function down(): void {
        Schema::table('customer_circulars', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('circular_list_id');
            $table->dropColumn('body_html');
        });
        Schema::dropIfExists('circular_lists');
    }
};
