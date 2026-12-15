<?php
/*
 * Created on   : Sun Aug 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : VatFieldBreakdownService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Accounting\Filing;

use App\Enums\Finance\{OpenItemDirection, SettlementKind, TaxCodeDirection};
use App\Models\Accounting\{AccountingEntry, AccountingEntryLine, AccountingOpenItemSettlement, AccountingTaxCode};
use App\Models\Platform\Organization;
use App\Services\Accounting\Reports\AbstractAccountingReportBuilder;
use App\Services\Accounting\TaxationMethodResolver;
use App\Support\Query\DateRange;
use Carbon\CarbonImmutable;
use CommonToolkit\Enums\RoundingMode;
use CommonToolkit\Helper\Data\NumberHelper;
use CommonToolkit\ValueObjects\Money;

/**
 * Aufteilung nach den Kennziffern der Voranmeldung (Feature 125, MVP-688).
 *
 * Die Zuordnung kommt vom Steuerkennzeichen der Buchungszeile. Es steht
 * entweder an der Nettozeile (Handbuchung: Zeilenbetrag = Grundlage,
 * `tax_amount` = Steuer) oder an der Steuerzeile (Inbox-Vorschläge: Zeile =
 * Steuer, Grundlage aus dem Satz) — beide Formen werden gelesen. Zeilen mit
 * Steuerkennzeichen, aber ohne Kennziffer, landen als **Klärungsfall** in der
 * Liste — nicht in einer Sammelzeile, die niemand mehr aufdröseln kann.
 *
 * Ein Kennzeichen der Steuerschuld des Empfängers (§ 13b UStG,
 * innergemeinschaftlicher Erwerb, MVP-1621) steht an der Aufwandszeile: Die
 * Grundlage geht in ihre Kennziffer (46/84/89/93), die Steuer in die
 * Kennziffer der Umsatzsteuer (47/85) und zugleich in die der Vorsteuer (67/61).
 *
 * Bei Ist-Versteuerung zählen Umsätze mit Steuer mit der Vereinnahmung, aus
 * derselben Auswahl wie die vereinnahmte Steuer der Vorschau (MVP-2029).
 * Steuerfreie und nicht steuerbare Umsätze, Vorsteuer und die Steuer des
 * Leistungsempfängers bleiben bei der Buchung des Belegs.
 *
 * Uneinbringlichkeit (§ 17 Abs. 2 Nr. 1 UStG, MVP-2030): Eine Ausbuchung mindert
 * die Kennziffer des Umsatzes bzw. der Vorsteuer wie jede Berichtigung und
 * steht zusätzlich in Kennziffer 50 (Bemessungsgrundlage) bzw. 37 (Vorsteuer),
 * als positiver Betrag. Saldiert wird je Posten im Zeitraum: Eine stornierte
 * Ausbuchung hebt die eigene auf, die Wiederaufnahme einer früheren mindert
 * nichts. Steuerschuld des Empfängers zählt dort nicht.
 *
 * Ausgewiesen werden Bemessungsgrundlagen und Steuerbeträge, nicht der
 * amtliche Vordruck: Der Abgleich mit der Erklärung bleibt Sache der
 * Steuerberatung.
 */
class VatFieldBreakdownService extends AbstractAccountingReportBuilder {
    private const string BAD_DEBT_BASE_FIELD = '50';

    private const string BAD_DEBT_INPUT_TAX_FIELD = '37';

    public function __construct(private readonly TaxationMethodResolver $taxation) {}

