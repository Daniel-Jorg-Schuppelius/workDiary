<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_13_100000_add_document_amount_to_payment_allocations.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Zahlung in anderer Währung als der Beleg (Feature 187, MVP-2015): `amount`
 * bleibt der Betrag des Bankumsatzes, `document_amount` ist der damit
 * ausgeglichene Betrag in der Belegwährung. Leer heißt gleiche Währung.
 * `exchange_rate` = Belegwährung je Einheit der Umsatzwährung am Zahlungstag.
 */
return new class extends Migration {
    public function up(): void {
        Schema::table('payment_allocations', function (Blueprint $table): void {
            $table->decimal('document_amount', 15, 2)->nullable()->after('amount');
            $table->char('document_currency', 3)->nullable()->after('document_amount');
            $table->decimal('exchange_rate', 18, 6)->nullable()->after('document_currency');
        });
    }

    public function down(): void {
        Schema::table('payment_allocations', function (Blueprint $table): void {
            $table->dropColumn(['document_amount', 'document_currency', 'exchange_rate']);
        });
    }
};
