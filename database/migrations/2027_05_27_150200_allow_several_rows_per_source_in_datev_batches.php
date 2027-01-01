<?php
/*
 * Created on   : Fri Jan 01 2027
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_27_150200_allow_several_rows_per_source_in_datev_batches.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Eine Rechnung mit mehreren Steuersätzen geht je Satz als eigener Buchungssatz
 * in den Stapel. Der Unique-Index auf Stapel und Quelle ließ nur einen Satz je
 * Beleg zu und brach den ganzen Entwurf ab. Der einfache Index kommt zuerst:
 * Der Fremdschlüssel auf den Stapel braucht ihn.
 */
return new class extends Migration {
    public function up(): void {
        Schema::table('datev_booking_sources', function (Blueprint $table): void {
            $table->index(['datev_booking_batch_id', 'source_type', 'source_id'], 'dbs_batch_source_idx');
        });
        Schema::table('datev_booking_sources', function (Blueprint $table): void {
            $table->dropUnique('dbs_batch_source_uq');
        });
    }

    public function down(): void {
        Schema::table('datev_booking_sources', function (Blueprint $table): void {
            $table->unique(['datev_booking_batch_id', 'source_type', 'source_id'], 'dbs_batch_source_uq');
        });
        Schema::table('datev_booking_sources', function (Blueprint $table): void {
            $table->dropIndex('dbs_batch_source_idx');
        });
    }
};
