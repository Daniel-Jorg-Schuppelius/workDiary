<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_21_100000_create_order_document_tables.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Unterlagen anfordern (Feature 211, MVP-2049–2051): erwartete Unterlagen je
 * Kunde und Leistung (ohne Kunde: Vorlage der Organisation aus dem
 * Branchenprofil) und die Anforderungsliste am Auftrag. Aus ihr folgen die
 * Startklar-Ampel (`diary_entries.readiness`), „Wartet auf Kunde“ und das
 * Parken bis zum Eingang (`is_park_trigger`).
 */
return new class extends Migration {
    public function up(): void {
        Schema::create('customer_document_expectations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->cascadeOnDelete();
            $table->foreignId('entry_type_id')->constrained('entry_types')->cascadeOnDelete();
            $table->string('product_group_code', 64)->nullable();
            $table->string('code', 64)->nullable();
            $table->string('title', 160);
            $table->text('note')->nullable();
            $table->boolean('is_important')->default(false);
            $table->string('period_kind', 16)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'customer_id', 'entry_type_id'], 'cust_doc_expect_service_idx');
        });

        Schema::create('order_document_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('diary_entry_id')->constrained('diary_entries')->cascadeOnDelete();
            $table->foreignId('customer_document_expectation_id')->nullable()->constrained('customer_document_expectations')->nullOnDelete();
            $table->string('title', 160);
            $table->text('note')->nullable();
            $table->boolean('is_important')->default(false);
            $table->string('status', 16)->default('expected');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->dateTime('requested_at')->nullable();
            $table->dateTime('reminded_at')->nullable();
            $table->unsignedSmallInteger('reminder_count')->default(0);
            $table->dateTime('received_at')->nullable();
            $table->string('received_via', 16)->nullable();
            $table->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->boolean('is_park_trigger')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['diary_entry_id', 'status'], 'order_doc_requests_entry_status_idx');
            $table->index(['organization_id', 'status'], 'order_doc_requests_org_status_idx');
        });
    }

    public function down(): void {
        Schema::dropIfExists('order_document_requests');
        Schema::dropIfExists('customer_document_expectations');
    }
};