    /**
     * @return array{fields: list<array<string, mixed>>, unclear: list<string>}
     */
    public function forRange(Organization $organization, CarbonImmutable $from, CarbonImmutable $to): array {
        $booked = AccountingEntryLine::query()
            ->where('accounting_entry_lines.organization_id', $organization->id)
            ->whereNotNull('accounting_tax_code_id')
            ->whereHas('entry', fn ($query) => $query
                ->whereIn('status', self::POSTED)
                ->whereBetween('booked_on', DateRange::days($from, $to)))
            ->with('taxCode')
            ->get();

        // Bei Ist-Versteuerung entsteht die Steuer mit der Vereinnahmung (§ 13 Abs. 1 Nr. 1 Buchst. b
        // UStG). Steuerfreie Umsätze meldet die Voranmeldung im Zeitraum der Leistung bzw. Rechnung (§ 18b UStG).
        $received = $this->taxation->at($organization, $to)->followsPayments();
        $rows = [];
        foreach ($booked as $line) {
            if (! $received || $line->taxCode?->direction !== TaxCodeDirection::Output) {
                $rows[] = ['line' => $line, 'flow' => null];
            }
        }
        $writeOffs = $this->writeOffItems($organization, $from, $to);
        if (! $received) {
            return $this->breakdown($rows, $writeOffs);
        }

        $codes = AccountingTaxCode::query()->where('organization_id', $organization->id)->get()->keyBy('id');
        foreach ($this->moneyFlow($organization, $from, $to, OpenItemDirection::Receivable)['entries'] as $flow) {
            foreach ($flow['entry']->lines as $line) {
                $code = $line->accounting_tax_code_id === null ? null : $codes->get((int) $line->accounting_tax_code_id);
                if ($code?->direction === TaxCodeDirection::Output) {
                    $rows[] = ['line' => $line->setRelation('taxCode', $code), 'flow' => $flow];
                }
            }
        }

        return $this->breakdown($rows, $writeOffs);
    }

    /**
     * Festgeschriebene Buchungen von Ausbuchungen und ihren Stornos im Zeitraum ⇒ Posten.
     *
     * @return array<int, int>
     */
    private function writeOffItems(Organization $organization, CarbonImmutable $from, CarbonImmutable $to): array {
        return AccountingOpenItemSettlement::query()
            ->where('organization_id', $organization->id)
            ->whereHas('entry', fn ($query) => $query
                ->whereIn('status', self::POSTED)
                ->whereBetween('booked_on', DateRange::days($from, $to)))
            ->where(fn ($query) => $query
                ->where('kind', SettlementKind::WriteOff->value)
                ->orWhere(fn ($reversal) => $reversal
                    ->where('kind', SettlementKind::Reversal->value)
                    ->whereHas('reversedSettlement', fn ($former) => $former->where('kind', SettlementKind::WriteOff->value))))
            ->pluck('accounting_open_item_id', 'accounting_entry_id')
            ->map(fn ($itemId): int => (int) $itemId)
            ->all();
    }

