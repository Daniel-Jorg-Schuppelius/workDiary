<?php
/*
 * Created on   : Sun Jun 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DatevBookingAdapter.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Finance\Datev;

use App\Models\Finance\DatevBookingBatch;
use App\Services\Billing\FinancialFormatsSupport;
use App\Services\Finance\DatevBookingException;
use App\Support\Tz;
use CommonToolkit\Entities\CSV\DataLine;
use CommonToolkit\FinancialFormats\Builders\DATEV\V700\BookingDocumentBuilder;
use CommonToolkit\FinancialFormats\Entities\DATEV\Header\BookingBatchHeaderLine;
use CommonToolkit\FinancialFormats\Entities\DATEV\Header\V700\MetaHeaderDefinition;
use CommonToolkit\FinancialFormats\Entities\DATEV\MetaHeaderLine;
use CommonToolkit\FinancialFormats\Enums\DATEV\HeaderFields\V700\{BookingBatchHeaderField as F, MetaHeaderField};
use CommonToolkit\FinancialFormats\Generators\DATEV\DatevDocumentGenerator;
use CommonToolkit\FinancialFormats\Parsers\DatevDocumentParser;
use CommonToolkit\Helper\Data\NumberHelper;
use DateTimeImmutable;
use Throwable;

/**
 * Adapter um `php-financial-formats` (DATEV V700, Feature 045, „Technischer
 * Zuschnitt"): kapselt {@see BookingDocumentBuilder} und
 * {@see DatevDocumentGenerator}, damit Toolkit-Klassen nicht direkt in
 * Controller/Eloquent-Modelle gelangen. Alle Aufrufe sind über
 * {@see FinancialFormatsSupport} gegen das Fehlen des optionalen Pakets
 * abgesichert.
 *
 * Ein Buchungssatz je Quelle: Soll Debitorenkonto an Haben Erlöskonto (bzw.
 * umgekehrt bei Gutschrift), Bruttobetrag, BU-Schlüssel steuert die DATEV-
 * Steueraufteilung. Belegfeld 1 = Rechnungsnummer, Buchungstext = Kunde/Leistung
 * (gekürzt), Belegdatum = Belegdatum der Quelle. Das Festschreibekennzeichen
 * (GoBD) wird je Buchung gemäß Batch-Stand gesetzt.
 *
 * Kopf: Der Zeitraum deckt jedes Belegdatum, WJ-Beginn und Sachkontenlänge
 * kommen aus Buchhaltung und DATEV-Einstellungen. Ein Stapel über die Grenze
 * des Wirtschaftsjahres wird abgewiesen ({@see DatevFiscalYear}).
 *
 * Optionale Kanzlei-Felder (Feature 135, MVP-700): KOST1/KOST2, Zugeordnete
 * Fälligkeit, Skonto + Skontotyp und Beleglink — leer bleibt leer, damit
 * bestehende Stapel byte-identisch bleiben. `document_link` ist im Vertrag
 * vorgesehen, wird aber von keinem Lieferanten befüllt: DATEV erwartet dort
 * die Belegbild-GUID eines DATEV-Belegs (Format `BEDI "<guid>"`), und ein
 * solcher GUID ist an Rechnung/Auslage nicht hinterlegt. App-URLs gehören
 * nicht in das Feld — DATEV würde sie als ungültigen Link verwerfen.
 *
 * @phpstan-type BookingLine array{
 *   amount: float|numeric-string, soll_haben: string, account: string, contra_account: string,
 *   tax_key: ?string, date: DateTimeImmutable, document_ref: string, text: string, is_reversal?: bool,
 *   cost_center1?: ?string, cost_center2?: ?string, document_link?: ?string,
 *   due_on?: ?DateTimeImmutable, discount_amount?: float|numeric-string|null, discount_type?: ?int
 * }
 */
final class DatevBookingAdapter {
    /** Skontotyp (EXTF-Feld 94): 1 = Einkauf (Kreditor), 2 = Verkauf (Debitor). */
    public const int DISCOUNT_TYPE_PURCHASE = 1;

    public const int DISCOUNT_TYPE_SALES = 2;

    /**
     * Erzeugt die DATEV-V700-CSV als String.
     *
     * @param  list<BookingLine>  $rows
     */
    public function generate(DatevBookingBatch $batch, DatevBookingConfig $config, array $rows): string {
        $from = new DateTimeImmutable($batch->period_from->toDateString());

        return $this->generateBookings(
            $from,
            new DateTimeImmutable($batch->period_to->toDateString()),
            (bool) $batch->finalized_locked,
            $this->description($batch),
            $config,
            $rows,
            DatevFiscalYear::covering($batch->organization, $this->earliest($from, $rows)),
        );
    }

