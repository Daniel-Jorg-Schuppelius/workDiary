<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_21_200000_add_customer_selection_to_recurrence_rules.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Routinen (Phase 206, Feature 210, MVP-2048): Wiederholungsregeln ohne
 * Projekt mit Kundenauswahl, Prozedurvorlage und Vorschlagsschlüssel des
 * Branchenprofils. Der Schlüssel Regel × Kunde × Periode macht den Lauf
 * idempotent, auch wenn zwei Läufe gleichzeitig starten.
 */
return new class extends Migration {
    public function up(): void {
        Schema::table('recurrence_rules', function (Blueprint $table): void {
            $table->string('customer_selection_kind', 24)->nullable()->after('customer_id');
            $table->json('customer_selection')->nullable()->after('customer_selection_kind');
            $table->foreignId('procedure_template_id')->nullable()->after('entry_type_id')
                ->constrained('procedure_templates')->nullOnDelete();
            $table->string('suggestion_key', 64)->nullable()->after('name');

            $table->unique(['organization_id', 'suggestion_key'], 'recurrence_rules_org_suggestion_unique');
        });

        Schema::create('recurrence_rule_occurrences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('recurrence_rule_id')->constrained('recurrence_rules')->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('period_key', 16);
            $table->date('occurs_on');
            $table->foreignId('diary_entry_id')->nullable()->constrained('diary_entries')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->unique(['recurrence_rule_id', 'customer_id', 'period_key'], 'rro_rule_customer_period_unique');
            $table->index(['organization_id', 'occurs_on'], 'rro_org_occurs_idx');
        });
    }

    public function down(): void {
        Schema::dropIfExists('recurrence_rule_occurrences');

        Schema::table('recurrence_rules', function (Blueprint $table): void {
            $table->dropUnique('recurrence_rules_org_suggestion_unique');
            $table->dropConstrainedForeignId('procedure_template_id');
            $table->dropColumn(['customer_selection_kind', 'customer_selection', 'suggestion_key']);
        });
    }
};