    /**
     * @param  list<array{line: AccountingEntryLine, flow: array{entry: AccountingEntry, part: ?Money, whole: ?Money, reversal: bool}|null}>  $rows  `flow` null: die Zeile zählt ganz
     * @param  array<int, int>  $writeOffs  Buchung einer Ausbuchung oder ihres Stornos ⇒ Posten
     * @return array{fields: list<array<string, mixed>>, unclear: list<string>}
     */
    private function breakdown(array $rows, array $writeOffs = []): array {
        /** @var array<string, array{field: string, base: numeric-string, tax: numeric-string, direction: string}> $fields */
        $fields = [];
        $unclear = [];
        /** @var array<int, array{base: numeric-string, tax: numeric-string}> $badDebts Posten ⇒ Änderung im Zeitraum, negativ = Minderung */
        $badDebts = [];

        // Je Buchung zählt ein Kennzeichen in genau einer Form: Steht es an einer
        // Nettozeile, ist eine Steuerzeile mit demselben Kennzeichen schon enthalten.
        $netForm = [];
        foreach ($rows as ['line' => $line]) {
            $code = $line->taxCode;
            if ($code instanceof AccountingTaxCode && ! $this->isTaxLine($line, $code)) {
                $netForm[$line->accounting_entry_id . ':' . $code->id] = true;
            }
        }

        foreach ($rows as ['line' => $line, 'flow' => $flow]) {
            $code = $line->taxCode;
            if (! $code instanceof AccountingTaxCode) {
                continue;
            }
            if ($this->isTaxLine($line, $code) && isset($netForm[$line->accounting_entry_id . ':' . $code->id])) {
                continue;
            }

            $isInput = $code->direction->basedOnDebit();

            // Bemessungsgrundlage: der Netto-Anteil der Zeile. Die Steuer steht
            // in `tax_amount`, den Rest trägt die Zeile selbst. Haben − Soll
            // für Ausgangsumsätze, Soll − Haben für Vorsteuerfälle.
            $signed = $line->signedAmount();
            $base = ($isInput ? $signed : $signed->negated())->getAmount();
            $tax = $line->tax_amount?->getAmount() ?? '0.00';

            // Ältere Buchungen aus der Inbox tragen das Kennzeichen an der Steuerzeile
            // (Regelrolle Umsatz-/Vorsteuer): Die Zeile IST dann die Steuer, ihr
            // Betrag wäre als Bemessungsgrundlage falsch. Die Grundlage wird aus
            // Steuer und Satz zurückgerechnet — Festbuchungen bleiben unberührt.
            if ($this->isTaxLine($line, $code)) {
                $tax = $line->tax_amount?->getAmount() ?? $base;
                $base = NumberHelper::isZeroPrecise((string) $code->rate)
                    ? '0.00'
                    : NumberHelper::dividePrecise(NumberHelper::multiplyPrecise($tax, '100', 2), (string) $code->rate, 2, RoundingMode::HalfUp);
            }

            if ($flow !== null) {
                $base = $this->flowShare($base, $flow);
                $tax = $this->flowShare($tax, $flow);
            }

            $itemId = $writeOffs[(int) $line->accounting_entry_id] ?? null;
            if ($itemId !== null && in_array($code->direction, [TaxCodeDirection::Output, TaxCodeDirection::Input], true)) {
                $badDebts[$itemId] ??= ['base' => '0.00', 'tax' => '0.00'];
                $badDebts[$itemId] = $code->direction === TaxCodeDirection::Output
                    ? ['base' => NumberHelper::addPrecise($badDebts[$itemId]['base'], $base, 2), 'tax' => $badDebts[$itemId]['tax']]
                    : ['base' => $badDebts[$itemId]['base'], 'tax' => NumberHelper::addPrecise($badDebts[$itemId]['tax'], $tax, 2)];
            }

            if ($code->ustva_base_field === null && $code->ustva_tax_field === null && $code->ustva_input_tax_field === null) {
                $unclear[$code->code] = (string) __('accounting.filing.fields.unclear', ['code' => $code->code . ' — ' . $code->name]);

                continue;
            }

            $selfAssessed = $code->direction === TaxCodeDirection::SelfAssessed;
            $slots = [
                [$code->ustva_base_field, $base, 'base', $selfAssessed ? 'output' : null],
                [$code->ustva_tax_field, $tax, 'tax', $selfAssessed ? 'output' : null],
                [$selfAssessed ? $code->ustva_input_tax_field : null, $tax, 'tax', 'input'],
            ];
            foreach ($slots as [$field, $value, $slot, $direction]) {
                if ($field === null || $field === '') {
                    continue;
                }

                $fields[$field] ??= [
                    'field' => $field,
                    'base' => '0.00',
                    'tax' => '0.00',
                    'direction' => $direction ?? ($isInput ? 'input' : 'output'),
                ];
                $fields[$field][$slot] = NumberHelper::addPrecise($fields[$field][$slot], $value, 2);
            }
        }

        $reduced = ['base' => '0.00', 'tax' => '0.00'];
        foreach ($badDebts as $change) {
            foreach (['base', 'tax'] as $slot) {
                if (NumberHelper::isNegativePrecise($change[$slot])) {
                    $reduced[$slot] = NumberHelper::subtractPrecise($reduced[$slot], $change[$slot], 2);
                }
            }
        }
        if (! NumberHelper::isZeroPrecise($reduced['base'])) {
            $fields[self::BAD_DEBT_BASE_FIELD] = ['field' => self::BAD_DEBT_BASE_FIELD, 'base' => $reduced['base'], 'tax' => '0.00', 'direction' => 'output'];
        }
        if (! NumberHelper::isZeroPrecise($reduced['tax'])) {
            $fields[self::BAD_DEBT_INPUT_TAX_FIELD] = ['field' => self::BAD_DEBT_INPUT_TAX_FIELD, 'base' => '0.00', 'tax' => $reduced['tax'], 'direction' => 'input'];
        }

        ksort($fields);

        return ['fields' => array_values($fields), 'unclear' => array_values($unclear)];
    }

    /** Zeile auf einem Steuerkonto ihres Kennzeichens — die ältere Form der Inbox-Buchungen. */
    private function isTaxLine(AccountingEntryLine $line, AccountingTaxCode $code): bool {
        return $code->isTaxAccount((int) $line->accounting_account_id);
    }
}
