<?php
/*
 * Created on   : Thu Aug 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : sepa.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

return [
    'title' => 'Payment runs',
    'subtitle' => 'Bulk credit transfers and direct debits as a SEPA file',
    'empty' => 'No payment run created yet.',
    'no_items' => 'No positions in this run.',
    'run_created' => 'Payment run created.',
    'direct_debit_created' => 'Direct debit created.',
    'direct_debit_title' => 'Direct debit',
    'direct_debit_hint' => 'Collection from an active mandate; the earliest execution date follows from the lead time.',
    'direct_debit_mandate' => 'Mandate',
    'direct_debit_amount' => 'Amount',
    'direct_debit_reference' => 'Remittance information',
    'direct_debit_submit' => 'Create collection',
    'direct_debit_invoice' => 'Invoice',
    'direct_debit_invoice_none' => '— no invoice reference —',
    'direct_debit_from_invoice' => 'Collect by direct debit',
    'run_released' => 'Payment run released.',
    'run_cancelled' => 'Payment run cancelled.',
    'item_removed' => 'Position removed.',
    'item_adjusted' => 'Payment amount adjusted.',
    'confirm_release' => 'Release the payment run with :count position?|Release the payment run with :count positions?',
    'confirm_cancel' => 'Cancel the payment run? The invoices become payable again.',
    'released_by' => 'Released by',
    'file_hash' => 'File hash (SHA-256)',
    'execution_hint' => 'Proposed date; the bank executes on this day at the earliest.',
    'discount_used' => 'Discount :percent %',
    'adjust_hint' => 'Invoice amount: :gross. A lower payment amount requires a reason.',
    'reference' => 'Invoice :number',
    'reference_unknown' => 'Invoice without a number',
    'document_description' => 'SEPA file of payment run :id',

    'proposal' => [
        'title' => 'Payment proposal',
        'subtitle' => 'Released incoming invoices with the most economical execution date',
        'empty' => 'No open invoices released for payment.',
    ],

    'action' => [
        'confirm_iban' => 'Confirm IBAN',
        'proposal' => 'Payment proposal',
        'create_run' => 'Create payment run',
        'show' => 'View',
        'release' => 'Release',
        'export' => 'SEPA file',
        'cancel' => 'Cancel',
        'adjust' => 'Adjust amount',
        'remove_item' => 'Remove position',
    ],

    'column' => [
        'label' => 'Label',
        'kind' => 'Kind',
        'account' => 'Bank account',
        'execution_date' => 'Execution',
        'positions' => 'Positions',
        'total' => 'Total',
        'status' => 'Status',
        'creditor' => 'Recipient',
        'invoice_number' => 'Invoice',
        'due_date' => 'Due',
        'execute_on' => 'Pay on',
        'gross' => 'Invoice amount',
        'amount' => 'Payment amount',
        'note' => 'Note',
        'reference' => 'Remittance information',
        'deduction' => 'Deduction',
    ],

    'status' => [
        'draft' => 'Draft',
        'released' => 'released',
        'exported' => 'exported',
        'cancelled' => 'cancelled',
    ],

    'iban_confirmed' => 'The differing IBAN has been confirmed — the position is now payable.',

    'blocked' => [
        'missing_iban' => 'IBAN missing',
        'invalid_iban' => 'IBAN invalid',
        'missing_name' => 'Name of the payee missing',
        'zero_amount' => 'Amount is 0',
        'iban_differs' => 'IBAN differs from master data or from what the sender stated before',
        'girocode_differs' => 'IBAN from the GiroCode unverified — confirmation required',
        'bundle_unresolved' => 'Combined PDF not split yet',
        'disputed' => 'Open item disputed',
        'already_paid' => 'Already paid',
        'foreign_currency' => 'Foreign currency — transfer manually',
        // Phase 206: Echtheitsprüfung (Feature 214, MVP-2096)
        'mail_trust_red' => 'Authenticity of the source email red — release on the document required',
        'iban_changed' => 'IBAN changed since the run was compiled — add the item again',
        'amount_changed' => 'Open amount fell since the run was compiled — add the item again',
    ],

    'error' => [
        'no_iban_deviation' => 'The invoice IBAN does not (or no longer) differ from the supplier master data.',
        'no_positions' => 'The payment run contains no positions.',
        'not_draft' => 'The payment run is no longer a draft.',
        'not_released' => 'The payment run has not been released.',
        'four_eyes' => 'Four-eyes principle: whoever prepared the payment run cannot release it themselves.',
        'girocode_unconfirmed' => 'Invoice :number carries a GiroCode with a different IBAN. Confirm the difference at the item of the run or remove the item.',
        'position_held' => 'Invoice :number is blocked for payment (:reason). Confirm a differing IBAN at the item of the run; resolve other reasons at the document, or remove the item.',
        'position_held_released' => 'Invoice :number is blocked for payment (:reason). Resolve the reason at the document; a released run can also be cancelled and compiled again.',
        'confirmation_stale' => 'The situation has changed since the page was loaded — please check and confirm again.',
        'exported_final' => 'An exported payment run is no longer cancelled.',
        'invalid_amount' => 'The payment amount must be above 0 and must not exceed the invoice amount.',
        'reason_required' => 'A reduced payment amount requires a reason.',
        'zero_amount' => 'The amount must be above 0.',
        'account_without_iban' => 'No IBAN is stored for the selected bank account.',
        'missing_creditor_id' => 'No creditor identifier is stored (setting finance.sepa_creditor_id).',
        'mandate_unusable' => 'The mandate is revoked or has been unused for more than 36 months.',
        'item_without_mandate' => 'A collection position without a mandate cannot be exported.',
        'unavailable' => 'The SEPA export is not enabled in this installation. Enable it via :contact.',
        'invoice_not_collectable' => 'The invoice does not belong to the mandate’s customer or is no longer open.',
        'file_rejected' => 'The bank would reject this file: :reason',
        'invalid_creditor_id' => 'The creditor identifier is invalid – the structure or the check digits do not match.',
        'purpose_too_long' => 'In the SEPA character set the payment reference has :length characters (“ä” becomes “ae”); 140 are allowed.',
    ],

    'mandate' => [
        'title' => 'SEPA mandates',
        'subtitle' => 'Customers’ direct debit mandates',
        'empty' => 'No mandate recorded yet.',
        'created' => 'Mandate created.',
        'revoked' => 'Mandate revoked.',
        'confirm_revoke' => 'Revoke the mandate? Collection is no longer permitted afterwards.',
        'not_usable' => 'not collectable',
        'reference_hint' => 'Unique per creditor; appears on the customer’s bank statement.',

        'action' => [
            'create' => 'Record mandate',
            'revoke' => 'Revoke',
        ],

        'column' => [
            'reference' => 'Mandate reference',
            'customer' => 'Customer',
            'kind' => 'Kind',
            'signed_on' => 'Signed on',
            'last_collected_on' => 'Last collection',
            'status' => 'Status',
            'iban' => 'IBAN',
            'bic' => 'BIC',
            'account_holder' => 'Account holder',
            'note' => 'Note',
        ],
    ],
    // Einbehalte an Eingangsrechnungen (MVP-953).
    'retention' => [
        'title' => 'Retentions',
        'empty' => 'No retentions',
        'hint' => 'A retention reduces the payment until it is released.',
        'add' => 'Add retention',
        'release' => 'Release',
        'confirm_release' => 'Release the retention? It will then be offered for payment in the payment proposal.',
        'confirm_remove' => 'Remove retention?',
        'due' => 'due',
        'in_run' => 'in payment run',
        'select' => 'Pay out retention',
        'retained' => 'Retention €:amount',
        'payable_title' => 'Released retentions',
        'deduction' => 'Retention',
        'reference' => 'Retention invoice :number',
        'field' => [
            'kind' => 'Type',
            'percent' => 'Percent',
            'amount' => 'Amount',
            'due_on' => 'Release on',
            'released_on' => 'Released on',
            'note' => 'Note',
        ],
        'percent_hint' => 'Of the gross amount :amount.',
        'amount_hint' => 'Fixed amount instead of a percentage.',
        'error' => [
            'in_run' => 'The invoice is already in a payment run.',
            'outgoing' => 'Outgoing documents from the invoice mailbox have no retention.',
            'rejected' => 'Rejected documents have no retention.', // Sicherheitsaudit 2026-11-02, sec-07
            'amount' => 'Please enter a percentage or amount greater than 0.',
            'exceeds' => 'The retentions exceed the invoice amount.',
            'not_open' => 'Only open retentions can be released.',
            'locked' => 'The retention can no longer be removed.',
        ],
        'flash' => [
            'saved' => 'Retention added.',
            'released' => 'Retention released.',
            'removed' => 'Retention removed.',
        ],
        'notification' => [
            'title' => 'Retention :supplier (:number)',
            'due' => 'Retention to be released on :date.',
            'overdue' => 'Retention release was due on :date.',
        ],
    ],
    'partial_payment' => [
        'deduction' => 'Partial payment',
        'paid' => '€:amount paid',
    ],
];
