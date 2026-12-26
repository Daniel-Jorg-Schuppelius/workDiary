<?php
/*
 * Created on   : Wed Jul 08 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DatevMasterDataExporter.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Finance\Datev;

use App\Models\Customer\Customer;
use App\Models\Platform\Organization;
use App\Models\Travel\ExpenseCategory;
use App\Services\Billing\FinancialFormatsSupport;
use App\Support\Tz;
use CommonToolkit\Entities\CSV\DataLine;
use CommonToolkit\FinancialFormats\Builders\DATEV\V700\{DebitorsCreditorsDocumentBuilder, GLAccountDescriptionDocumentBuilder};
use CommonToolkit\FinancialFormats\Entities\DATEV\Header\{DebitorsCreditorsHeaderLine, GLAccountDescriptionHeaderLine};
use CommonToolkit\FinancialFormats\Enums\DATEV\HeaderFields\V700\{DebitorsCreditorsHeaderField as Field, GLAccountDescriptionHeaderField, MetaHeaderField as MetaField};
use CommonToolkit\FinancialFormats\Generators\DATEV\DatevDocumentGenerator;

/**
 * DATEV-EXTF-Stammdatenexport Kategorie 16 (Nachtrag 045a, AR §5):
 * Debitoren aus dem Kundenstamm über den Kategorie-16-Writer des
 * php-financial-formats-Toolkits (DebitorsCreditorsDocumentBuilder,
 * Formatversion 5/V700, CP1252/CRLF/Semikolon, volle Spaltenzahl je Zeile).
 * Das Debitorenkonto folgt der bestehenden Buchungsstapel-Logik
 * ({@see DatevBookingConfig::debtorAccountFor()} — explizite debtor_no vor
 * Nummernkreis-Basis + Kunden-ID).
 *
 * MVP-334 (Bauturbo A15) ergänzt die Sachkonten-Beistellung: Kategorie 20
 * (Kontenbeschriftungen, Formatversion 3) über den GLAccountDescription-
 * Builder — beigestellt werden alle im Buchungsstapel verwendeten Sachkonten
 * (Erlöskonten + Aufwandskonten je Spesenkategorie) mit Beschriftung.
 */
final class DatevMasterDataExporter {
    /**
     * @return array{csv: string, count: int}
     */
    public function generateDebtors(Organization $organization, DatevBookingConfig $config): array {
        FinancialFormatsSupport::ensureAvailable();

        $fieldHeader = DebitorsCreditorsHeaderLine::createV700();

        $builder = new DebitorsCreditorsDocumentBuilder;
        // Der Builder-Default-MetaHeader trägt noch Buchungsstapel-Werte
        // (Kategorie 21) — für Stammdaten explizit Kategorie 16,
        // Formatname "Debitoren/Kreditoren", Formatversion 5 setzen
        // (AR §5; Toolkit-Default als Klasse-C-Fix im Schwester-Repo notiert).
        $metaHeader = new \CommonToolkit\FinancialFormats\Entities\DATEV\MetaHeaderLine(
            new \CommonToolkit\FinancialFormats\Entities\DATEV\Header\V700\MetaHeaderDefinition,
        );
        $metaHeader->set(MetaField::Formatkategorie, 16);
        $metaHeader->set(MetaField::Formatname, 'Debitoren/Kreditoren');
        $metaHeader->set(MetaField::Formatversion, 5);
        $metaHeader->set(MetaField::ErzeugtAm, Tz::now()->format('YmdHis') . '000');
        $builder->setMetaHeader($metaHeader);
        $builder->setFieldHeader($fieldHeader);
        $builder->setClient($config->advisorNumber, $config->clientNumber);
        // DATEV-Bezeichnung: max. 30 Zeichen, nur \w.-/ und Leerzeichen —
        // Firmennamen (Kommata!) sind hier nicht zulässig.
        $builder->setDescription('Debitorenstammdaten');

        $customers = Customer::query()
            ->where('organization_id', $organization->id)
            ->orderBy('id')
            ->get();

        foreach ($customers as $customer) {
            $builder->addDataLine($this->debtorLine($fieldHeader, $config, $customer));
        }

        $document = $builder->build();
        $csv = (new DatevDocumentGenerator)->generate($document, ';', '"', null, $config->encoding);

        return ['csv' => $csv, 'count' => $customers->count()];
    }

