<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_23_100000_create_customer_tax_notices_table.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bescheide und eigene Kundenfristen (Phase 206, Feature 197, MVP-2070).
 *
 * - `customer_tax_notices`: erfasster Bescheid mit Steuerart (Code der
 *   Produktgruppe), Zeitraum, Bescheiddatum, Aufgabe zur Post und daraus
 *   berechneter Bekanntgabe; Region der Feiertage wie bei der Frist.
 * - `customer_deadlines`: die Einspruchsfrist zeigt auf ihren Bescheid; eine
 *   frei angelegte Frist trägt Titel und eigene Vorwarnung. Beide stehen im
 *   selben Register, der Abgleich der Regelsätze fasst sie nicht an.
 */
return new class extends Migration {
    public function up(): void {
        Schema::create('customer_tax_notices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->string('product_group_code', 64);
            $table->string('period_key', 10);
            $table->date('issued_on');
            $table->date('posted_on');
            $table->date('notified_on');
            $table->string('holiday_region', 64);
            $table->boolean('is_region_assumed')->default(false);
            $table->text('note')->nullable();
            $table->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->foreignId('diary_entry_id')->nullable()->constrained('diary_entries')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'customer_id'], 'ctn_customer_idx');
        });

        Schema::table('customer_deadlines', function (Blueprint $table): void {
            $table->foreignId('customer_tax_notice_id')->nullable()->after('customer_deadline_profile_id')
                ->constrained('customer_tax_notices', indexName: 'cd_tax_notice_fk')->cascadeOnDelete();
            $table->string('title', 200)->nullable()->after('kind');
            $table->unsignedSmallInteger('lead_days')->nullable()->after('responsible_user_id');
        });
    }

    public function down(): void {
        Schema::table('customer_deadlines', function (Blueprint $table): void {
            $table->dropForeign('cd_tax_notice_fk');
            $table->dropColumn(['customer_tax_notice_id', 'title', 'lead_days']);
        });

        Schema::dropIfExists('customer_tax_notices');
    }
};
