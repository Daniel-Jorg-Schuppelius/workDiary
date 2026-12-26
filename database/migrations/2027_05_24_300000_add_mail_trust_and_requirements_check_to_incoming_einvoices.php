<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_24_300000_add_mail_trust_and_requirements_check_to_incoming_einvoices.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Echtheitsurteil der Herkunfts-Mail an der Eingangsrechnung (Feature 214,
 * MVP-2096) samt Freigabe einer roten Stufe für den Zahllauf; Prüfliste der
 * Pflichtangaben für PDF und Bild (Feature 208, MVP-2079). Bestehende
 * Eingänge bleiben ohne Urteil und ohne Prüfliste.
 */
return new class extends Migration {
    public function up(): void {
        Schema::table('incoming_einvoices', function (Blueprint $table): void {
            $table->string('mail_trust_level', 10)->nullable();
            $table->json('mail_trust_reasons')->nullable();
            $table->timestamp('mail_trust_checked_at')->nullable();
            $table->timestamp('mail_trust_released_at')->nullable();
            $table->foreignId('mail_trust_released_user_id')->nullable()
                ->constrained('users', indexName: 'iei_trust_released_user_fk')->nullOnDelete();
            $table->string('mail_trust_release_hash', 64)->nullable();
            $table->json('requirements_check')->nullable();
        });

        Schema::table('mail_trust_events', function (Blueprint $table): void {
            $table->foreignId('incoming_einvoice_id')->nullable()
                ->constrained('incoming_einvoices', indexName: 'mte_incoming_fk')->nullOnDelete();
        });
    }

    public function down(): void {
        Schema::table('mail_trust_events', function (Blueprint $table): void {
            $table->dropForeign('mte_incoming_fk');
            $table->dropColumn('incoming_einvoice_id');
        });

        Schema::table('incoming_einvoices', function (Blueprint $table): void {
            $table->dropForeign('iei_trust_released_user_fk');
            $table->dropColumn([
                'mail_trust_level', 'mail_trust_reasons', 'mail_trust_checked_at', 'mail_trust_released_at',
                'mail_trust_released_user_id', 'mail_trust_release_hash', 'requirements_check',
            ]);
        });
    }
};
