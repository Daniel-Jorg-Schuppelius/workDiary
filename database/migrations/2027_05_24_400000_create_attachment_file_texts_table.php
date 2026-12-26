<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_24_400000_create_attachment_file_texts_table.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Phase 206: Volltext für Mail-Anhänge (Feature 031, MVP-2081).
 *
 * Gelesener Dateitext eines Anhangs, der aus einer abgelegten Mail stammt:
 * die Datei an einer E-Mail-Notiz bzw. die Anhänge einer abgelegten
 * Mail-Datei. Abgeleitetes Material wie `document_version_texts`, fällt mit
 * dem Anhang weg. Zustand ohne Statusspalte: `extracted_at` leer und kein
 * Grund = wird gelesen; `failure_reason` gesetzt = kein eigener Text.
 */
return new class extends Migration {
    public function up(): void {
        Schema::create('attachment_file_texts', function (Blueprint $table): void {
            $table->id();
            $table->organizationFkNullable();
            $table->foreignId('attachment_id')
                ->unique('attachment_file_texts_attachment_unique')
                ->constrained('attachments')
                ->cascadeOnDelete();
            $table->longText('text')->nullable();
            $table->timestamp('extracted_at')->nullable();
            $table->string('failure_reason', 64)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void {
        Schema::dropIfExists('attachment_file_texts');
    }
};
