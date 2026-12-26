<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_15_100100_create_mail_folders_and_messages_tables.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mailclient (Feature 209, MVP-2034): Cache von Ordnern und Nachrichten. Der
 * Server führt; eindeutig ist eine Nachricht je Ordner über die Kennung des
 * Anbieters (`remote_id`), nie über die Internet-Message-ID. `stable_key`
 * übersteht das Verschieben und trägt die Bearbeitung durch workDiary.
 * Adresslisten heißen `*_addresses`, Message-ID-Ketten `reference_ids`:
 * `to` und `references` sind in MariaDB reservierte Wörter.
 */
return new class extends Migration {
    public function up(): void {
        Schema::create('mail_folders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('mail_account_id')->constrained('mail_accounts')->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('mail_folders')->nullOnDelete();
            $table->string('remote_id');
            $table->string('name');
            $table->string('path', 1024);
            $table->string('role', 16)->default('custom');
            $table->unsignedBigInteger('uid_validity')->nullable();
            $table->json('sync_state')->nullable();
            $table->dateTime('last_synced_at')->nullable();
            $table->boolean('is_selectable')->default(true);
            $table->timestamps();

            $table->unique(['mail_account_id', 'remote_id'], 'mail_folders_account_remote_uq');
            $table->index(['mail_account_id', 'role'], 'mail_folders_account_role_idx');
        });

        Schema::create('mail_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('mail_account_id')->constrained('mail_accounts')->cascadeOnDelete();
            $table->foreignId('mail_folder_id')->constrained('mail_folders')->cascadeOnDelete();
            $table->string('remote_id');
            $table->string('stable_key');
            $table->string('internet_message_id')->nullable();
            $table->string('in_reply_to')->nullable();
            $table->json('reference_ids')->nullable();
            $table->string('thread_key', 64)->nullable();
            $table->string('subject', 1000)->nullable();
            $table->string('from_address', 320)->nullable();
            $table->string('from_name')->nullable();
            $table->json('reply_to_addresses')->nullable();
            $table->json('to_addresses')->nullable();
            $table->json('cc_addresses')->nullable();
            $table->json('bcc_addresses')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('received_at')->nullable();
            $table->text('snippet')->nullable();
            $table->boolean('is_read')->default(false);
            $table->boolean('is_flagged')->default(false);
            $table->boolean('has_attachments')->default(false);
            $table->unsignedBigInteger('size_bytes')->nullable();
            // Abgleichsrunde, in der die Nachricht zuletzt gesehen wurde (Neuabgleich nach abgelaufenem Checkpoint).
            $table->unsignedInteger('sync_generation')->default(0);
            $table->dateTime('remote_deleted_at')->nullable();
            $table->timestamps();

            $table->unique(['mail_folder_id', 'remote_id'], 'mail_messages_folder_remote_uq');
            $table->index(['mail_account_id', 'stable_key'], 'mail_messages_account_stable_idx');
            $table->index(['mail_folder_id', 'received_at'], 'mail_messages_folder_received_idx');
            $table->index(['mail_account_id', 'thread_key'], 'mail_messages_account_thread_idx');
        });

        Schema::create('mail_message_bodies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('mail_message_id')->unique()->constrained('mail_messages')->cascadeOnDelete();
            $table->longText('body_text')->nullable();
            $table->longText('body_html')->nullable();
            $table->dateTime('fetched_at')->nullable();
            $table->timestamps();
        });

        Schema::create('mail_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('mail_message_id')->constrained('mail_messages')->cascadeOnDelete();
            $table->string('remote_id')->nullable();
            $table->string('filename');
            $table->string('mime', 128)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->string('content_id')->nullable();
            $table->boolean('is_inline')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void {
        Schema::dropIfExists('mail_attachments');
        Schema::dropIfExists('mail_message_bodies');
        Schema::dropIfExists('mail_messages');
        Schema::dropIfExists('mail_folders');
    }
};
