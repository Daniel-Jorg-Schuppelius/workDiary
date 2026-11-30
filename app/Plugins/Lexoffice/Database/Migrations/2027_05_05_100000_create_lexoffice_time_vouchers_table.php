<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_05_100000_create_lexoffice_time_vouchers_table.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MVP-1856 — je Zeitbeleg ein Datensatz: Die Fremdreferenz hing am Kunden, und
 * `extref_unique` erlaubt je Ziel nur eine Referenz einer Art; der zweite Beleg
 * eines Kunden scheiterte nach dem Anlegen in Lexoffice. Den Bestand hängt die
 * Folgemigration um.
 */
return new class extends Migration {
    public function up(): void {
        Schema::create('lexoffice_time_vouchers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            // Kein Kaskadieren: Der Beleg steht in der Buchhaltung, der Kunde bleibt (PartyDeletionGuard::HOLDING).
            $table->foreignId('customer_id')->constrained('customers', indexName: 'ltv_customer_fk')->restrictOnDelete();
            $table->string('voucher_number', 64)->nullable();
            $table->date('service_starts_on')->nullable();
            $table->date('service_ends_on')->nullable();
            $table->string('external_id', 64)->nullable();
            $table->json('time_entry_ids')->nullable();
            $table->json('shortfall_ids')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'customer_id'], 'ltv_org_customer_idx');
        });
    }

    public function down(): void {
        Schema::dropIfExists('lexoffice_time_vouchers');
    }
};
