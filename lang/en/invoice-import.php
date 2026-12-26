<?php
/*
 * Created on   : Fri Aug 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : invoice-import.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'action' => 'Convert invoice file to e-invoice', 'title' => 'Import invoice file', 'eyebrow' => 'E-invoice assistant', 'submit' => 'Read invoice',
    'intro' => 'PDF, Word and Excel invoices are read without running macros. Recognised values must be reviewed before issue.',
    'group_source' => 'Source document', 'group_target' => 'Target and output', 'group_invoice' => 'Invoice data', 'group_einvoice' => 'E-invoice',
    'file' => 'Invoice file', 'file_hint' => 'PDF, XML (XRechnung), DOCX, DOC, XLSX or XLS up to 20 MB. ZUGFeRD PDFs and XRechnung XML are imported structured; OCR is used for PDF scans when available.', 'delivery_format' => 'Preferred output format',
    'review_hint' => 'The original remains unchanged in the DMS. Automatically recognised data is a suggestion, not an approval.',
    'format' => ['pdf' => 'PDF', 'xrechnung' => 'XRechnung (XML)', 'xrechnung_cii' => 'XRechnung (XML, CII syntax)', 'zugferd' => 'ZUGFeRD (hybrid PDF)', 'pdf_xrechnung' => 'PDF and XRechnung (XML)'],
    'default_line' => 'Services according to original invoice :number', 'source_title' => 'Original file for invoice :number', 'source_description' => 'Unchanged source document of the invoice import.',
    'success' => 'Invoice file read and created as a draft. Please review invoice data and line items.', 'options_title' => 'Invoice and e-invoice data', 'options_action' => 'E-invoice data', 'options_saved' => 'Invoice and e-invoice data saved.',
    'invoice_number' => 'Invoice number', 'currency' => 'Currency', 'issue_date' => 'Invoice date', 'due_date' => 'Due date', 'buyer_reference' => 'Buyer reference / routing ID',
    'buyer_reference_hint' => 'Overrides the buyer reference from the customer record for this invoice.', 'buyer_reference_create_hint' => 'Optional per invoice; the customer record is used when empty.',
    'imported_notice' => 'Pre-filled from an invoice file', 'imported_detail' => 'Recognition score: :confidence%. Check number, dates, amounts, tax and line items against the original.', 'original' => 'Original file',
    'structured_detail' => 'Structured e-invoice (:profile) — :lines line item(s) were imported.',
    'table_lines_detail' => ':lines line item(s) imported from a recognised table (totals cross-check passed).',
    'validation' => ['passed' => 'KoSIT validation passed.', 'failed' => 'KoSIT validation failed (:count errors) — see the e-invoice validation for details.', 'unavailable' => 'KoSIT validation unavailable (validator not installed).'],
    'preferred_format' => 'Preferred output:', 'flexibility_hint' => 'PDF, XRechnung and ZUGFeRD remain available separately.', 'mail_hint' => 'Select the attachment format. Drafts are automatically issued when sent.',
    'customer_default_option' => 'Customer default (otherwise PDF)', 'customer_default_format' => 'Default e-invoice format', 'customer_default_format_hint' => 'Preset for new invoices and file imports of this customer.', 'no_default_format' => 'No default (PDF)',
    'review_title' => 'Review import — :nr', 'review_nav' => 'Review import', 'review_action' => 'Review import', 'review_confirm' => 'Confirm review', 'review_confirmed' => 'Import review confirmed.',
    'review_badge_open' => 'Review pending', 'review_badge_done' => 'Reviewed', 'review_back_to_invoice' => 'To the invoice', 'review_original' => 'Original file', 'review_detected' => 'Recognised values',
    'review_no_preview' => 'No inline preview for this format — please download the original file.',
    'review_field' => 'Field', 'review_detected_value' => 'Recognised', 'review_current_value' => 'In draft',
    'review_net' => 'Net amount', 'review_tax' => 'Tax amount', 'review_gross' => 'Gross amount', 'review_tax_rate' => 'Tax rate (%)',
    'review_skonto' => 'Early payment discount', 'review_skonto_value' => ':percent% when paid within :days days', 'review_payment_terms' => 'Payment terms (days)',
    'review_iban' => 'IBAN in the document', 'review_seller_vat' => 'VAT ID in the document',
    'review_items' => 'Draft line items', 'review_items_hint' => 'Line items can be edited on the invoice page; header and e-invoice data via "E-invoice data".',
    'review_item_description' => 'Description', 'review_item_quantity' => 'Quantity', 'review_item_unit' => 'Unit', 'review_item_price' => 'Unit price', 'review_item_amount' => 'Amount',
    'error' => ['external_billing' => 'An external application controls billing for this customer. Local invoice import is locked.', 'duplicate' => 'This invoice file has already been imported.', 'no_text' => 'No invoice data could be read from the file.', 'xml_not_einvoice' => 'The XML file is not a readable e-invoice (XRechnung UBL/CII).', 'unsupported_format' => 'PDF, XML, DOCX, DOC, XLSX and XLS are supported.', 'unreadable' => 'The invoice file is damaged or could not be read safely.', 'proforma' => 'Pro forma invoices can only be sent as PDF.'],
    'warning' => [
        'missing_number' => 'The invoice number was not recognised reliably.', 'missing_issued_on' => 'The invoice date was not recognised reliably.', 'missing_net' => 'The net amount was not recognised reliably.',
        'totals_mismatch' => 'The recognised net, tax and gross amounts are inconsistent.',
        'pages_unread' => 'Some scanned pages could not be read; their data is missing. Please check the original.',
        'duplicate_number' => 'The recognised invoice number already exists; an available local number was used.',
        'credit_note_source' => 'The source document is a credit note/corrective invoice — please check the document type.',
        'prepaid_ignored' => 'The source document contains prepaid amounts (BT-113); they were not imported.',
        'charges_present' => 'The source document contains document-level charges; they were not imported.',
        'kosit_invalid' => 'The KoSIT validation of the source document reports errors.',
        'totals_recalculated_mismatch' => 'The local recalculation differs from the total of the source document.',
        'line_items_rejected_totals' => 'A line-item table was recognised but its sum contradicts the recognised net amount — the summary line was used instead.',
        'seller_iban_mismatch' => 'The IBAN in the document differs from the organisation IBAN on file.',
        'seller_vat_mismatch' => 'The VAT ID in the document differs from the organisation VAT ID on file.',
        'ai_fields_filled' => 'Some fields were completed by AI suggestion (confidence-checked) — please verify against the original.',
    ],
];
