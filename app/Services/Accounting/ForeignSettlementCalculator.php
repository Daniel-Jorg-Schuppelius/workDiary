<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ForeignSettlementCalculator.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Enums\Finance\{AccountingEntryStatus, AllocationKind, SettlementKind};
use App\Models\Accounting\{AccountingEntry, AccountingOpenItem, AccountingOpenItemSettlement};
use App\Models\Finance\PaymentAllocation;
use App\Models\Invoicing\{IncomingEInvoice, Invoice};
use App\Models\Platform\Organization;
use App\Models\Travel\Expense;
use CommonToolkit\Enums\{CurrencyCode, RoundingMode};
use CommonToolkit\Helper\Data\NumberHelper;

/**
 * Buchwert und Kursdifferenz einer Zahlung auf einen Beleg in fremder Währung
 * (Feature 187, MVP-2018).
 *
 * Gemindert wird der offene Posten zu dem Kurs, mit dem der Beleg gebucht ist;
 * der letzte Teilbetrag nimmt den ganzen Buchrest, damit keine Rundung offen
 * bleibt. Der Unterschied zum tatsächlich geflossenen Geld ist die
 * Kursdifferenz. Die Umsatzsteuer bleibt unberührt (UStAE 16.4).
 */
final class ForeignSettlementCalculator {
    public function __construct(private readonly OpenItemService $openItems) {}

    /** @return ForeignSettlement|null null, wenn der Beleg auf die Buchwährung lautet */
    public function forPayment(Organization $organization, PaymentAllocation $allocation, CurrencyCode $base): ?ForeignSettlement {
        $target = $allocation->allocatable;
        if (! $target instanceof Invoice && ! $target instanceof IncomingEInvoice && ! $target instanceof Expense) {
            return null;
        }
        $currency = $target->currency ?? $base;
        if ($currency === $base) {
            return null;
        }
        $blocked = static fn (string $reason): ForeignSettlement => ForeignSettlement::blocked($currency, $base, (string) __('accounting.inbox.blocker.' . $reason, ['currency' => $currency->value, 'base' => $base->value]));

        if ($allocation->document_amount === null || $allocation->document_currency !== $currency) {
            return $blocked('document_amount_missing');
        }
        $money = NumberHelper::roundPrecise(NumberHelper::absPrecise(NumberHelper::normalizeDecimalString((string) $allocation->amount)), 2);
        $document = NumberHelper::roundPrecise(NumberHelper::absPrecise(NumberHelper::normalizeDecimalString((string) $allocation->document_amount)), 2);
        $rate = $allocation->exchange_rate !== null ? NumberHelper::normalizeDecimalString((string) $allocation->exchange_rate) : null;
        $receivable = $target instanceof Invoice;

        if (NumberHelper::isNegativePrecise(NumberHelper::normalizeDecimalString((string) $allocation->amount))) {
            return $this->forReturn($allocation, $currency, $base, $document, $money, $rate, $receivable) ?? $blocked('return_without_payment');
        }

        $item = $this->openItem($organization, $target);
        if (! $item instanceof AccountingOpenItem) {
            return $blocked('foreign_document_not_posted');
        }
        if (! $item->isForeignCurrency() || $item->document_currency !== $currency) {
            return $blocked('open_item_without_rate');
        }

        [$openBook, $openDocument] = $this->openAfterDrafts($item, $allocation);
        if ($allocation->kind !== AllocationKind::Skonto) {
            [$openBook, $openDocument] = $this->withRetention($item, $document, $openBook, $openDocument);
        }
        if (NumberHelper::comparePrecise($document, $openDocument, 2) > 0) {
            return ForeignSettlement::blocked($currency, $base, (string) __('accounting.inbox.blocker.exceeds_open_item', [
                'open' => NumberHelper::toGermanFormat($openDocument, 2) . ' ' . $currency->value,
            ]));
        }
        $book = NumberHelper::comparePrecise($document, $openDocument, 2) === 0
            ? $openBook
            : NumberHelper::dividePrecise(NumberHelper::multiplyPrecise($openBook, $document, 4), $openDocument, 2, RoundingMode::HalfUp);

        // Skonto ist kein Geldfluss: Es mindert den Posten zum Buchkurs, ohne Kursdifferenz.
        $difference = $allocation->kind === AllocationKind::Skonto ? '0.00' : $this->difference($money, $book, $receivable);

        return new ForeignSettlement($currency, $base, $document, $book, $difference, $rate);
    }