    /**
     * Sachkonten-Beistellung (MVP-334): alle im Export verwendeten Sachkonten
     * (Erlöskonto Standard/steuerfrei + Aufwandskonten des Spesenkategorie-
     * Mappings) als EXTF Kategorie 20 „Kontenbeschriftungen" (Formatversion 3).
     * Dublettenfrei je Kontonummer; die Beschriftung stammt aus der Rolle bzw.
     * dem Kategorienamen.
     *
     * @return array{csv: string, count: int}
     */
    public function generateGlAccounts(Organization $organization, DatevBookingConfig $config): array {
        FinancialFormatsSupport::ensureAvailable();

        $accounts = [];
        $add = static function (string $account, string $label) use (&$accounts): void {
            $account = trim($account);
            if ($account !== '' && ! isset($accounts[$account])) {
                $accounts[$account] = $label;
            }
        };

        $add($config->revenueAccount, 'Erlöse');
        $add($config->taxFreeRevenueAccount, 'Erlöse steuerfrei');

        if ($config->expenseAccounts !== []) {
            $categories = ExpenseCategory::query()
                ->whereIn('id', array_keys($config->expenseAccounts))
                ->get()
                ->keyBy('id');

            foreach ($config->expenseAccounts as $categoryId => $mapping) {
                $label = (string) ($categories[$categoryId]->label ?? ('Aufwand Kategorie ' . $categoryId));
                $add($mapping['account'], $label);
            }
        }

        $builder = new GLAccountDescriptionDocumentBuilder;
        // Builder-Default-MetaHeader trägt Buchungsstapel-Werte (Kategorie 21)
        // — für Sachkonten explizit Kategorie 20, Formatname
        // "Kontenbeschriftungen", Formatversion 3 setzen (Muster Kategorie 16).
        $metaHeader = new \CommonToolkit\FinancialFormats\Entities\DATEV\MetaHeaderLine(
            new \CommonToolkit\FinancialFormats\Entities\DATEV\Header\V700\MetaHeaderDefinition,
        );
        $metaHeader->set(MetaField::Formatkategorie, 20);
        $metaHeader->set(MetaField::Formatname, 'Kontenbeschriftungen');
        $metaHeader->set(MetaField::Formatversion, 3);
        $metaHeader->set(MetaField::ErzeugtAm, Tz::now()->format('YmdHis') . '000');
        $builder->setMetaHeader($metaHeader);
        $fieldHeader = GLAccountDescriptionHeaderLine::createV700();
        $builder->setFieldHeader($fieldHeader);
        $builder->setClient($config->advisorNumber, $config->clientNumber);
        $builder->setDescription('Sachkontenbeschriftungen');

        foreach ($accounts as $account => $label) {
            $line = new DatevLine($fieldHeader);
            $line->set(GLAccountDescriptionHeaderField::Konto, (string) $account);
            $line->set(GLAccountDescriptionHeaderField::Kontenbeschriftung, $label, 40); // DATEV: max. 40 Zeichen
            $builder->addDataLine($line->toDataLine());
        }

        $document = $builder->build();
        $csv = (new DatevDocumentGenerator)->generate($document, ';', '"', null, $config->encoding);

        return ['csv' => $csv, 'count' => count($accounts)];
    }

    private function debtorLine(DebitorsCreditorsHeaderLine $fieldHeader, DatevBookingConfig $config, Customer $customer): DataLine {
        $line = new DatevLine($fieldHeader);

        $companyName = $customer->displayLabel();
        $line->set(Field::Konto, $config->debtorAccountFor($customer));
        $line->set(Field::NameUnternehmen, $companyName, 50);
        $line->set(Field::Adressattyp, '2'); // Unternehmen (natürliche Personen pflegt DATEV-seitig der Berater)
        $line->set(Field::Kurzbezeichnung, $companyName, 15);

        // Toolkit statt Regex (Vollscan 2026-08-23, C21): VatNumber normalisiert
        // und prüft das Format; strict=false, weil DATEV auch ohne
        // Prüfziffern-Validierung importiert (die Regex tat das auch nicht).
        $vat = \CommonToolkit\ValueObjects\VatNumber::tryFrom((string) ($customer->vat_id ?? ''), strict: false);
        if ($vat !== null) {
            $line->set(Field::EULand, $vat->getCountryCode());
            $line->set(Field::EUUStID, $vat->getNationalNumber());
        }

        if (trim((string) $customer->address_street) !== '') {
            $line->set(Field::Adressart, 'STR');
            $line->set(Field::Strasse, $customer->address_street, 36);
            $line->set(Field::Postleitzahl, $customer->address_zip, 10);
            $line->set(Field::Ort, $customer->address_city, 30);
            $line->set(Field::Land, strtoupper($customer->country ?? 'DE'), 2);
        }

        $line->set(Field::Kundennummer, $customer->number, 15);

        return $line->toDataLine();
    }
}
