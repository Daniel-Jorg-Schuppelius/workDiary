<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_22_300000_create_mail_filing_tables.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Automatische Ablage im Mail-Eingang (Feature 215, MVP-2061): je abgelegter
 * oder im Probelauf erkannter Mail ein Eintrag mit Verlauf als Journal, die
 * Stufe je Eingangspostfach (leer = Vorgabe der Organisation) und Regeln
 * Absender → Kunde aus Korrekturen.
 */
return new class extends Migration {
    public function up(): void {
        Schema::create('mail_filings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('integration_inbox_item_id')->nullable()->unique('mail_filings_item_uq')->constrained('integration_inbox_items', indexName: 'mail_filings_item_fk')->nullOnDelete();
            $table->foreignId('email_connection_id')->nullable()->constrained('email_connections', indexName: 'mail_filings_connection_fk')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers', indexName: 'mail_filings_customer_fk')->nullOnDelete();
            $table->foreignId('diary_entry_id')->nullable()->constrained('diary_entries', indexName: 'mail_filings_order_fk')->nullOnDelete();
            $table->foreignId('communication_note_id')->nullable()->constrained('communication_notes', indexName: 'mail_filings_note_fk')->nullOnDelete();
            $table->foreignId('recipient_user_id')->nullable()->constrained('users', indexName: 'mail_filings_recipient_fk')->nullOnDelete();
            $table->string('status', 16);
            $table->string('reason', 16);
            $table->unsignedTinyInteger('score');
            $table->string('trust_level', 16)->nullable();
            $table->string('tone_level', 16)->nullable();
            $table->string('subject', 180)->nullable();
            $table->json('document_ids')->nullable();
            $table->json('position_ids')->nullable();
            $table->timestamp('filed_at');
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('undone_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status', 'filed_at'], 'mail_filings_status_idx');
            $table->index(['organization_id', 'recipient_user_id', 'status'], 'mail_filings_recipient_idx');
        });

        Schema::create('mail_filing_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('mail_filing_id')->constrained('mail_filings', indexName: 'mfe_filing_fk')->cascadeOnDelete();
            $table->string('event', 40);
            $table->foreignId('actor_user_id')->nullable()->constrained('users', indexName: 'mfe_actor_fk')->nullOnDelete();
            $table->json('payload')->nullable();
            $table->timestamp('occurred_at')->useCurrent();

            $table->index(['mail_filing_id', 'occurred_at'], 'mfe_chrono_idx');
        });

        Schema::create('mail_sender_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('sender_email', 255);
            $table->foreignId('customer_id')->constrained('customers', indexName: 'mail_sender_rules_customer_fk')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users', indexName: 'mail_sender_rules_creator_fk')->nullOnDelete();
            $table->timestamps();

            $table->unique(['organization_id', 'sender_email'], 'mail_sender_rules_sender_uq');
        });

        Schema::table('email_connections', function (Blueprint $table): void {
            $table->string('auto_filing', 16)->nullable()->after('callreport_intake');
        });
    }

    public function down(): void {
        Schema::table('email_connections', function (Blueprint $table): void {
            $table->dropColumn('auto_filing');
        });
        Schema::dropIfExists('mail_sender_rules');
        Schema::dropIfExists('mail_filing_events');
        Schema::dropIfExists('mail_filings');
    }
};
