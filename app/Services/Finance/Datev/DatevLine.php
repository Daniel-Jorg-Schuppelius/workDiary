<?php
/*
 * Created on   : Sat Dec 26 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DatevLine.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Finance\Datev;

use App\Services\Billing\FinancialFormatsSupport;
use CommonToolkit\Entities\CSV\DataLine;
use CommonToolkit\FinancialFormats\Builders\DATEV\BankTransactionBuilder;
use CommonToolkit\FinancialFormats\Contracts\Abstracts\DATEV\HeaderLineAbstract;
use CommonToolkit\FinancialFormats\Contracts\Interfaces\DATEV\FieldHeaderInterface;

/**
 * Datenzeile einer EXTF-Datei. Textfelder stehen in Anführungszeichen, wie es
 * ihre Felddefinition verlangt: Ungequotet verschiebt ein Semikolon im
 * Kundennamen die Spalten, und die {@see DataLine} liest eine Rechnungsnummer
 * wie `25E0001` als Zahl. Leere Felder bleiben leer.
 */
final class DatevLine {
    /** @var array<int, string> */
    private array $values;

    public function __construct(private readonly HeaderLineAbstract $header) {
        FinancialFormatsSupport::ensureAvailable();
        $this->values = array_fill(0, $header->countFields(), '');
    }

    /** Setzt ein Feld; Text wird auf `$max` Zeichen gekürzt. Felder, die der Header nicht führt, entfallen. */
    public function set(FieldHeaderInterface $field, ?string $value, ?int $max = null): void {
        $index = $this->header->getFieldIndex($field);
        if ($index < 0) {
            return;
        }

        // Anführungszeichen → Apostroph, Zeilenumbrüche und Steuerzeichen → Leerzeichen.
        $value = BankTransactionBuilder::sanitizeTextValue((string) $value);
        if ($max !== null) {
            $value = trim(mb_substr($value, 0, $max));
        }

        $this->values[$index] = $value !== '' && $field->isQuotedValue() ? '"' . $value . '"' : $value;
    }

    public function toDataLine(): DataLine {
        return new DataLine($this->values, ';', '"');
    }
}
