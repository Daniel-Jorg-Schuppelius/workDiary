<?php
/*
 * Created on   : Fri Jun 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AdviceService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Procurement;

use App\Enums\Procurement\AdviceStatus;
use App\Models\Procurement\{PurchaseOrder, PurchaseOrderAdvice, PurchaseOrderLine};
use App\Support\Database\DeadlockRetry;
use App\Support\DecimalQty;
use CommonToolkit\Enums\CurrencyCode;
use CommonToolkit\ValueObjects\Decimal;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Lieferavis (ASN) – Feature 048, E4. Erfasst eine angekündigte Sendung zu einer
 * Bestellung und bucht daraus den Wareneingang gegen die Bestellzeilen
 * ({@see GoodsReceiptService}). Avis und Wareneingang bleiben getrennt: das
 * Erfassen kündigt nur an, das Vereinnahmen bucht Bestand.
 */
class AdviceService {
    public const int SCALE = 4;

    public function __construct(private readonly GoodsReceiptService $receipts) {}

    /**
     * Erfasst ein Lieferavis. `$lines` = Liste aus [PurchaseOrderLine, Menge].
     *
     * @param  list<array{line: PurchaseOrderLine, qty: string}>  $lines
     * @param  array<string, mixed>  $options
     */
    public function announce(PurchaseOrder $order, array $lines, array $options = []): PurchaseOrderAdvice {
        $relevant = array_values(array_filter($lines, fn (array $l): bool => bccomp(DecimalQty::positive($l['qty']), '0', self::SCALE) > 0));
        if ($relevant === []) {
            throw new RuntimeException('Lieferavis ohne Positionen.');
        }

        return DB::transaction(function () use ($order, $relevant, $options): PurchaseOrderAdvice {
            /** @var PurchaseOrderAdvice $advice */
            $advice = $order->advices()->create([
                'organization_id' => $order->organization_id,
                'reference' => $options['reference'] ?? null,
                'carrier' => $options['carrier'] ?? null,
                'tracking' => $options['tracking'] ?? null,
                'expected_at' => $options['expected_at'] ?? null,
                'status' => AdviceStatus::Announced->value,
                'note' => $options['note'] ?? null,
                'created_by' => $options['created_by'] ?? null,
            ]);

            foreach ($relevant as $item) {
                $advice->lines()->create([
                    'organization_id' => $order->organization_id,
                    'purchase_order_line_id' => $item['line']->id,
                    'qty' => DecimalQty::positive($item['qty']),
                ]);
            }

            return $advice;
        });
    }

    /** Schlüssel eines Belegkurses: Währung der Bestellzeile und des Bewertungsbuchs. */
    public static function ratePair(CurrencyCode $line, CurrencyCode $book): string {
        return $line->value . '-' . $book->value;
    }

    /**
     * Kursfelder eines Avis (MVP-1908): eines je Währungspaar, denn eine Sendung wird zu einem Kurs gebucht.
     *
     * @param  array<int, array{book: CurrencyCode, rate: Decimal|null}>  $conversions  {@see GoodsReceiptService::conversions()}
     * @return array<string, array{from: CurrencyCode, to: CurrencyCode, rate: Decimal|null}>
     */
    public function rateFields(PurchaseOrderAdvice $advice, array $conversions): array {
        $fields = [];
        foreach ($advice->lines as $adviceLine) {
            $line = $adviceLine->line;
            $conversion = $line instanceof PurchaseOrderLine ? ($conversions[(int) $line->id] ?? null) : null;
            if ($line instanceof PurchaseOrderLine && $conversion !== null) {
                $fields[self::ratePair($line->currency, $conversion['book'])] = ['from' => $line->currency, 'to' => $conversion['book'], 'rate' => $conversion['rate']];
            }
        }

        return $fields;
    }

    /**
     * Bucht den Wareneingang aus einem Avis gegen die Bestellzeilen.
     *
     * @param  array<string, Decimal|null>  $rates  Belegkurse je {@see ratePair()}; ohne Kurs gilt der Monatskurs
     */
    public function receive(PurchaseOrderAdvice $advice, ?int $actorUserId = null, array $rates = []): PurchaseOrderAdvice {
        return DB::transaction(function () use ($advice, $actorUserId, $rates): PurchaseOrderAdvice {
            // Überlieferung ist zulässig: ein zweiter Lauf buchte sonst alle Zeilen noch einmal.
            $this->lock($advice);
            if (! $advice->status->isOpen()) {
                throw new RuntimeException((string) __('procurement.advice.error.not_open'));
            }

            // Der Kurs gilt nur für das Paar, für das er genannt ist: führt das Buch inzwischen eine andere Währung, greift er nicht.
            $order = $advice->purchaseOrder;
            $conversions = $rates !== [] && $order instanceof PurchaseOrder ? $this->receipts->conversions($order) : [];
            $adviceLines = $advice->lines()->with('line')->orderBy('id')->get();
            $this->receipts->lockFor(array_values($adviceLines->pluck('line')->whereInstanceOf(PurchaseOrderLine::class)->all()));
            foreach ($adviceLines as $adviceLine) {
                $line = $adviceLine->line;
                if ($line instanceof PurchaseOrderLine) {
                    $conversion = $conversions[(int) $line->id] ?? null;
                    $rate = $conversion !== null ? ($rates[self::ratePair($line->currency, $conversion['book'])] ?? null) : null;
                    $this->receipts->receive($line, (string) $adviceLine->qty, actorUserId: $actorUserId, rate: $rate);
                }
            }

            $advice->forceFill(['status' => AdviceStatus::Received])->save();

            return $advice;
        }, DeadlockRetry::ATTEMPTS);
    }

    /** Storniert ein offenes Avis; ein gebuchtes bleibt gebucht — sein Wareneingang steht im Bestand. */
    public function cancel(PurchaseOrderAdvice $advice): PurchaseOrderAdvice {
        return DB::transaction(function () use ($advice): PurchaseOrderAdvice {
            $this->lock($advice);
            if ($advice->status === AdviceStatus::Received) {
                throw new RuntimeException((string) __('procurement.advice.error.received_no_cancel'));
            }
            if ($advice->status->isOpen()) {
                $advice->forceFill(['status' => AdviceStatus::Cancelled])->save();
            }

            return $advice;
        });
    }

    private function lock(PurchaseOrderAdvice $advice): void {
        $locked = $advice->newQueryWithoutScopes()->whereKey($advice->getKey())->lockForUpdate()->firstOrFail();
        $advice->setRawAttributes($locked->getAttributes())->syncOriginal();
    }
}
