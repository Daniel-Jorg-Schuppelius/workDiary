<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_22_200000_create_mail_trust_tables.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Echtheitsprüfung eingehender Mails (Feature 214, MVP-2059/2060): wem das
 * Eingangspostfach seine Bewertung glaubt (authserv-id, Microsoft 365), die
 * Bankverbindungen je Absender als Fingerabdruck mit Schlüssel (nie die IBAN)
 * und das Journal der Freigaben und Prüfvermerke.
 */
return new class extends Migration {
    public function up(): void {
        Schema::table('email_connections', function (Blueprint $table): void {
            $table->string('authserv_ids', 500)->nullable()->after('callreport_intake');
            $table->boolean('is_topmost_auth_trusted')->default(false)->after('authserv_ids');
        });

        Schema::create('sender_bank_fingerprints', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->text('sender_email');
            $table->string('sender_email_hash', 64);
            $table->string('fingerprint', 64);
            $table->string('key_id', 16);
            $table->string('iban_last4', 4);
            $table->boolean('is_change')->default(false);
            $table->timestamp('first_seen_at');
            $table->foreignId('verified_user_id')->nullable()->constrained('users', indexName: 'sbf_verified_user_fk')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'sender_email_hash', 'fingerprint', 'key_id'], 'sbf_sender_fingerprint_uq');
        });

        Schema::create('mail_trust_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('integration_inbox_item_id')->nullable()->constrained('integration_inbox_items', indexName: 'mte_item_fk')->nullOnDelete();
            $table->string('event', 40);
            $table->foreignId('actor_user_id')->nullable()->constrained('users', indexName: 'mte_actor_fk')->nullOnDelete();
            $table->json('payload')->nullable();
            $table->timestamp('occurred_at')->useCurrent();

            $table->index(['organization_id', 'occurred_at'], 'mte_org_chrono_idx');
        });
    }

    public function down(): void {
        Schema::dropIfExists('mail_trust_events');
        Schema::dropIfExists('sender_bank_fingerprints');
        Schema::table('email_connections', function (Blueprint $table): void {
            $table->dropColumn(['authserv_ids', 'is_topmost_auth_trusted']);
        });
    }
};
