<?php
/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_25_300100_null_tax_notice_on_customer_deadlines.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * Bescheid löschen (MVP-2111): Die Einspruchsfrist entfällt und bleibt samt
 * Journal stehen. Mit CASCADE nähme das Löschen des Bescheids beides mit;
 * `nullOnDelete` ist das Netz unter dem Dienst, der den Bezug vorher löst.
 *
 * Nur MySQL/MariaDB (Muster `2027_04_05_100000`): SQLite müsste
 * `customer_deadlines` neu aufbauen. Dort trägt der Dienst allein.
 */
return new class extends Migration {
    private const string FK = 'cd_tax_notice_fk';

    public function up(): void {
        $this->rebind(nullOnDelete: true);
    }

    public function down(): void {
        $this->rebind(nullOnDelete: false);
    }

    private function rebind(bool $nullOnDelete): void {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return;
        }

        Schema::table('customer_deadlines', function (Blueprint $table) use ($nullOnDelete): void {
            $table->dropForeign(self::FK);
            $foreign = $table->foreign('customer_tax_notice_id', self::FK)->references('id')->on('customer_tax_notices');
            $nullOnDelete ? $foreign->nullOnDelete() : $foreign->cascadeOnDelete();
        });
    }
};
