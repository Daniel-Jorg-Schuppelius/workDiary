<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_14_100000_add_euer_category_to_advance_accounts.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * MVP-2025: Erhaltene Anzahlungen sind mit dem Eingang Betriebseinnahme. Ihre
 * Konten bekommen deshalb die EÜR-Zeile der Einnahmen — in Kontenplänen aus der
 * Vorlage (erkennbar am Skontokonto desselben Rahmens) und überall, wo eine
 * Buchungsregel sie nennt. Eine gesetzte Zeile bleibt.
 */
return new class extends Migration {
    /** @var array<string, list<string>> Skontokonto des Rahmens => Anzahlungskonten */
    private const array ACCOUNTS = [
        '8736' => ['1710', '1711', '1718'],
        '4736' => ['3250', '3260', '3272'],
    ];

    public function up(): void {
        if (! Schema::hasTable('accounting_accounts') || ! Schema::hasTable('accounting_posting_rules')) {
            return;
        }

        $ids = DB::table('accounting_posting_rules')->where('role', 'advance_received')->pluck('accounting_account_id')->all();
        foreach (self::ACCOUNTS as $marker => $numbers) {
            array_push($ids, ...DB::table('accounting_accounts')
                ->whereIn('number', $numbers)
                ->whereIn('organization_id', DB::table('accounting_accounts')->where('number', (string) $marker)->pluck('organization_id')->all())
                ->pluck('id')
                ->all());
        }

        foreach (array_chunk(array_values(array_unique($ids)), 500) as $chunk) {
            DB::table('accounting_accounts')
                ->whereIn('id', $chunk)
                ->where('type', 'liability')
                ->whereNull('euer_category')
                ->update(['euer_category' => 'income', 'updated_at' => now()]);
        }
    }

    public function down(): void {
        // Nur Daten; eine zurückgenommene Zeile wäre von einer gewählten nicht zu unterscheiden.
    }
};
