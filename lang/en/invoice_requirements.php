<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : invoice_requirements.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Pflichtangaben einer Eingangsrechnung als PDF oder Bild (Feature 208, MVP-2079).
return [
    'title' => 'Mandatory invoice details (§ 14 UStG)',
    'intro' => 'Checklist read from the text of the PDF or image. A note for accounting — it blocks neither approval nor payment.',
    'action' => 'Check mandatory details',
    'checked_at' => 'Checked on :date.',
    'stale' => 'The document has a new version; the list will be rebuilt for it.',
    'lines' => '{1} :count line|[2,*] :count lines',
    'status' => [
        'found' => 'found',
        'missing' => 'not found',
        'uncertain' => 'uncertain',
    ],
    'item' => [
        'supplier' => 'Name and address of the supplier',
        'recipient' => 'Name and address of the recipient',
        'tax_id' => 'Tax number or VAT ID of the supplier',
        'issue_date' => 'Date of issue',
        'invoice_number' => 'Invoice number',
        'supply' => 'Quantity and type of supply',
        'supply_date' => 'Date of supply or service',
        'net_by_rate' => 'Net amount by tax rate',
        'tax' => 'Tax rate and tax amount or reference to the exemption',
        'credit_note' => 'Wording “Gutschrift” (self-billing)',
        'total' => 'Net amount and tax in one total',
        'tax_rate' => 'Tax rate or reference to the exemption',
    ],
    'scope' => [
        'small_amount' => 'Small-amount invoice up to 250 euros: shortened list under § 33 UStDV.',
    ],
    'scope_reason' => [
        'currency' => 'Total up to 250, but not in euros: the full list under § 14(4) UStG is checked.',
        'reverse_charge' => 'Up to 250 euros, but with reverse charge (§ 13b UStG): § 33 UStDV does not apply, the full list is checked.',
        'intra_community' => 'Up to 250 euros, but an intra-Community supply (§ 6a UStG): § 33 UStDV does not apply, the full list is checked.',
    ],
    'exemption' => [
        'reverse_charge' => 'Reverse charge (§ 13b UStG)',
        'intra_community' => 'Tax-exempt intra-Community supply',
        'export' => 'Tax-exempt export supply',
        'small_business' => 'Small business (§ 19 UStG)',
        'exempt' => 'Tax exemption (§ 4 UStG)',
    ],
    'note' => [
        'name_differs' => 'The name differs from your organisation’s master data.',
        'address_differs' => 'The address differs from your organisation’s master data.',
        'address_missing' => 'Your organisation’s name appears on the invoice, but no address was found with it.',
        'other_party' => 'Only a different address was found — is the invoice addressed to your organisation?',
        'no_master_address' => 'Without an address in your organisation’s master data (e-invoice settings), only the name was compared.',
        'address_incomplete' => 'Name or street is missing; the full address is required.',
        'checksum' => 'The number has the format of a VAT ID, but its check digit is wrong.',
        'only_own' => 'Only your organisation’s number was found, not the supplier’s.',
        'ai' => 'The value comes from AI recognition — please check it against the original.',
        'order_reference' => 'Only an order number was found.',
        'equals_issue_date' => 'The invoice states the invoice date as the date of supply.',
        'several_rates' => 'Several tax rates, but no breakdown of the net amount was found.',
        'descriptive' => 'Lines found, but no quantity with a unit.',
        'partial' => 'Only partly found: tax rate and tax amount must both be on the invoice.',
        'zero_tax' => 'No tax shown and no reference to an exemption found.',
        'credit_note_roles' => 'With a self-billing credit note the recipient issues the invoice: the list checks your organisation as the supplier.',
    ],
    'transition' => [
        'notice' => 'Supply in :year: between domestic businesses, a PDF or paper invoice over 250 euros is only permitted if the issuer’s total turnover in the previous year was at most 800,000 euros or the invoice is sent via EDI (§ 27(38) UStG). workDiary does not know the issuer’s turnover; request an e-invoice if needed.',
        'warning' => 'Supply in :year: between domestic businesses, a PDF or paper invoice over 250 euros is no longer sufficient; the invoice must be an e-invoice (§ 27(38) UStG). Please request an e-invoice.',
        'basis_issue_date' => 'Without a date of supply, the invoice date is used here.',
    ],
    'state' => [
        'none' => 'No checklist exists for this incoming invoice yet.',
        'pending' => 'Checking the mandatory details …',
        'no_text' => 'No readable text was found in the document.',
        'failed' => 'The document’s text could not be read.',
        'too_large' => 'The file exceeds the size limit for text recognition.',
        'too_many_pages' => 'The PDF has no text layer and more pages than text recognition reads.',
        'unsupported' => 'No text can be read from this file format.',
    ],
    'flash' => [
        'queued' => 'The mandatory details are being checked; the result will appear shortly.',
        'not_applicable' => 'The checklist only applies to invoices as PDF or image.',
    ],
];
