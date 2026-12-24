<?php
/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_25_110000_create_mail_file_verdicts_table.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Echtheitsurteil je Datei-Hash (Feature 214, MVP-2100): Lädt jemand eine
 * Datei aus einer geprüften Mail später ohne Mail hoch, erbt der Eingang das
 * Urteil. Je Organisation und Hash eine Zeile; die Verweise auf Eingang und
 * Fall fallen weg, das Urteil bleibt.
 */
return new class extends Migration {
    public function up(): void {
        Schema::create('mail_file_verdicts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->char('sha256', 64);
            $table->string('level', 10);
            $table->json('reasons')->nullable();
            $table->timestamp('checked_at');
            $table->foreignId('incoming_einvoice_id')->nullable()
                ->constrained('incoming_einvoices', indexName: 'mfv_incoming_fk')->nullOnDelete();
            $table->foreignId('integration_inbox_item_id')->nullable()
                ->constrained('integration_inbox_items', indexName: 'mfv_item_fk')->nullOnDelete();
            $table->timestamps();

            $table->unique(['organization_id', 'sha256'], 'mfv_org_hash_uq');
        });
    }

    public function down(): void {
        Schema::dropIfExists('mail_file_verdicts');
    }
};