    /**
     * Batch-unabhängige Stapel-Erzeugung (Vollscan 2026-08-23, C2): auch die
     * DATEV-Übergabe aus den lokalen Festbuchungen (MVP-677) erzeugt damit
     * einen importierbaren EXTF-V700-Stapel statt einer Haus-CSV.
     *
     * @param  list<BookingLine>  $rows
     * @param  DatevFiscalYear|null  $fiscalYear  ohne Angabe das Kalenderjahr des Beginns
     *
     * @throws DatevBookingException Zeitraum oder Belegdatum außerhalb des Wirtschaftsjahres
     */
    public function generateBookings(DateTimeImmutable $from, DateTimeImmutable $to, bool $locked, string $description, DatevBookingConfig $config, array $rows, ?DatevFiscalYear $fiscalYear = null): string {
        FinancialFormatsSupport::ensureAvailable();

        // „Datum von/bis“ des Kopfes muss jedes Belegdatum decken.
        $from = $this->earliest($from, $rows);
        foreach ($rows as $row) {
            $to = $row['date'] > $to ? $row['date'] : $to;
        }
        $fiscalYear ??= DatevFiscalYear::covering(null, $from);
        $fiscalYear->assertCovers($from, $to);

        $fieldHeader = BookingBatchHeaderLine::createV700();

        // Das Toolkit kennt für den WJ-Beginn keinen Setter und setzt sonst den 01.01. des Von-Jahres.
        $metaHeader = new MetaHeaderLine(new MetaHeaderDefinition);
        $metaHeader->set(MetaHeaderField::ErzeugtAm, Tz::now()->format('YmdHis') . '000');
        $metaHeader->set(MetaHeaderField::WJBeginn, $fiscalYear->startsOn->format('Ymd'));

        $builder = new BookingDocumentBuilder();
        $builder->setMetaHeader($metaHeader);
        $builder->setFieldHeader($fieldHeader);
        $builder->setClient($config->advisorNumber, $config->clientNumber);
        $builder->setDateRange($from, $to);
        $builder->setAccountLength($config->accountLength);
        $builder->setDescription($this->clip($description, 30));

        foreach ($rows as $row) {
            $builder->addBooking($this->buildLine($fieldHeader, $locked, $row));
        }

        $document = $builder->build();

        return (new DatevDocumentGenerator())->generate($document, ';', '"', null, $config->encoding);
    }

    /**
     * Write→Read-Validierung (Feature 045, Akzeptanzkriterium „DATEV-Dateien
     * werden über `php-financial-formats` erzeugt UND erneut eingelesen/
     * validiert"): die soeben erzeugte CSV wird mit demselben Toolkit über einen
     * unabhängigen Codepfad (Parser statt Builder) wieder eingelesen. Geprüft
     * werden Formaterkennung (Kategorie Buchungsstapel), Formatversion (V700) und
     * die Anzahl der Buchungszeilen gegen die Erwartung.
     *
     * @return array{ok: bool, format_type: ?string, version: int, rows: int, expected_rows: int, errors: list<string>}
     */
    public function validateRoundtrip(string $csv, DatevBookingConfig $config, int $expectedRows): array {
        FinancialFormatsSupport::ensureAvailable();

        $errors = [];

        $analysis = DatevDocumentParser::analyzeFormat($csv);
        $formatTypeRaw = $analysis['format_type'] ?? null;
        $formatType = is_string($formatTypeRaw) ? $formatTypeRaw : null;
        $version = (int) ($analysis['version'] ?? 0);
        $supported = (bool) ($analysis['supported'] ?? false);

        if (! $supported) {
            $errors[] = (string) __('finance.datev.roundtrip.unsupported');
        }
        if ($version !== 700) {
            $errors[] = (string) __('finance.datev.roundtrip.version_mismatch', ['version' => $version]);
        }

        $rows = 0;
        try {
            $document = DatevDocumentParser::fromString($csv, ';', '"', true, $config->encoding);
            // Datenzeilen zählen: jede Buchung trägt ein Konto. getField()/hasField()
            // greifen auf die geparsten Zeilen zu, ohne den (in dieser Toolkit-
            // Version nicht verfügbaren) toAssoc()-Pfad zu benötigen.
            while ($document->hasField($rows, F::Konto)) {
                $rows++;
                if ($rows > 1_000_000) {
                    break;
                }
            }
        } catch (Throwable $e) {
            $errors[] = (string) __('finance.datev.roundtrip.parse_failed', ['message' => $e->getMessage()]);
        }

        if ($rows !== $expectedRows) {
            $errors[] = (string) __('finance.datev.roundtrip.row_count_mismatch', [
                'actual' => $rows,
                'expected' => $expectedRows,
            ]);
        }

        return [
            'ok' => $errors === [],
            'format_type' => $formatType,
            'version' => $version,
            'rows' => $rows,
            'expected_rows' => $expectedRows,
            'errors' => $errors,
        ];
    }

