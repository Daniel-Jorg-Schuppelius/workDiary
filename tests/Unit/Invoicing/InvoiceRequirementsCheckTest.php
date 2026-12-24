<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : InvoiceRequirementsCheckTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Unit\Invoicing;

use App\Services\Invoicing\InvoicePdfImportService;
use App\Services\Invoicing\Requirements\{IncomingInvoiceRequirements, InvoiceRequirementsCheck};
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pflichtangaben einer Rechnung (Feature 208, MVP-2079): die eingefrorenen
 * Fälle unter tests/Fixtures/invoice-requirements und Einzelregeln. Alle
 * Texte, Namen und Nummern sind erfunden.
 */
final class InvoiceRequirementsCheckTest extends TestCase {
    private const array OWN = [
        'name' => 'Musterfirma GmbH', 'street' => 'Hauptstraße 1', 'zip' => '10115', 'city' => 'Berlin',
        'country' => 'DE', 'vat_id' => 'DE271828180', 'tax_number' => '',
    ];

    /** @return array<string, mixed> */
    private static function fixture(): array {
        return require dirname(__DIR__, 2) . '/Fixtures/invoice-requirements/cases.php';
    }

    /** @return iterable<string, array{0: string}> */
    public static function cases(): iterable {
        foreach (array_keys(self::fixture()['cases']) as $name) {
            yield (string) $name => [(string) $name];
        }
    }

    #[DataProvider('cases')]
    public function test_frozen_case(string $name): void {
        $fixture = self::fixture();
        $case = $fixture['cases'][$name];
        $fields = IncomingInvoiceRequirements::fieldsOf((new InvoicePdfImportService)->analyzeText($case['text']));

        $result = InvoiceRequirementsCheck::analyze($case['text'], $fields, $fixture['organization']);

        $this->assertSame($case['scope'], $result['scope']);
        $this->assertSame($case['scope_reason'] ?? null, $result['scope_reason']);
        $items = array_column($result['items'], null, 'key');
        $this->assertSame($case['items'], array_map(static fn (array $item): string => $item['status'], $items));
        foreach ($case['values'] ?? [] as $key => $value) {
            $actual = $items[$key]['value'];
            $this->assertSame($value, is_array($actual) && isset($actual['amount']) ? $actual['amount'] : $actual, $key);
        }
        foreach ($case['notes'] ?? [] as $key => $note) {
            $this->assertSame($note, $items[$key]['note'], $key);
        }
        $this->assertSame($case['transition'], $result['transition']);
    }

    public function test_values_from_ai_or_order_reference_are_uncertain(): void {
        $text = "Beispiel Bürotechnik GmbH · Lindenweg 4 · 34117 Kassel\nAuftragsnummer: A-77\n2 Stk. Toner 100,00\nGesamtbetrag 476,00 EUR\nzzgl. 19 % USt 76,00 EUR";
        $result = InvoiceRequirementsCheck::analyze($text, [
            'number' => 'A-77', 'number_hint' => 'order_reference', 'issued_on' => '2026-12-15', 'net' => '400.00',
            'tax' => '76.00', 'gross' => '476.00', 'tax_rate' => '19.00', 'ai' => ['issued_on', 'net'],
        ], self::OWN);
        $items = array_column($result['items'], null, 'key');

        $this->assertSame(['uncertain', 'order_reference'], [$items['invoice_number']['status'], $items['invoice_number']['note']]);
        $this->assertSame(['uncertain', 'ai'], [$items['issue_date']['status'], $items['issue_date']['note']]);
        $this->assertSame(['uncertain', 'ai'], [$items['net_by_rate']['status'], $items['net_by_rate']['note']]);
    }

    public function test_zero_tax_without_exemption_and_several_rates_without_breakdown(): void {
        $zero = InvoiceRequirementsCheck::analyze("Rechnung\nGesamtbetrag 400,00 EUR\nUSt 0,00 EUR", [
            'net' => '400.00', 'tax' => '0.00', 'gross' => '400.00',
        ], self::OWN);
        $this->assertSame(['missing', 'zero_tax'], [array_column($zero['items'], null, 'key')['tax']['status'], array_column($zero['items'], null, 'key')['tax']['note']]);

        $mixed = InvoiceRequirementsCheck::analyze("Rechnung\n19 % USt 38,00\n7 % USt 14,00\nGesamtbetrag 452,00 EUR", [
            'net' => '400.00', 'tax' => '52.00', 'gross' => '452.00', 'tax_rate' => '19.00',
        ], self::OWN);
        $this->assertSame('several_rates', array_column($mixed['items'], null, 'key')['net_by_rate']['note']);
    }

