<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_13_100100_add_document_currency_to_accounting_open_items.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use CommonToolkit\Enums\RoundingMode;
use CommonToolkit\Helper\Data\{JsonHelper, NumberHelper};
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * Offene Posten führen neben dem Buchwert den Betrag in Belegwährung
 * (Feature 187, MVP-2017): Erst so ist erkennbar, wann eine Fremdwährungs-
 * rechnung bezahlt ist und welcher Rest Kursdifferenz ist. Der Ausgleich hält
 * Belegbetrag, Kurs und Kursdifferenz fest (positiv = Gewinn).
 */
return new class extends Migration {
    public function up(): void {
        Schema::table('accounting_open_items', function (Blueprint $table): void {
            $table->char('document_currency', 3)->nullable()->after('open_amount');
            $table->decimal('document_amount', 15, 2)->nullable()->after('document_currency');
            $table->decimal('document_open_amount', 15, 2)->nullable()->after('document_amount');
            $table->decimal('exchange_rate', 18, 6)->nullable()->after('document_open_amount');
        });
        Schema::table('accounting_open_item_settlements', function (Blueprint $table): void {
            $table->decimal('document_amount', 15, 2)->nullable()->after('currency');
            $table->decimal('exchange_rate', 18, 6)->nullable()->after('document_amount');
            $table->decimal('exchange_difference', 15, 2)->nullable()->after('exchange_rate');
        });

        $this->backfill();
    }

    public function down(): void {
        Schema::table('accounting_open_item_settlements', function (Blueprint $table): void {
            $table->dropColumn(['document_amount', 'exchange_rate', 'exchange_difference']);
        });
        Schema::table('accounting_open_items', function (Blueprint $table): void {
            $table->dropColumn(['document_currency', 'document_amount', 'document_open_amount', 'exchange_rate']);
        });
    }

    /** Bestand: Kurs und Originalbetrag stehen seit MVP-1012 im Snapshot der Buchung. */
    private function backfill(): void {
        DB::table('accounting_open_items')
            ->join('accounting_entries', 'accounting_entries.id', '=', 'accounting_open_items.accounting_entry_id')
            ->where('accounting_entries.snapshot', 'like', '%"exchange_rate"%')
            ->select(['accounting_open_items.id', 'accounting_open_items.original_amount', 'accounting_open_items.open_amount', 'accounting_entries.snapshot'])
            ->chunkById(200, function ($rows): void {
                foreach ($rows as $row) {
                    $snapshot = JsonHelper::decode((string) $row->snapshot);
                    $rate = $snapshot['exchange_rate'] ?? null;
                    if (! is_array($rate) || ! isset($rate['currency'], $rate['rate'], $rate['original_total'])) {
                        continue;
                    }
                    $original = NumberHelper::normalizeDecimalString((string) $row->original_amount);
                    $open = NumberHelper::normalizeDecimalString((string) $row->open_amount);
                    // Der Posten trägt die ganze Buchung, wenn sein Betrag die Sollsumme ist; sonst anteilig zum Kurs.
                    $whole = NumberHelper::comparePrecise($original, (string) ($snapshot['debit_total'] ?? '0'), 2) === 0;
                    $document = $whole ? (string) $rate['original_total'] : NumberHelper::multiplyPrecise($original, (string) $rate['rate'], 2, RoundingMode::HalfUp);
                    $documentOpen = match (true) {
                        NumberHelper::isZeroPrecise($open) || NumberHelper::isZeroPrecise($original) => '0.00',
                        NumberHelper::comparePrecise($open, $original, 2) === 0 => $document,
                        default => NumberHelper::dividePrecise(NumberHelper::multiplyPrecise($document, $open, 4), $original, 2, RoundingMode::HalfUp),
                    };

                    DB::table('accounting_open_items')->where('id', $row->id)->update([
                        'document_currency' => (string) $rate['currency'],
                        'document_amount' => $document,
                        'document_open_amount' => $documentOpen,
                        'exchange_rate' => (string) $rate['rate'],
                    ]);
                }
            }, 'accounting_open_items.id', 'id');
    }
};
