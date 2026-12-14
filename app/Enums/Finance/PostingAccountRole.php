<?php
/*
 * Created on   : Fri Aug 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PostingAccountRole.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Enums\Finance;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

/**
 * Rolle eines Kontos in einem Buchungsvorschlag (Feature 125, MVP-673).
 *
 * Die Adapter kennen Rollen, keine Kontonummern: „Erlöse 19 %" ist eine
 * Organisationsentscheidung, „hier steht der Erlös" eine fachliche. Das
 * Mapping zwischen beidem sind die versionierten Buchungsregeln.
 */
enum PostingAccountRole: string implements HasLabel {
    use HasOptions;

    /** Forderungen aus Lieferungen und Leistungen. */
    case Receivable = 'receivable';

    /** Erlöse. */
    case Revenue = 'revenue';

    /** Umsatzsteuer (Ausgangsseite). */
    case TaxOutput = 'tax_output';

    /** Verbindlichkeiten aus Lieferungen und Leistungen. */
    case Payable = 'payable';

    /** Aufwand. */
    case Expense = 'expense';

    /** Vorsteuer (Eingangsseite). */
    case TaxInput = 'tax_input';

    /** Kassenkonto. */
    case Cash = 'cash';

    /** Verbindlichkeit gegenüber Mitarbeitenden (Auslagen). */
    case EmployeePayable = 'employee_payable';

    /** Bankkonto (Zahlungsein- und -ausgang). */
    case Bank = 'bank';

    /** Gewährter Skonto (Erlösschmälerung bzw. Ertrag auf der Eingangsseite). */
    case Discount = 'discount';

    /** Anlagenkonto (Sachanlage, Haben-Seite der direkten AfA — Feature 133). */
    case FixedAsset = 'fixed_asset';

    /** AfA-Aufwand (Abschreibungen auf Sachanlagen — Feature 133). */
    case Depreciation = 'depreciation';
    /** Anlagenabgang, Restbuchwert bei Buchverlust (SKR03 2310, SKR04 6895 — MVP-891). */
    case DisposalLoss = 'disposal_loss';
    /** Anlagenabgang, Restbuchwert bei Buchgewinn (SKR03 2315, SKR04 4855 — MVP-891). */
    case DisposalGain = 'disposal_gain';

    /** Geldtransit beim Zahlungsanbieter bis zur Auszahlung (SKR03 1360, SKR04 1460 — MVP-1067). */
    case PaymentTransit = 'payment_transit';

    /** Gebühren des Zahlungsanbieters (SKR03 4970, SKR04 6855 — MVP-1067). */
    case PaymentFees = 'payment_fees';

    /** Erhaltene, versteuerte Anzahlungen (SKR03 1718/1711, SKR04 3272/3260 — MVP-1523). */
    case AdvanceReceived = 'advance_received';

    /** Kursgewinn bei der Zahlung eines Fremdwährungsbelegs (SKR03 2660, SKR04 4840 — MVP-2018). */
    case ExchangeGain = 'exchange_gain';

    /** Kursverlust bei der Zahlung eines Fremdwährungsbelegs (SKR03 2150, SKR04 6880 — MVP-2018). */
    case ExchangeLoss = 'exchange_loss';

    public function label(): string {
        return (string) __('enums.finance.posting-account-role.' . $this->value);
    }

    public function tone(): string {
        return match ($this) {
            self::Receivable, self::Payable, self::EmployeePayable, self::AdvanceReceived => 'info',
            self::Revenue => 'success',
            self::Expense, self::Depreciation, self::DisposalLoss, self::PaymentFees, self::ExchangeLoss => 'error',
            self::DisposalGain, self::ExchangeGain => 'success',
            self::TaxOutput, self::TaxInput => 'warning',
            self::Cash, self::Bank, self::FixedAsset, self::PaymentTransit => 'secondary',
            self::Discount => 'accent',
        };
    }
}
