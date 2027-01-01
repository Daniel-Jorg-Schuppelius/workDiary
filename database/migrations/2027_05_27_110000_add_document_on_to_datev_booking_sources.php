<?php
/*
 * Created on   : Fri Jan 01 2027
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_27_110000_add_document_on_to_datev_booking_sources.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Belegdatum je Buchungssatz des DATEV-Stapels: Der Satz trägt das Datum
 * seines Belegs, nicht den Periodenanfang. Ältere Entwürfe ohne Wert leiten
 * das Datum beim Festschreiben aus dem Beleg ab.
 */
return new class extends Migration {
    public function up(): void {
        Schema::table('datev_booking_sources', function (Blueprint $table): void {
            $table->date('document_on')->nullable()->after('document_ref');
        });
    }

    public function down(): void {
        Schema::table('datev_booking_sources', function (Blueprint $table): void {
            $table->dropColumn('document_on');
        });
    }
};
