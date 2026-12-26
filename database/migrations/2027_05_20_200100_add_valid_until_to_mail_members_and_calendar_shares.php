<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_20_200100_add_valid_until_to_mail_members_and_calendar_shares.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vertretung mit Frist (Feature 209, MVP-2089): Eine Postfach-Mitgliedschaft
 * oder Kalenderfreigabe mit `valid_until` gilt bis zu diesem Zeitpunkt (UTC,
 * Ende des letzten Vertretungstags in Ortszeit). Die Frist prüft jeder Zugriff
 * selbst; ohne Frist gilt sie wie bisher unbefristet.
 */
return new class extends Migration {
    public function up(): void {
        Schema::table('mail_account_members', function (Blueprint $table): void {
            $table->dateTime('valid_until')->nullable()->after('can_manage');
        });

        Schema::table('calendar_shares', function (Blueprint $table): void {
            $table->dateTime('valid_until')->nullable()->after('level');
        });
    }

    public function down(): void {
        Schema::table('calendar_shares', function (Blueprint $table): void {
            $table->dropColumn('valid_until');
        });

        Schema::table('mail_account_members', function (Blueprint $table): void {
            $table->dropColumn('valid_until');
        });
    }
};
