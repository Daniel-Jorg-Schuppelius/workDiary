<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_19_300000_create_mail_followup_links_table.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nachverfolgung aus Mails (Feature 209, MVP-2087): Verknüpfung einer Nachricht
 * mit Aufgabe, Notiz oder Termin über Konto und stabilen Schlüssel, nie über
 * die Cache-Zeile — Verschieben und Neuabgleich verlieren sie nicht.
 */
return new class extends Migration {
    public function up(): void {
        Schema::create('mail_followup_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('mail_account_id')->constrained('mail_accounts')->cascadeOnDelete();
            $table->string('stable_key');
            $table->morphs('linkable', 'mail_followup_links_linkable_idx');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['mail_account_id', 'stable_key', 'linkable_type', 'linkable_id'], 'mail_followup_links_unique');
        });
    }

    public function down(): void {
        Schema::dropIfExists('mail_followup_links');
    }
};
