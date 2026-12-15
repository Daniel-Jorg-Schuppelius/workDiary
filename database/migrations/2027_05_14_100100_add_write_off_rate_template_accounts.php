<?php
/*
 * Created on   : Tue Dec 15 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_14_100100_add_write_off_rate_template_accounts.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * MVP-2030: Forderungsverluste je Steuersatz (DATEV-Automatikkonten) in
 * Kontenplänen aus der Vorlage — erkennbar am Vorgabekonto der Ausbuchung
 * desselben Rahmens. Additiv und idempotent: Vorhandene Nummern bleiben, wie
 * sie sind.
 */
return new class extends Migration {
    /** @var list<array{marker: string, number: string, code: string, name: string}> */
    private const array ACCOUNTS = [
        ['marker' => '2400', 'number' => '2401', 'code' => 'USt7', 'name' => 'Forderungsverluste 7 % USt (übliche Höhe)'],
        ['marker' => '2400', 'number' => '2406', 'code' => 'USt19', 'name' => 'Forderungsverluste 19 % USt (übliche Höhe)'],
        ['marker' => '6930', 'number' => '6931', 'code' => 'USt7', 'name' => 'Forderungsverluste 7 % USt (übliche Höhe)'],
        ['marker' => '6930', 'number' => '6936', 'code' => 'USt19', 'name' => 'Forderungsverluste 19 % USt (übliche Höhe)'],
    ];

    public function up(): void {
        if (! Schema::hasTable('accounting_accounts') || ! Schema::hasTable('accounting_tax_codes')) {
            return;
        }

        foreach (self::ACCOUNTS as $account) {
            $organizations = DB::table('accounting_accounts')
                ->where('number', $account['marker'])
                ->whereNotIn('organization_id', DB::table('accounting_accounts')->where('number', $account['number'])->select('organization_id'))
                ->pluck('organization_id');

            foreach ($organizations as $organizationId) {
                DB::table('accounting_accounts')->insert([
                    'organization_id' => $organizationId,
                    'number' => $account['number'],
                    'name' => $account['name'],
                    'type' => 'expense',
                    'normal_balance' => 'debit',
                    'euer_category' => 'expense',
                    'deductible_percent' => '100.00',
                    'datev_account' => $account['number'],
                    'default_tax_code_id' => DB::table('accounting_tax_codes')
                        ->where('organization_id', $organizationId)
                        ->where('code', $account['code'])
                        ->where('is_active', true)
                        ->orderBy('valid_from')
                        ->value('id'),
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void {
        // Ein angelegtes Konto kann bebucht sein; es bleibt.
    }
};
