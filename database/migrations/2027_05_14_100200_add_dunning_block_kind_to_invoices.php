<?php
/*
 * Created on   : Tue Dec 15 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_14_100200_add_dunning_block_kind_to_invoices.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use App\Models\Invoicing\Invoice;
use App\Support\MorphMap;
use CommonToolkit\Helper\Data\{NumberHelper, StringHelper};
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * MVP-2031: Herkunft der Mahnsperre. Bestehende Sperren gelten als von Hand
 * gesetzt, außer sie tragen den Grundtext eines noch strittigen Postens — bis
 * hierher das einzige Erkennungszeichen, darum in jeder Sprache verglichen.
 * Forderungen mit wirksamer Ausbuchung bekommen ihre Sperre nach.
 */
return new class extends Migration {
    public function up(): void {
        if (! Schema::hasColumn('invoices', 'dunning_block_kind')) {
            Schema::table('invoices', function (Blueprint $table): void {
                $table->string('dunning_block_kind', 20)->nullable()->after('dunning_block_reason');
            });
        }
        DB::table('invoices')->whereNotNull('dunning_blocked_at')->whereNull('dunning_block_kind')->update(['dunning_block_kind' => 'manual']);

        if (! Schema::hasTable('accounting_open_items') || ! Schema::hasTable('accounting_open_item_settlements')) {
            return;
        }

        $alias = MorphMap::alias(Invoice::class);
        $disputed = DB::table('accounting_open_items')
            ->where('direction', 'receivable')
            ->where('source_type', $alias)
            ->where('status', 'disputed')
            ->get(['organization_id', 'source_id', 'dispute_note']);
        foreach ($disputed as $item) {
            $invoice = DB::table('invoices')->where('organization_id', $item->organization_id)->where('id', $item->source_id)->where('dunning_block_kind', 'manual')->first(['id', 'dunning_block_reason']);
            if ($invoice !== null && in_array($invoice->dunning_block_reason, $this->disputeReasons((string) $item->dispute_note), true)) {
                DB::table('invoices')->where('id', $invoice->id)->update(['dunning_block_kind' => 'dispute']);
            }
        }

        foreach ($this->writtenOffInvoices($alias) as $invoiceId => $organizationId) {
            $locale = DB::table('organizations')->where('id', $organizationId)->value('locale');
            DB::table('invoices')->where('id', $invoiceId)->whereNull('dunning_blocked_at')->update([
                'dunning_blocked_at' => now(),
                'dunning_block_reason' => (string) trans('accounting.open_items.write_off_dunning_reason', [], is_string($locale) && $locale !== '' ? $locale : null),
                'dunning_block_kind' => 'write_off',
            ]);
        }
    }

    public function down(): void {
        if (Schema::hasColumn('invoices', 'dunning_block_kind')) {
            Schema::table('invoices', function (Blueprint $table): void {
                $table->dropColumn('dunning_block_kind');
            });
        }
    }

    /**
     * So stand der Grund bisher an der Rechnung (OpenItemService, DunningService::block()).
     *
     * @return list<string>
     */
    private function disputeReasons(string $note): array {
        return array_map(
            static fn (string $locale): string => mb_substr(trim(StringHelper::truncate((string) trans('accounting.dispute.dunning_reason', ['reason' => $note], $locale), 255, '…')), 0, 255),
            array_keys((array) config('locales', [])),
        );
    }

    /**
     * Rechnungen, deren Forderung eine nicht zurückgenommene Ausbuchung trägt.
     *
     * @return array<int, int> Rechnungs-ID ⇒ Organisation
     */
    private function writtenOffInvoices(string $alias): array {
        $writeOffs = DB::table('accounting_open_item_settlements')->where('kind', 'write_off')->get(['id', 'accounting_open_item_id', 'amount']);
        if ($writeOffs->isEmpty()) {
            return [];
        }
        $reversed = DB::table('accounting_open_item_settlements')
            ->where('kind', 'reversal')
            ->whereIn('reverses_settlement_id', $writeOffs->pluck('id')->all())
            ->get(['accounting_open_item_id', 'amount']);

        $balance = [];
        foreach ($writeOffs as $row) {
            $balance[$row->accounting_open_item_id] = NumberHelper::addPrecise($balance[$row->accounting_open_item_id] ?? '0', (string) $row->amount, 2);
        }
        foreach ($reversed as $row) {
            $balance[$row->accounting_open_item_id] = NumberHelper::subtractPrecise($balance[$row->accounting_open_item_id] ?? '0', (string) $row->amount, 2);
        }
        $active = array_keys(array_filter($balance, static fn (string $amount): bool => NumberHelper::comparePrecise($amount, '0', 2) > 0));
        if ($active === []) {
            return [];
        }

        return DB::table('accounting_open_items')
            ->whereIn('id', $active)
            ->where('direction', 'receivable')
            ->where('source_type', $alias)
            ->pluck('organization_id', 'source_id')
            ->map(static fn (mixed $organizationId): int => (int) $organizationId)
            ->all();
    }
};
