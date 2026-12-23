<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_24_100000_create_ai_instruction_library_and_document_summaries.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Anweisungsbibliothek und Kurzfassungen (Feature 025, MVP-2076): Anweisungen
 * je Organisation mit Fassungen (Entwurf, freigegeben, abgelöst,
 * zurückgezogen), die Kurzfassung je DMS-Dokument, gebunden an Dokument- und
 * Anweisungsfassung, und der Vermerk der benutzten Fassung am KI-Vorschlag.
 */
return new class extends Migration {
    public function up(): void {
        Schema::create('ai_instructions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('capability', 30);
            $table->string('purpose', 160);
            $table->boolean('is_default')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users', indexName: 'aii_creator_fk')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users', indexName: 'aii_updater_fk')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'capability'], 'aii_org_capability_idx');
        });

        Schema::create('ai_instruction_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('ai_instruction_id')->constrained('ai_instructions', indexName: 'aiv_instruction_fk')->cascadeOnDelete();
            $table->unsignedInteger('version_no');
            $table->text('body');
            $table->string('status', 20)->default('draft');
            $table->foreignId('created_by')->nullable()->constrained('users', indexName: 'aiv_creator_fk')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users', indexName: 'aiv_updater_fk')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users', indexName: 'aiv_approver_fk')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->foreignId('withdrawn_by')->nullable()->constrained('users', indexName: 'aiv_withdrawer_fk')->nullOnDelete();
            $table->dateTime('withdrawn_at')->nullable();
            $table->timestamps();

            $table->unique(['ai_instruction_id', 'version_no'], 'aiv_instruction_version_unique');
            $table->index(['organization_id', 'status'], 'aiv_org_status_idx');
        });

        Schema::create('document_summaries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            // Eine Kurzfassung je Dokument; neu erzeugt ersetzt sie die vorige.
            $table->foreignId('document_id')->unique('docsum_document_unique')->constrained('documents', indexName: 'docsum_document_fk')->cascadeOnDelete();
            $table->foreignId('document_version_id')->constrained('document_versions', indexName: 'docsum_version_fk')->cascadeOnDelete();
            $table->foreignId('ai_instruction_version_id')->nullable()->constrained('ai_instruction_versions', indexName: 'docsum_instruction_fk')->nullOnDelete();
            $table->text('summary');
            $table->string('provider', 40)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users', indexName: 'docsum_creator_fk')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('ai_text_suggestions', function (Blueprint $table): void {
            if (Schema::getConnection()->getDriverName() === 'sqlite') {
                // Spalte mit Index; die Integrität sichern MySQL/MariaDB (kein Neuaufbau der Tabelle).
                $table->unsignedBigInteger('ai_instruction_version_id')->nullable();
                $table->index('ai_instruction_version_id', 'ats_instruction_idx');

                return;
            }
            $table->foreignId('ai_instruction_version_id')->nullable()->after('from_cache')
                ->constrained('ai_instruction_versions', indexName: 'ats_instruction_fk')->nullOnDelete();
        });
    }

    public function down(): void {
        Schema::table('ai_text_suggestions', function (Blueprint $table): void {
            if (Schema::getConnection()->getDriverName() === 'sqlite') {
                $table->dropIndex('ats_instruction_idx');
            } else {
                $table->dropForeign('ats_instruction_fk');
            }
            $table->dropColumn('ai_instruction_version_id');
        });
        Schema::dropIfExists('document_summaries');
        Schema::dropIfExists('ai_instruction_versions');
        Schema::dropIfExists('ai_instructions');
    }
};
