<?php
/*
 * Created on   : Wed Sep 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : finance.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    // Steuerfall der Übergabe (MVP-1712)
    'tax_case' => [
        'not_taxable_outside_third_country' => 'For services not taxable in Germany, Lexoffice only offers “services to third countries”. If the place of supply is in the EU (for example a property in another EU country) or in several regions, there is no matching tax type — please bill in workDiary or enter the document in Lexoffice manually.',
        'contact_required' => 'For “:case”, Lexoffice requires a contact created there; the customer is not yet linked to Lexoffice. Please transfer the contact first.',
        'time_voucher' => 'For the tax case “:case”, the Lexoffice voucher interface has no booking category (for example domestic § 13b or tax-exempt under § 4 UStG). Please transfer the times to Lexoffice via the invoicing handover, which sends the matching tax type.',
        'time_voucher_mixed' => 'The times result in several tax cases (:case); a voucher carries only one. Please bill the times separately, for example via the invoicing handover per tax case.',
        'time_voucher_currency' => 'A Lexoffice voucher holds amounts in euros only, but the customer is billed in :currency. Please bill in workDiary or enter the voucher in Lexoffice manually.',
    ],
    'time_voucher' => [
        'flat_repeat' => 'The voucher contains a flat rate again for :count order although times of this order had already been billed (:orders). Please check the voucher in Lexoffice.|The voucher contains a flat rate again for :count orders although times of these orders had already been billed (:orders). Please check the voucher in Lexoffice.',
        'outcome_unclear' => 'Lexoffice did not answer for time voucher :number. Please transfer again in a few minutes: the transfer then first checks whether Lexoffice created the voucher, and the times are not sent twice.',
        'incomplete' => 'Time voucher :number is not completed yet: the answer from Lexoffice is pending or the takeover was interrupted. The next transfer completes it first.',
        'preview' => [
            'title' => 'Times as a voucher to Lexoffice',
            'period' => 'Service period :from – :to. The preview sends nothing; only “Create voucher” transfers to Lexoffice.',
            'submit' => 'Create voucher',
            'submit_open' => 'Complete open voucher',
            'open_note' => 'Its times are not part of this preview. If Lexoffice did not create it, they go out with the next voucher.',
            'flat_repeat' => 'A flat rate is charged again for :count order although times of this order have already been billed (:orders). If it should not be charged again, cancel and take the times out (different period or not billable).|A flat rate is charged again for :count orders although times of these orders have already been billed (:orders). If it should not be charged again, cancel and take the times out (different period or not billable).',
            'entry_count' => ':count time entry|:count time entries',
            'hint' => 'Lexoffice receives a bookkeeping voucher with the amounts per tax rate, not the individual items.',
            'column' => ['position' => 'Item', 'quantity' => 'Quantity', 'unit_price' => 'Unit price', 'vat' => 'VAT', 'net' => 'Net'],
            'total' => ['net' => 'Net', 'tax' => 'VAT', 'gross' => 'Gross'],
        ],
    ],
    'error' => [
        'lexoffice_contact_missing' => 'No Lexoffice contact for the customer — please sync the contact first.',
        'lexoffice_delivery_no_customer' => 'A delivery without a customer cannot be handed over as a delivery note.',
        'lexoffice_delivery_not_linked' => 'No Lexoffice delivery note is linked to this delivery.',
        'lexoffice_dunning_not_invoice' => 'A dunning can only be created for an invoice.',
        'lexoffice_not_configured' => 'Lexoffice is not configured for this organisation (API key missing).',
        'lexoffice_outcome_unclear' => 'Outcome of the Lexoffice transfer is unclear (timeout after sending) — do not retry blindly; the next run looks for the draft via the source marker.',
        'contact_billing_address' => 'The contact “:customer” needs exactly one billing address in Lexoffice but has :count. Please correct the address there and repeat the transfer.',
        'lexoffice_oc_no_customer' => 'A manufacturing order without a customer cannot be handed over as an order confirmation.',
        'lexoffice_oc_not_linked' => 'No Lexoffice order confirmation is linked to this manufacturing order.',
        'lexoffice_quote_no_customer' => 'A manufacturing order without a customer cannot be handed over as a quotation.',
        'lexoffice_document_no_customer' => 'A document without a customer cannot be transferred to Lexoffice.',
        'lexoffice_quote_not_linked' => 'No Lexoffice quotation is linked to this manufacturing order.',
    ],
    'lexoffice' => [
        'introduction' => 'We invoice the goods and services provided as follows.',
        'delivery_title' => 'Delivery note',
        'transfer_marker' => 'Transfer reference :marker',
    ],
    'vouchers' => [
        'sync_now' => 'Sync vouchers now',
        'sync_confirm' => "Sync vouchers with Lexoffice now? The run fetches new and changed vouchers in the background; the daily full sync is not affected.",
        'sync_hint' => "Fetches new and changed Lexoffice vouchers in the background — the manual counterpart of the scheduled voucher sync.",
    ],
];