    /**
     * Baut eine DATEV-Buchungszeile (DataLine) mit allen relevanten Feldern —
     * inkl. BU-Schlüssel und Festschreibung, die die Builder-Convenience
     * {@see BookingDocumentBuilder::addSimpleBooking()} nicht setzt.
     * MVP-334: Storno-Übergaben tragen das Generalumkehr-Kennzeichen
     * (EXTF-Feld 118 „Generalumkehr (GU)" = 1) — DATEV kehrt die Buchung um.
     *
     * @param  BookingLine  $row
     */
    private function buildLine(BookingBatchHeaderLine $header, bool $locked, array $row): DataLine {
        $line = new DatevLine($header);

        // Betrag als Decimal-String (Journal-Pfad, C1) oder Float (Alt-Pfad) —
        // beide enden im DATEV-Komma-Format ohne Tausendertrenner.
        $line->set(F::Umsatz, is_string($row['amount'])
            ? NumberHelper::toGermanFormat(NumberHelper::absPrecise($row['amount']), 2)
            : NumberHelper::toGermanFormat(abs($row['amount']), 2));
        $line->set(F::SollHabenKennzeichen, $row['soll_haben']);
        $line->set(F::Konto, $row['account']);
        $line->set(F::Gegenkonto, $row['contra_account']);
        $line->set(F::BUSchluessel, $row['tax_key']);
        $line->set(F::Belegdatum, $row['date']->format('dm'));
        $line->set(F::Belegfeld1, $row['document_ref'], 36);
        $line->set(F::Buchungstext, $row['text'], 60);
        $line->set(F::Festschreibung, $locked ? '1' : '0');
        if (($row['is_reversal'] ?? false) === true) {
            $line->set(F::Generalumkehr, '1');
        }

        // Kanzlei-Felder (Feature 135): ohne Wert bleiben sie leer.
        $line->set(F::KOST1, $row['cost_center1'] ?? null, 8);
        $line->set(F::KOST2, $row['cost_center2'] ?? null, 8);
        $line->set(F::Beleglink, $row['document_link'] ?? null, 210);
        if (($row['due_on'] ?? null) instanceof DateTimeImmutable) {
            $line->set(F::ZugeordneteFaelligkeit, $row['due_on']->format('dmY'));
        }
        $discount = $this->discountAmount($row['discount_amount'] ?? null);
        if ($discount !== null) {
            $line->set(F::Skonto, $discount);
            $line->set(F::SkontoTyp, (string) ($row['discount_type'] ?? self::DISCOUNT_TYPE_SALES));
        }

        return $line->toDataLine();
    }

    /**
     * Skonto-Betrag im DATEV-Format (Feld 13, Muster `[1-9]\d{0,7},\d{2}`) —
     * null bei 0 oder ohne Kondition, damit das Feld leer bleibt.
     *
     * @param  float|numeric-string|null  $amount
     */
    private function discountAmount(float|string|null $amount): ?string {
        if ($amount === null) {
            return null;
        }
        $formatted = is_string($amount)
            ? NumberHelper::toGermanFormat(NumberHelper::absPrecise($amount), 2)
            : NumberHelper::toGermanFormat(abs($amount), 2);

        return preg_match('/^[1-9]\d{0,7},\d{2}$/', $formatted) === 1 ? $formatted : null;
    }

    /** @param  list<BookingLine>  $rows */
    private function earliest(DateTimeImmutable $from, array $rows): DateTimeImmutable {
        foreach ($rows as $row) {
            $from = $row['date'] < $from ? $row['date'] : $from;
        }

        return $from;
    }

    /**
     * Bezeichnung des Stapels (Meta-Header „Bezeichnung", max. 30 Zeichen).
     */
    private function description(DatevBookingBatch $batch): string {
        return $this->clip(sprintf('WorkDiary %s', $batch->period_from->format('Y-m')), 30);
    }

    private function clip(string $value, int $max): string {
        $value = trim($value);

        return mb_strlen($value) > $max ? mb_substr($value, 0, $max) : $value;
    }
}
