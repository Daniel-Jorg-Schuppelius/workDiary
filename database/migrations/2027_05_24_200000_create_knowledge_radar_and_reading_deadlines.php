<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_24_200000_create_knowledge_radar_and_reading_deadlines.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Feature 191, Phase 206: Frist der Pflichtlektüre (MVP-2077) mit einmaliger
 * Erinnerung je Person und Fassung, dazu der Wissens-Radar (MVP-2078):
 * Fachquellen je Organisation, Treffer zu den Schlagworten einer Seite und
 * Änderungsvorschläge, die eine Person übernimmt oder verwirft.
 */
return new class extends Migration {
    public function up(): void {
        Schema::table('knowledge_page_assignments', function (Blueprint $table): void {
            $table->unsignedSmallInteger('due_days')->nullable()->after('is_onboarding');
        });

        Schema::create('knowledge_page_reminders', function (Blueprint $table): void {
            $table->id();
            $table->organizationFk();
            $table->foreignId('knowledge_page_id')->constrained('knowledge_pages')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->date('due_on');
            $table->dateTime('reminded_at');

            $table->unique(['knowledge_page_id', 'user_id', 'version'], 'kprem_page_user_version_uq');
            $table->index(['organization_id', 'user_id'], 'kprem_org_user_idx');
        });

        Schema::create('knowledge_sources', function (Blueprint $table): void {
            $table->id();
            $table->organizationFk();
            $table->string('publisher', 160);
            $table->string('feed_url', 500);
            $table->json('keywords')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('profile_key', 64)->nullable();
            $table->dateTime('last_fetched_at')->nullable();
            $table->dateTime('last_success_at')->nullable();
            $table->string('last_error', 255)->nullable();
            $table->unsignedSmallInteger('failure_count')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'is_active'], 'ksrc_org_active_idx');
        });

        Schema::create('knowledge_source_hits', function (Blueprint $table): void {
            $table->id();
            $table->organizationFk();
            $table->foreignId('knowledge_source_id')->constrained('knowledge_sources')->cascadeOnDelete();
            $table->foreignId('knowledge_page_id')->constrained('knowledge_pages')->cascadeOnDelete();
            $table->char('item_hash', 64);
            $table->string('title', 500);
            $table->string('url', 2048)->nullable();
            $table->string('publisher', 160);
            $table->text('summary')->nullable();
            $table->json('matched_keywords')->nullable();
            $table->dateTime('published_at')->nullable();
            $table->string('status', 16)->default('open');
            $table->foreignId('decided_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->timestamps();

            $table->unique(['knowledge_page_id', 'knowledge_source_id', 'item_hash'], 'ksh_page_source_item_uq');
            $table->index(['organization_id', 'status'], 'ksh_org_status_idx');
            $table->index(['knowledge_page_id', 'status'], 'ksh_page_status_idx');
        });

        Schema::create('knowledge_source_proposals', function (Blueprint $table): void {
            $table->id();
            $table->organizationFk();
            $table->foreignId('knowledge_page_id')->constrained('knowledge_pages')->cascadeOnDelete();
            $table->unsignedInteger('base_version');
            $table->text('body');
            $table->boolean('is_ai_generated')->default(false);
            $table->json('hit_ids');
            $table->string('status', 16)->default('open');
            $table->unsignedInteger('accepted_version')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->timestamps();

            $table->index(['knowledge_page_id', 'status'], 'kspr_page_status_idx');
        });
    }

    public function down(): void {
        Schema::dropIfExists('knowledge_source_proposals');
        Schema::dropIfExists('knowledge_source_hits');
        Schema::dropIfExists('knowledge_sources');
        Schema::dropIfExists('knowledge_page_reminders');
        Schema::table('knowledge_page_assignments', function (Blueprint $table): void {
            $table->dropColumn('due_days');
        });
    }
};
