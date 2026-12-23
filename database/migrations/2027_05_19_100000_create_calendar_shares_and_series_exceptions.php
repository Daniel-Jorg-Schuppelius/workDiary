<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_19_100000_create_calendar_shares_and_series_exceptions.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * Kalender (Feature 209, MVP-2084): Freigaben des eigenen Kalenders an
 * einzelne Personen und Ausnahmen in Serien. Eine Serieninstanz merkt sich
 * ihren ursprünglichen Beginn (RECURRENCE-ID); so legt die Materialisierung
 * eine verschobene Instanz nicht neu an. Gelöschte Instanzen stehen als
 * Ausnahme (EXDATE) am Serienkopf, `series_from` begrenzt eine laufende Serie
 * nach einer Zeit- oder Regeländerung auf künftige Vorkommen.
 */
return new class extends Migration {
    public function up(): void {
        Schema::create('calendar_shares', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('owner_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('grantee_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('level', 20);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['owner_user_id', 'grantee_user_id'], 'calendar_shares_owner_grantee_uq');
            $table->index(['grantee_user_id', 'level'], 'calendar_shares_grantee_level_idx');
        });

        Schema::table('events', function (Blueprint $table): void {
            $table->dateTime('original_started_at')->nullable()->after('series_until');
            $table->json('recurrence_exceptions')->nullable()->after('original_started_at');
            $table->dateTime('series_from')->nullable()->after('recurrence_exceptions');

            $table->index(['series_id', 'original_started_at'], 'events_series_original_start_idx');
        });

        // Bestehende Instanzen stehen noch an ihrem ursprünglichen Platz.
        DB::table('events')->whereNotNull('series_id')->update(['original_started_at' => DB::raw('started_at')]);
    }

    public function down(): void {
        Schema::table('events', function (Blueprint $table): void {
            $table->dropIndex('events_series_original_start_idx');
            $table->dropColumn(['original_started_at', 'recurrence_exceptions', 'series_from']);
        });

        Schema::dropIfExists('calendar_shares');
    }
};
