<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_23_400000_create_web_inquiry_forms_and_lead_intake_links.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Website-Anfragen als Lead (Feature 219, MVP-2074/2075): Anfrageformulare je
 * Organisation, die eingefrorene Anfrage am Lead und der befristete Link, über
 * den der Interessent den Aufnahmebogen selbst ausfüllt.
 */
return new class extends Migration {
    public function up(): void {
        Schema::create('web_inquiry_forms', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('name', 160);
            // Öffentlich (steht im Einbettungscode), aber nicht erratbar.
            $table->string('public_key', 48)->unique();
            $table->json('fields')->nullable();
            $table->foreignId('team_id')->nullable()->constrained('teams', indexName: 'wif_team_fk')->nullOnDelete();
            $table->foreignId('confirmation_text_block_id')->nullable()->constrained('text_blocks', indexName: 'wif_confirm_tb_fk')->nullOnDelete();
            $table->foreignId('decline_text_block_id')->nullable()->constrained('text_blocks', indexName: 'wif_decline_tb_fk')->nullOnDelete();
            $table->text('privacy_notice')->nullable();
            $table->text('embed_origins')->nullable();
            $table->boolean('is_active')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users', indexName: 'wif_creator_fk')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users', indexName: 'wif_updater_fk')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'is_active'], 'wif_org_active_idx');
        });

        Schema::table('leads', function (Blueprint $table): void {
            $table->json('inquiry')->nullable()->after('interest');
            if ($this->isSqlite()) {
                // Spalten mit Index; die Integrität sichern MySQL/MariaDB.
                $table->unsignedBigInteger('web_inquiry_form_id')->nullable();
                $table->unsignedBigInteger('team_id')->nullable();
                $table->index('web_inquiry_form_id', 'leads_web_form_idx');
                $table->index('team_id', 'leads_team_idx');

                return;
            }
            $table->foreignId('web_inquiry_form_id')->nullable()
                ->constrained('web_inquiry_forms', indexName: 'leads_web_form_fk')->nullOnDelete();
            $table->foreignId('team_id')->nullable()->after('responsible_user_id')
                ->constrained('teams', indexName: 'leads_team_fk')->nullOnDelete();
        });

        Schema::create('lead_intake_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('lead_intake_id')->constrained('lead_intakes', indexName: 'lil_intake_fk')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->dateTime('expires_at');
            $table->dateTime('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users', indexName: 'lil_revoker_fk')->nullOnDelete();
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('last_used_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users', indexName: 'lil_creator_fk')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'lead_intake_id'], 'lil_org_intake_idx');
        });
    }

    public function down(): void {
        Schema::dropIfExists('lead_intake_links');
        Schema::table('leads', function (Blueprint $table): void {
            if ($this->isSqlite()) {
                $table->dropIndex('leads_web_form_idx');
                $table->dropIndex('leads_team_idx');
            } else {
                $table->dropForeign('leads_web_form_fk');
                $table->dropForeign('leads_team_fk');
            }
            $table->dropColumn(['inquiry', 'web_inquiry_form_id', 'team_id']);
        });
        Schema::dropIfExists('web_inquiry_forms');
    }

    private function isSqlite(): bool {
        return Schema::getConnection()->getDriverName() === 'sqlite';
    }
};
