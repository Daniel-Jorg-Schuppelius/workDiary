<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_23_300000_create_document_approval_requests_and_portal_stages.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kundenportal: Stand und Freigabe (Feature 218, MVP-2072/2073). An der
 * Eintragsart: ob ihre Aufträge im Portal als Stufenbalken erscheinen, die
 * Stufen aus dem Status und der Status nach einer Kundenfreigabe. Dazu die
 * Vorlage eines DMS-Dokuments in genau einer Fassung mit Prüfsumme.
 */
return new class extends Migration {
    public function up(): void {
        Schema::table('entry_types', function (Blueprint $table): void {
            $table->boolean('is_portal_visible')->default(false)->after('requires_review');
            $table->json('portal_stages')->nullable()->after('is_portal_visible');
            $table->tinyInteger('approval_next_status')->nullable()->after('portal_stages');
        });

        Schema::create('document_approval_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('diary_entry_id')->constrained('diary_entries')->cascadeOnDelete();
            // Kunde zum Zeitpunkt der Vorlage: ein später umgehängter Auftrag zeigt die Vorlage nicht dem neuen Kunden.
            // Frage und Entscheidung sind Angaben des Kunden und gehen mit ihm (Art. 17 DSGVO).
            $table->foreignId('customer_id')->nullable()->constrained('customers')->cascadeOnDelete();
            $table->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->foreignId('document_version_id')->nullable()->constrained('document_versions')->nullOnDelete();
            $table->unsignedInteger('version_no');
            $table->string('file_name', 255);
            $table->char('sha256', 64);
            $table->string('channel', 16)->default('portal');
            $table->string('status', 16)->default('open');
            $table->text('note')->nullable();
            $table->text('question')->nullable();
            $table->foreignId('customer_query_id')->nullable()->constrained('customer_queries')->nullOnDelete();
            $table->foreignId('communication_note_id')->nullable()->constrained('communication_notes')->nullOnDelete();
            $table->foreignId('reply_note_id')->nullable()->constrained('communication_notes')->nullOnDelete();
            $table->foreignId('superseded_by_id')->nullable()->constrained('document_approval_requests')->nullOnDelete();
            $table->foreignId('decider_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['diary_entry_id', 'status'], 'doc_approval_entry_status_idx');
            $table->index(['organization_id', 'customer_id', 'status'], 'doc_approval_customer_status_idx');
        });
    }

    public function down(): void {
        Schema::dropIfExists('document_approval_requests');
        Schema::table('entry_types', function (Blueprint $table): void {
            $table->dropColumn(['is_portal_visible', 'portal_stages', 'approval_next_status']);
        });
    }
};
