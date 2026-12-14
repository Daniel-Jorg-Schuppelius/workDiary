<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TextBlockDocument.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\Invoicing;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;
use App\Enums\DocumentDesign\RenderDocumentKind;

/**
 * Belegart eines Textbausteins (Feature 186, MVP-2007). Die Werte entsprechen
 * {@see RenderDocumentKind}; dazu kommt die Übergabe ans Buchhaltungsprogramm,
 * die workDiary nicht selbst druckt.
 */
enum TextBlockDocument: string implements HasLabel {
    use HasOptions;

    case Quote = 'quote';
    case OrderConfirmation = 'order_confirmation';
    case DeliveryNote = 'delivery_note';
    case Invoice = 'invoice';
    case ProformaInvoice = 'proforma_invoice';
    case CreditNote = 'credit_note';
    case Dunning = 'dunning';
    case BillingTransfer = 'billing_transfer';
    case PurchaseOrder = 'purchase_order';
    case ConstructionObstructionNotice = 'construction_obstruction_notice';
    case ConstructionConcernNotice = 'construction_concern_notice';

    public function label(): string {
        return RenderDocumentKind::tryFrom($this->value)?->label()
            ?? (string) __('enums.invoicing.text_block_document.' . $this->value);
    }

    /** @return list<TextBlockSlot> Positionen, die es auf dieser Belegart gibt */
    public function slots(): array {
        return match ($this) {
            self::Quote => TextBlockSlot::cases(),
            self::Invoice, self::ProformaInvoice, self::CreditNote => [TextBlockSlot::Intro, TextBlockSlot::Closing, TextBlockSlot::Terms, TextBlockSlot::Line, TextBlockSlot::Mail],
            self::OrderConfirmation, self::DeliveryNote => [TextBlockSlot::Intro, TextBlockSlot::Closing, TextBlockSlot::Terms, TextBlockSlot::Mail],
            self::Dunning => [TextBlockSlot::Intro, TextBlockSlot::Closing, TextBlockSlot::Mail],
            self::BillingTransfer => [TextBlockSlot::Intro, TextBlockSlot::Closing],
            self::PurchaseOrder, self::ConstructionObstructionNotice, self::ConstructionConcernNotice => [TextBlockSlot::Mail],
        };
    }
}