    /**
     * Was die Zahlung über den offenen Rest hinaus bringt, kann ein ausgezahlter
     * Einbehalt sein: Er zählt so weit mit, wie die Zahlung reicht.
     *
     * @param  numeric-string  $document
     * @param  numeric-string  $openBook
     * @param  numeric-string  $openDocument
     * @return array{0: numeric-string, 1: numeric-string} Buchwert und Belegbetrag
     */
    private function withRetention(AccountingOpenItem $item, string $document, string $openBook, string $openDocument): array {
        foreach (NumberHelper::comparePrecise($document, $openDocument, 2) > 0 ? $this->openItems->retained($item) : [] as $rest) {
            $retained = $rest['document']?->getAmount() ?? '0.00';
            $part = NumberHelper::minPrecise(NumberHelper::subtractPrecise($document, $openDocument, 2), $retained);
            if (NumberHelper::comparePrecise($part, '0.00', 2) <= 0) {
                continue;
            }
            $openBook = NumberHelper::addPrecise($openBook, NumberHelper::comparePrecise($part, $retained, 2) === 0
                ? $rest['book']->getAmount()
                : NumberHelper::dividePrecise(NumberHelper::multiplyPrecise($rest['book']->getAmount(), $part, 4), $retained, 2, RoundingMode::HalfUp), 2);
            $openDocument = NumberHelper::addPrecise($openDocument, $part, 2);
        }

        return [$openBook, $openDocument];
    }

    /** Der Posten, den die Zahlung mindert: der noch offene, sonst der jüngste des Belegs. */
    public function openItem(Organization $organization, Invoice|IncomingEInvoice|Expense $target): ?AccountingOpenItem {
        $query = AccountingOpenItem::query()
            ->where('organization_id', $organization->id)
            ->where('source_type', $target->getMorphClass())
            ->where('source_id', $target->getKey());

        return (clone $query)->stillOpen()->orderBy('due_date')->orderBy('id')->first()
            ?? $query->orderByDesc('id')->first();
    }

    /**
     * Rückläufer: genau die Werte der zurückgegebenen Zahlung, mit umgekehrter
     * Kursdifferenz — sonst bliebe nach Zahlung und Rückgabe ein Kursrest stehen.
     *
     * @param  numeric-string  $document
     * @param  numeric-string  $money
     * @param  numeric-string|null  $rate
     */
    private function forReturn(PaymentAllocation $allocation, CurrencyCode $currency, CurrencyCode $base, string $document, string $money, ?string $rate, bool $receivable): ?ForeignSettlement {
        if (preg_match('/^RET#(\d+)\b/', (string) $allocation->note, $match) !== 1) {
            return null;
        }
        $settlement = AccountingOpenItemSettlement::query()
            ->where('organization_id', $allocation->organization_id)
            ->where('payment_allocation_id', (int) $match[1])
            ->where('kind', SettlementKind::Payment->value)
            ->whereNotIn('id', AccountingOpenItemSettlement::query()
                ->where('organization_id', $allocation->organization_id)
                ->whereNotNull('reverses_settlement_id')
                ->select('reverses_settlement_id'))
            ->latest('id')
            ->first();
        $book = $settlement?->amount?->getAmount();
        if ($book === null) {
            return null;
        }

        return new ForeignSettlement($currency, $base, $document, $book, NumberHelper::negatePrecise($this->difference($money, $book, $receivable)), $rate);
    }

    /**
     * Offener Rest nach den Zahlungen, deren Buchung noch auf die Freigabe wartet:
     * Zwei Entwürfe dürfen nicht beide den ganzen Rest nehmen.
     *
     * @return array{0: numeric-string, 1: numeric-string} Buchwert und Belegbetrag
     */
    private function openAfterDrafts(AccountingOpenItem $item, PaymentAllocation $allocation): array {
        $book = $item->open_amount?->getAmount() ?? '0.00';
        $document = $item->document_open_amount?->getAmount() ?? '0.00';

        $others = PaymentAllocation::query()
            ->where('organization_id', $allocation->organization_id)
            ->where('allocatable_type', $allocation->allocatable_type)
            ->where('allocatable_id', $allocation->allocatable_id)
            ->whereKeyNot($allocation->getKey())
            ->where('amount', '>', 0)
            ->pluck('id');
        if ($others->isEmpty()) {
            return [$book, $document];
        }
        $drafts = AccountingEntry::query()
            ->where('organization_id', $allocation->organization_id)
            ->where('source_type', $allocation->getMorphClass())
            ->whereIn('source_id', $others)
            ->whereIn('status', [AccountingEntryStatus::Draft->value, AccountingEntryStatus::Ready->value])
            ->get();
        foreach ($drafts as $draft) {
            $waiting = ((array) $draft->snapshot)[ForeignSettlement::SNAPSHOT_KEY] ?? null;
            if (! is_array($waiting) || ! is_string($waiting['book_amount'] ?? null) || ! is_string($waiting['document_amount'] ?? null)) {
                continue;
            }
            $book = NumberHelper::subtractPrecise($book, NumberHelper::normalizeDecimalString($waiting['book_amount']), 2);
            $document = NumberHelper::subtractPrecise($document, NumberHelper::normalizeDecimalString($waiting['document_amount']), 2);
        }

        return [NumberHelper::maxPrecise($book, '0.00'), NumberHelper::maxPrecise($document, '0.00')];
    }

    /**
     * @param  numeric-string  $money
     * @param  numeric-string  $book
     * @return numeric-string
     */
    private function difference(string $money, string $book, bool $receivable): string {
        return $receivable ? NumberHelper::subtractPrecise($money, $book, 2) : NumberHelper::subtractPrecise($book, $money, 2);
    }
}