    public function test_recipient_compares_against_master_data(): void {
        $moved = InvoiceRequirementsCheck::analyze("Beispiel Bürotechnik GmbH · Lindenweg 4 · 34117 Kassel\n\nMusterfirma GmbH\nNebenweg 8\n10115 Berlin", ['gross' => '476.00'], self::OWN);
        $this->assertSame(['uncertain', 'address_differs'], [array_column($moved['items'], null, 'key')['recipient']['status'], array_column($moved['items'], null, 'key')['recipient']['note']]);

        $nameOnly = InvoiceRequirementsCheck::analyze("Beispiel Bürotechnik GmbH · Lindenweg 4 · 34117 Kassel\nLieferung an Musterfirma", ['gross' => '476.00'], self::OWN);
        $this->assertSame('address_missing', array_column($nameOnly['items'], null, 'key')['recipient']['note']);

        $withoutAddress = InvoiceRequirementsCheck::analyze("Beispiel Bürotechnik GmbH · Lindenweg 4 · 34117 Kassel\n\nMusterfirma GmbH\nHauptstraße 1\n10115 Berlin", ['gross' => '476.00'], [...self::OWN, 'street' => '', 'zip' => '', 'city' => '']);
        $this->assertSame(['found', 'no_master_address'], [array_column($withoutAddress['items'], null, 'key')['recipient']['status'], array_column($withoutAddress['items'], null, 'key')['recipient']['note']]);
    }

    /** Bausteine aus dem Toolkit (MVP-2115): Land hinter dem Ort, Straße in der PLZ-Zeile, Beschriftung „Steuer-Nummer“. */
    public function test_swiss_sender_line_street_on_the_zip_line_and_spelled_out_tax_number_label(): void {
        $swiss = InvoiceRequirementsCheck::analyze("Beispiel Werkzeug AG · Seestrasse 3 · 8000 Zürich · Schweiz\n\nMusterfirma GmbH\nHauptstraße 1\n10115 Berlin\nRechnung", ['gross' => '476.00'], self::OWN);
        $supplier = array_column($swiss['items'], null, 'key')['supplier'];
        $this->assertSame(['found', 'Beispiel Werkzeug AG, Seestrasse 3, 8000 Zürich'], [$supplier['status'], $supplier['value']]);

        $zipLine = InvoiceRequirementsCheck::analyze("Beispiel Bürotechnik GmbH\nLindenweg 4, 34117 Kassel\n\nMusterfirma GmbH\nHauptstraße 1\n10115 Berlin\nSteuer-Nummer: 21/815/08150", ['gross' => '476.00'], self::OWN);
        $items = array_column($zipLine['items'], null, 'key');
        $this->assertSame(['found', 'Beispiel Bürotechnik GmbH, Lindenweg 4, 34117 Kassel'], [$items['supplier']['status'], $items['supplier']['value']]);
        $this->assertSame(['found', '21/815/08150'], [$items['tax_id']['status'], $items['tax_id']['value']]);
    }

    public function test_only_own_tax_id_does_not_count_for_the_supplier(): void {
        $result = InvoiceRequirementsCheck::analyze("Rechnung\nIhre USt-IdNr.: DE271828180\nGesamtbetrag 476,00 EUR", ['gross' => '476.00'], self::OWN);
        $taxId = array_column($result['items'], null, 'key')['tax_id'];

        $this->assertSame(['missing', 'only_own'], [$taxId['status'], $taxId['note']]);
    }

    public function test_foreign_currency_up_to_250_keeps_the_full_list(): void {
        $result = InvoiceRequirementsCheck::analyze("Invoice\nTotal 200.00 USD", ['gross' => '200.00', 'currency' => 'USD'], self::OWN);

        $this->assertSame([InvoiceRequirementsCheck::SCOPE_FULL, 'currency'], [$result['scope'], $result['scope_reason']]);
        $this->assertNull($result['transition']);
    }

    public function test_transition_falls_back_to_issue_date_and_skips_small_amounts(): void {
        $text = "Beispiel Bürotechnik GmbH · Lindenweg 4 · 34117 Kassel\nUSt-IdNr.: DE123456788\nRechnung";
        $large = InvoiceRequirementsCheck::analyze($text, ['gross' => '476.00', 'issued_on' => '2027-03-01'], self::OWN);
        $this->assertSame(['level' => 'notice', 'year' => 2027, 'basis' => 'issue_date'], $large['transition']);

        $small = InvoiceRequirementsCheck::analyze($text, ['gross' => '250.00', 'issued_on' => '2028-03-01'], self::OWN);
        $this->assertSame(InvoiceRequirementsCheck::SCOPE_SMALL_AMOUNT, $small['scope']);
        $this->assertNull($small['transition']);
    }
}
