<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_20_400000_create_mail_migration_tables.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Umstieg (Feature 209, MVP-2091): ein Lauf je Import oder Export einer
 * Person, seine Einträge mit Stand. Vorschau und Datei liegen verschlüsselt
 * (`payload`, `file_path` auf der privaten Platte); der Stand macht Abbruch,
 * Fortsetzen und unvollständige Übernahmen sichtbar.
 */
return new class extends Migration {
    public function up(): void {
        Schema::create('mail_migration_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('owner_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 16);
            $table->string('direction', 16);
            $table->string('status', 16);
            $table->string('source_format', 16)->nullable();
            $table->foreignId('mail_account_id')->nullable()->constrained('mail_accounts')->cascadeOnDelete();
            $table->foreignId('mail_folder_id')->nullable()->constrained('mail_folders')->nullOnDelete();
            $table->json('options')->nullable();
            $table->string('error_code', 64)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'owner_user_id', 'status'], 'mail_migration_runs_owner_idx');
        });

        Schema::create('mail_migration_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('mail_migration_run_id')->constrained('mail_migration_runs')->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('identity_key', 64)->nullable();
            $table->string('state', 16);
            $table->boolean('is_selected')->default(true);
            $table->longText('payload')->nullable();
            $table->string('file_path', 255)->nullable();
            $table->string('error_code', 64)->nullable();
            $table->nullableMorphs('record', 'mail_migration_items_record_idx');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['mail_migration_run_id', 'position'], 'mail_migration_items_position_unique');
            $table->index(['mail_migration_run_id', 'state'], 'mail_migration_items_state_idx');
        });
    }

    public function down(): void {
        Schema::dropIfExists('mail_migration_items');
        Schema::dropIfExists('mail_migration_runs');
    }
};
