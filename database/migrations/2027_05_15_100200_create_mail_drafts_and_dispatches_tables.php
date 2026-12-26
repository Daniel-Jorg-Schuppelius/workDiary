<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_15_100200_create_mail_drafts_and_dispatches_tables.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mailclient (Feature 209, MVP-2034): was workDiary führt — lokale Entwürfe
 * (beim Verfasser), Versandaufträge (Zustellung nie wiederholt, nur die
 * Gesendet-Ablage) und die Bearbeitung im Team, gebunden an den stabilen
 * Schlüssel der Nachricht statt an die Cache-Zeile.
 */
return new class extends Migration {
    public function up(): void {
        Schema::create('mail_drafts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('mail_account_id')->constrained('mail_accounts')->cascadeOnDelete();
            $table->foreignId('author_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('mode', 16)->default('new');
            $table->foreignId('source_message_id')->nullable()->constrained('mail_messages')->nullOnDelete();
            $table->json('to_addresses')->nullable();
            $table->json('cc_addresses')->nullable();
            $table->json('bcc_addresses')->nullable();
            $table->string('subject', 1000)->nullable();
            $table->longText('body_text')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->dateTime('saved_at')->nullable();
            $table->timestamps();

            $table->index(['mail_account_id', 'author_user_id'], 'mail_drafts_account_author_idx');
        });

        Schema::create('mail_draft_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('mail_draft_id')->constrained('mail_drafts')->cascadeOnDelete();
            $table->string('filename');
            $table->string('mime', 128)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->string('storage_path', 1024);
            $table->foreignId('source_attachment_id')->nullable()->constrained('mail_attachments')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('mail_dispatches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('mail_account_id')->constrained('mail_accounts')->cascadeOnDelete();
            $table->foreignId('mail_draft_id')->nullable()->constrained('mail_drafts')->nullOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('idempotency_key', 64)->unique();
            $table->string('status', 16)->default('queued');
            $table->string('sent_copy_status', 16)->default('not_needed');
            $table->string('internet_message_id')->nullable();
            $table->string('provider_message_id')->nullable();
            $table->longText('payload')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->dateTime('scheduled_at')->nullable();
            $table->dateTime('accepted_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->string('error_code', 64)->nullable();
            $table->string('error_note', 500)->nullable();
            $table->timestamps();

            $table->index(['mail_account_id', 'status'], 'mail_dispatches_account_status_idx');
            $table->index(['status', 'scheduled_at'], 'mail_dispatches_status_scheduled_idx');
        });

        Schema::create('mail_message_handlings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('mail_account_id')->constrained('mail_accounts')->cascadeOnDelete();
            $table->string('stable_key');
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('handling_status', 16)->default('open');
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('handled_at')->nullable();
            $table->dateTime('last_reply_at')->nullable();
            $table->timestamps();

            $table->unique(['mail_account_id', 'stable_key'], 'mail_message_handlings_account_key_uq');
        });
    }

    public function down(): void {
        Schema::dropIfExists('mail_message_handlings');
        Schema::dropIfExists('mail_dispatches');
        Schema::dropIfExists('mail_draft_attachments');
        Schema::dropIfExists('mail_drafts');
    }
};
