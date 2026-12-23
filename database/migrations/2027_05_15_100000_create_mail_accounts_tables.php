<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_15_100000_create_mail_accounts_tables.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mailclient (Feature 209, MVP-2034): Konten, Mitgliedschaften und Journal.
 * Getrennt von den Intake- und Versandkonten (`email_connections`,
 * `msgraph_mail_connections`); bestehende Versandidentitäten bleiben unberührt.
 * Ein Konto zu löschen nimmt Mitgliedschaften, Journal und den ganzen Cache mit.
 */
return new class extends Migration {
    public function up(): void {
        Schema::create('mail_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('kind', 16);
            $table->string('provider', 32);
            // Nur persönliche Konten; das Konto gehört der Person und geht mit ihr.
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('email_address', 320);
            $table->string('display_name')->nullable();
            $table->string('status', 20)->default('pending');
            $table->string('imap_host')->nullable();
            $table->unsignedSmallInteger('imap_port')->nullable();
            $table->string('imap_encryption', 16)->nullable();
            $table->string('smtp_host')->nullable();
            $table->unsignedSmallInteger('smtp_port')->nullable();
            $table->string('smtp_encryption', 16)->nullable();
            $table->string('username')->nullable();
            $table->text('password')->nullable();
            $table->boolean('is_private_network_allowed')->default(false);
            $table->text('oauth_access_token')->nullable();
            $table->text('oauth_refresh_token')->nullable();
            $table->dateTime('oauth_expires_at')->nullable();
            $table->text('oauth_scopes')->nullable();
            $table->foreignId('oauth_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('graph_mailbox_address', 320)->nullable();
            $table->unsignedSmallInteger('initial_sync_days')->default(30);
            $table->dateTime('last_synced_at')->nullable();
            $table->string('last_sync_error', 64)->nullable();
            $table->unsignedSmallInteger('consecutive_failures')->default(0);
            $table->dateTime('paused_at')->nullable();
            $table->dateTime('disconnected_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'kind'], 'mail_accounts_org_kind_idx');
            $table->index(['organization_id', 'status'], 'mail_accounts_org_status_idx');
        });

        Schema::create('mail_account_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('mail_account_id')->constrained('mail_accounts')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->boolean('can_read')->default(true);
            $table->boolean('can_edit')->default(false);
            $table->boolean('can_send')->default(false);
            $table->boolean('can_manage')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['mail_account_id', 'user_id'], 'mail_account_members_account_user_uq');
        });

        Schema::create('mail_account_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('mail_account_id')->constrained('mail_accounts')->cascadeOnDelete();
            $table->string('event', 48);
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('payload')->nullable();
            $table->dateTime('occurred_at');

            $table->index(['mail_account_id', 'occurred_at'], 'mail_account_events_account_at_idx');
        });
    }

    public function down(): void {
        Schema::dropIfExists('mail_account_events');
        Schema::dropIfExists('mail_account_members');
        Schema::dropIfExists('mail_accounts');
    }
};
