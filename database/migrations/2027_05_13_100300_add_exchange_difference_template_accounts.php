<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_13_100300_add_exchange_difference_template_accounts.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * MVP-2018: Konten und Buchungsregeln der Kursdifferenz sowie die Regel
 * „Zahlung an Verbindlichkeit“ in Kontenplänen aus der Vorlage — erkennbar am
 * Skontokonto desselben Rahmens. Additiv und idempotent: Vorhandene Nummern
 * und Regeln bleiben.
 */
return new class extends Migration {
    /** @var list<array{marker: string, role: string, number: string, name: string, type: string, normal_balance: string}> */
    private const array ACCOUNTS = [
        ['marker' => '8736', 'role' => 'exchange_gain', 'number' => '2660', 'name' => 'Erträge aus der Währungsumrechnung', 'type' => 'income', 'normal_balance' => 'credit'],
        ['marker' => '8736', 'role' => 'exchange_loss', 'number' => '2150', 'name' => 'Aufwendungen aus der Währungsumrechnung', 'type' => 'expense', 'normal_balance' => 'debit'],
        ['marker' => '4736', 'role' => 'exchange_gain', 'number' => '4840', 'name' => 'Erträge aus der Währungsumrechnung', 'type' => 'income', 'normal_balance' => 'credit'],
        ['marker' => '4736', 'role' => 'exchange_loss', 'number' => '6880', 'name' => 'Aufwendungen aus der Währungsumrechnung', 'type' => 'expense', 'normal_balance' => 'debit'],
    ];

    public function up(): void {
        if (! Schema::hasTable('accounting_accounts') || ! Schema::hasTable('accounting_posting_rules')) {
            return;
        }

        $validFrom = DB::table('accounting_posting_rules')
            ->where('source_kind', 'payment')
            ->where('role', 'bank')
            ->selectRaw('organization_id, MIN(valid_from) AS valid_from')
            ->groupBy('organization_id')
            ->pluck('valid_from', 'organization_id');

        foreach (self::ACCOUNTS as $account) {
            foreach (DB::table('accounting_accounts')->where('number', $account['marker'])->pluck('organization_id') as $organizationId) {
                $accountId = DB::table('accounting_accounts')->where('organization_id', $organizationId)->where('number', $account['number'])->value('id')
                    ?? DB::table('accounting_accounts')->insertGetId([
                        'organization_id' => $organizationId,
                        'number' => $account['number'],
                        'name' => $account['name'],
                        'type' => $account['type'],
                        'normal_balance' => $account['normal_balance'],
                        'euer_category' => $account['type'],
                        'deductible_percent' => '100.00',
                        'datev_account' => $account['number'],
                        'is_active' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                $this->addRule((int) $organizationId, $account['role'], (int) $accountId, $validFrom[$organizationId] ?? null);
            }
        }

        // Verbindlichkeiten zahlt dasselbe Konto, auf das die Eingangsrechnung bucht.
        $payables = DB::table('accounting_posting_rules')
            ->where('source_kind', 'incoming_invoice')
            ->where('role', 'payable')
            ->where('is_active', true)
            ->orderBy('valid_from')
            ->get(['organization_id', 'accounting_account_id', 'match_criteria']);
        foreach ($payables as $rule) {
            if (json_decode((string) $rule->match_criteria, true) === null || json_decode((string) $rule->match_criteria, true) === []) {
                $this->addRule((int) $rule->organization_id, 'payable', (int) $rule->accounting_account_id, $validFrom[$rule->organization_id] ?? null);
            }
        }
    }

    private function addRule(int $organizationId, string $role, int $accountId, ?string $validFrom): void {
        $rules = DB::table('accounting_posting_rules')->where('organization_id', $organizationId)->where('source_kind', 'payment')->where('role', $role);
        if ($validFrom === null || $rules->exists()) {
            return;
        }
        DB::table('accounting_posting_rules')->insert([
            'organization_id' => $organizationId,
            'source_kind' => 'payment',
            'role' => $role,
            'accounting_account_id' => $accountId,
            'accounting_tax_code_id' => null,
            'match_criteria' => null,
            'priority' => 100,
            'version' => 1,
            'valid_from' => $validFrom,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void {
        // Konten und Regeln können bebucht sein; sie bleiben.
    }
};
