<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_21_000000_add_parking_and_readiness_to_diary_entries.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Überlagerungen am Auftrag (Phase 206, Features 210–212): Parken mit
 * Wiedervorlage, Warten auf den Kunden seit einem Zeitpunkt und die
 * Startklar-Ampel als gespeicherter Wert, damit Listen in SQL sortieren.
 * Der Status des Auftrags bleibt unberührt.
 */
return new class extends Migration {
    public function up(): void {
        Schema::table('diary_entries', function (Blueprint $table): void {
            $table->date('parked_until')->nullable()->after('resumed_at');
            $table->string('park_reason', 32)->nullable()->after('parked_until');
            $table->text('park_note')->nullable()->after('park_reason');
            $table->dateTime('waiting_since')->nullable()->after('park_note');
            $table->unsignedTinyInteger('readiness')->nullable()->after('waiting_since');

            $table->index(['organization_id', 'parked_until'], 'diary_entries_org_parked_idx');
        });
    }

    public function down(): void {
        Schema::table('diary_entries', function (Blueprint $table): void {
            $table->dropIndex('diary_entries_org_parked_idx');
            $table->dropColumn(['parked_until', 'park_reason', 'park_note', 'waiting_since', 'readiness']);
        });
    }
};
