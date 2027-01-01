<?php
/*
 * Created on   : Fri Jan 01 2027
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_27_150100_add_reduced_rate_revenue_rule_for_cash_entries.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * Barverkäufe buchen Netto und Umsatzsteuer getrennt; der ermäßigte Satz
 * braucht dafür sein eigenes Erlöskonto. Kontenpläne mit einer Kassenregel
 * ohne Satz bekommen die Regel zum Konto, das die Ausgangsrechnung für 7 %
 * nutzt. Additiv: Wer Kassenregeln je Satz schon führt, behält sie.
 */
return new class extends Migration {
    public function up(): void {
        if (! Schema::hasTable('accounting_posting_rules')) {
            return;
        }

        $rules = DB::table('accounting_posting_rules')
            ->where('role', 'revenue')
            ->whereIn('source_kind', ['cash_entry', 'sales_invoice'])
            ->where('is_active', true)
            ->get(['organization_id', 'source_kind', 'accounting_account_id', 'match_criteria', 'valid_from']);

        $rate = static function (object $rule): ?string {
            $criteria = json_decode((string) ($rule->match_criteria ?? ''), true);

            return is_array($criteria) && is_numeric($criteria['tax_rate'] ?? null) ? sprintf('%.2F', (float) $criteria['tax_rate']) : null;
        };

        foreach ($rules->groupBy('organization_id') as $organizationId => $own) {
            $cash = $own->where('source_kind', 'cash_entry');
            $reduced = $own->where('source_kind', 'sales_invoice')->first(static fn (object $rule): bool => $rate($rule) === '7.00');
            if ($cash->isEmpty() || $reduced === null || $cash->contains(static fn (object $rule): bool => $rate($rule) !== null)) {
                continue;
            }

            DB::table('accounting_posting_rules')->insert([
                'organization_id' => $organizationId,
                'source_kind' => 'cash_entry',
                'role' => 'revenue',
                'accounting_account_id' => $reduced->accounting_account_id,
                'match_criteria' => '{"tax_rate":"7.00"}',
                'priority' => 100,
                'version' => 1,
                'valid_from' => $cash->min('valid_from'),
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void {
        // Die Regel kann inzwischen bebucht sein; sie bleibt.
    }
};
