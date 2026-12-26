<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_19_400000_create_mail_categories_tables.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mailclient (Feature 209, MVP-2088): Kategorien je Postfach. `kind` trennt
 * Kategorien nur in workDiary (`local`) von denen, die der Anbieter an der
 * Nachricht führt (`provider`). Die Zuordnung hängt am stabilen Schlüssel,
 * nie an der Zeile: Verschieben und Aufbewahrung ersetzen Zeilen.
 */
return new class extends Migration {
    public function up(): void {
        Schema::create('mail_categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('mail_account_id')->constrained('mail_accounts')->cascadeOnDelete();
            $table->string('kind', 16)->default('local');
            $table->string('name', 255);
            $table->string('color', 7)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['mail_account_id', 'kind', 'name'], 'mail_categories_account_kind_name_uq');
        });

        Schema::create('mail_message_categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('mail_account_id')->constrained('mail_accounts')->cascadeOnDelete();
            $table->foreignId('mail_category_id')->constrained('mail_categories')->cascadeOnDelete();
            $table->string('stable_key');
            $table->timestamps();

            $table->unique(['mail_category_id', 'stable_key'], 'mail_message_categories_category_key_uq');
            $table->index(['mail_account_id', 'stable_key'], 'mail_message_categories_account_key_idx');
        });
    }

    public function down(): void {
        Schema::dropIfExists('mail_message_categories');
        Schema::dropIfExists('mail_categories');
    }
};
