<?php
/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_25_210000_add_sent_and_filing_folders_to_mail_intake.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Phase 209: Gesendet-Ordner und Ordner je Bearbeiter (Feature 215,
 * MVP-2109, MVP-2110).
 *
 * Am Postfach: der Gesendet-Ordner, den der Eingang nach Kennungen liest
 * (leer = aus; Abrufstand unter `sync_cursor.sent`), und das Ordnermuster
 * für abgelegte Mails (leer = aus). An der Ablage: wohin sie die Mail auf
 * dem Server verschoben hat und, bei Graph, deren neue Kennung — damit
 * „Zurücknehmen“ und das erneute Lesen sie wiederfinden.
 */
return new class extends Migration {
    public function up(): void {
        Schema::table('email_connections', function (Blueprint $table): void {
            $table->string('sent_folder', 190)->nullable()->after('processed_folder');
            $table->string('filing_folder_pattern', 190)->nullable()->after('auto_filing');
        });

        Schema::table('mail_filings', function (Blueprint $table): void {
            $table->string('remote_folder', 190)->nullable()->after('position_ids');
            $table->string('remote_message_id', 255)->nullable()->after('remote_folder');
        });
    }

    public function down(): void {
        Schema::table('mail_filings', function (Blueprint $table): void {
            $table->dropColumn(['remote_folder', 'remote_message_id']);
        });

        Schema::table('email_connections', function (Blueprint $table): void {
            $table->dropColumn(['sent_folder', 'filing_folder_pattern']);
        });
    }
};
