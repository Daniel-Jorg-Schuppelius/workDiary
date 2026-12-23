<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_20_200000_create_mail_rules_tables.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mailclient (Feature 209, MVP-2089): Regeln und Schnellaktionen je Postfach
 * und Person. Eine Regel wirkt nur mit den Rechten ihrer Eigentümerin und nur
 * auf Nachrichten, die nach ihrem Anlegen eintreffen (`checked_message_id`).
 * `mail_rule_applications` hält fest, dass eine Regel eine Nachricht (am
 * stabilen Schlüssel) behandelt hat: so wirkt sie je Nachricht höchstens
 * einmal, auch nach Verschieben oder Neuabgleich. Kein Mailinhalt.
 */
return new class extends Migration {
    public function up(): void {
        Schema::create('mail_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('mail_account_id')->constrained('mail_accounts')->cascadeOnDelete();
            $table->foreignId('owner_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 16)->default('rule');
            $table->string('name', 120);
            $table->unsignedSmallInteger('priority')->default(100);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_final')->default(false);
            $table->json('conditions')->nullable();
            $table->json('actions');
            $table->unsignedBigInteger('checked_message_id')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['mail_account_id', 'kind', 'is_active', 'priority'], 'mail_rules_account_kind_active_idx');
            $table->index(['owner_user_id', 'kind'], 'mail_rules_owner_kind_idx');
        });

        Schema::create('mail_rule_applications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('mail_rule_id')->constrained('mail_rules')->cascadeOnDelete();
            $table->foreignId('mail_account_id')->constrained('mail_accounts')->cascadeOnDelete();
            $table->string('stable_key');
            $table->string('outcome', 16);
            $table->string('error_code', 64)->nullable();
            $table->timestamp('applied_at')->nullable();

            $table->unique(['mail_rule_id', 'stable_key'], 'mail_rule_applications_rule_key_uq');
            $table->index(['mail_account_id', 'stable_key'], 'mail_rule_applications_account_key_idx');
        });
    }

    public function down(): void {
        Schema::dropIfExists('mail_rule_applications');
        Schema::dropIfExists('mail_rules');
    }
};
