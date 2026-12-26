<?php
/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_25_100000_add_first_mail_trust_release_to_incoming_einvoices.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vier Augen bei der Freigabe eines roten Echtheitsurteils (Feature 214,
 * MVP-2098): die erste Freigabe hält Person und Fassung fest, endgültig wird
 * sie erst durch eine zweite berechtigte Person.
 */
return new class extends Migration {
    public function up(): void {
        Schema::table('incoming_einvoices', function (Blueprint $table): void {
            $table->foreignId('mail_trust_first_released_user_id')->nullable()
                ->constrained('users', indexName: 'iei_trust_first_user_fk')->nullOnDelete();
            $table->timestamp('mail_trust_first_released_at')->nullable();
            $table->string('mail_trust_first_release_hash', 64)->nullable();
        });
    }

    public function down(): void {
        Schema::table('incoming_einvoices', function (Blueprint $table): void {
            $table->dropForeign('iei_trust_first_user_fk');
            $table->dropColumn(['mail_trust_first_released_user_id', 'mail_trust_first_released_at', 'mail_trust_first_release_hash']);
        });
    }
};
