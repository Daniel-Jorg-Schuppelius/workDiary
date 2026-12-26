<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_21_300000_create_party_notices_and_subject_visits_tables.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kundenhinweise und „Neu seit letztem Öffnen“ (Feature 213, MVP-2054/2055):
 * Hinweise an Kunde und Lieferant (Morph-Alias, Text verschlüsselt), die
 * Bestätigung eines Stopp-Hinweises je Person und Fassung, und der letzte
 * Besuch einer Person an Kunde, Lieferant oder Auftrag.
 */
return new class extends Migration {
    public function up(): void {
        Schema::create('party_notices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->morphs('party', 'party_notices_party_idx');
            $table->string('level', 16);
            $table->text('body');
            $table->date('valid_until')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('party_notice_acknowledgements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('party_notice_id')->constrained('party_notices')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('notice_version');
            $table->timestamp('acknowledged_at');

            $table->index(['party_notice_id', 'user_id', 'acknowledged_at'], 'party_notice_acks_lookup_idx');
        });

        Schema::create('subject_visits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->morphs('subject', 'subject_visits_subject_idx');
            $table->timestamp('visited_at');
            $table->timestamp('previous_visited_at')->nullable();

            $table->unique(['user_id', 'subject_type', 'subject_id'], 'subject_visits_unique');
        });
    }

    public function down(): void {
        Schema::dropIfExists('subject_visits');
        Schema::dropIfExists('party_notice_acknowledgements');
        Schema::dropIfExists('party_notices');
    }
};
