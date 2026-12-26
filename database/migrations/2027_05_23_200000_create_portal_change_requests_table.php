<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_23_200000_create_portal_change_requests_table.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Änderungsmeldungen aus dem Kundenportal (Feature 218, MVP-2071): Vorher und
 * Nachher verschlüsselt wie der Bestand; die Bankverbindung zeigt Listen nur
 * mit den letzten vier Stellen der IBAN.
 */
return new class extends Migration {
    public function up(): void {
        Schema::create('portal_change_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('portal_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 32);
            $table->string('status', 16)->default('submitted');
            $table->text('previous_values');
            $table->text('proposed_values');
            $table->string('iban_last4', 4)->nullable();
            $table->text('note')->nullable();
            $table->foreignId('confirmed_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('confirmed_at')->nullable();
            $table->foreignId('phone_verified_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('phone_verified_at')->nullable();
            $table->foreignId('decided_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('decision_reason')->nullable();
            $table->boolean('is_drift_acknowledged')->default(false);
            $table->dateTime('closed_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status'], 'portal_change_org_status_idx');
            $table->index(['customer_id', 'kind', 'status'], 'portal_change_customer_kind_idx');
        });
    }

    public function down(): void {
        Schema::dropIfExists('portal_change_requests');
    }
};
