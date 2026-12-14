<?php
/*
 * Created on   : Sat Jun 13 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : bank.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'title' => [
        'menu' => 'Payment reconciliation',
        'index' => 'Bank statements',
        'statement' => 'Bank statement',
        'transactions' => 'Bank transactions',
        'suggestions' => 'Allocation suggestions',
        'allocations' => 'Confirmed allocations',
        'accounts' => 'Bank accounts',
        'account' => 'Bank account',
    ],
    'subtitle' => [
        'index' => 'Import bank statements (CAMT.053/MT940), review transactions and allocate them to open invoices or expenses.',
        'accounts' => 'The organisation’s own bank accounts for auto-matching incoming statements.',
    ],
    'field' => [
        'format' => 'Format',
        'imported_at' => 'Imported at',
        'imported_by' => 'Imported by',
        'account' => 'Bank account',
        'period' => 'Period',
        'opening_balance' => 'Opening balance',
        'closing_balance' => 'Closing balance',
        'balance_check' => 'Balance chain',
        'chain_check' => 'Link to previous statement',
        'tx_count' => 'Transactions',
        'open' => 'Open',
        'matched' => 'Allocated',
        'booking_date' => 'Booking',
        'valuta_date' => 'Value date',
        'amount' => 'Amount',
        'direction' => 'Direction',
        'currency' => 'Currency',
        'counterparty' => 'Counterparty',
        'purpose' => 'Remittance info',
        'reference' => 'Reference',
        'status' => 'Status',
        'score' => 'Score',
        'kind' => 'Kind',
        'note' => 'Note',
        'label' => 'Label',
        'iban' => 'IBAN',
        'bic' => 'BIC',
        'account_holder' => 'Account holder',
        'datev_account_no' => 'DATEV account no.',
        'is_active' => 'Active',
        'amount_in' => 'Amount (:currency)',
        'document_amount' => 'Amount in document currency',
        'document_amount_in' => 'Document amount (:currency)',
    ],
    'reason' => [
        'reference' => 'Invoice number',
        'amount' => 'Amount matches',
        'skonto' => 'Cash discount',
        'iban' => 'IBAN match',
        'date' => 'Date proximity',
        'foreign_currency' => 'Foreign currency – review manually',
        'customer_name' => 'Customer name',
        'exchange_rate' => 'Amount matches the rate',
    ],
    'action' => [
        'import' => 'Import bank file',
        'upload' => 'Import',
        'show' => 'Show',
        'download' => 'Download original file',
        'confirm' => 'Confirm',
        'confirm_selected' => 'Confirm selection',
        'ignore' => 'Set aside',
        'unassignable' => 'Unassignable',
        'unmatch' => 'Undo allocation',
        'manual' => 'Allocate manually',
        'new_account' => 'Add bank account',
        'edit_account' => 'Edit bank account',
        'delete_account' => 'Delete bank account',
        'manage_accounts' => 'Manage bank accounts',
    ],
    'import' => [
        'dialog_title' => 'Import bank file',
        'dialog_hint' => 'CAMT.053 (XML) or MT940. The import only creates transactions in the review area and does not change any invoice or expense status.',
        'format_hint' => 'Supported formats: CAMT.053, MT940, OFX, QIF, QXF and, as provisional, CAMT.052/054, MT942 and PAIN.001/008 (preview until the binding statement). Detection is content-based, not by file extension.',
        'file' => 'File',
        'account_optional' => 'Bank account (optional, otherwise auto-matched via IBAN)',
        'flash' => [
            'imported' => ':count transaction imported.|:count transactions imported.',
        ],
        'error' => [
            'empty' => 'The statement contains no transactions.',
            'empty_file' => 'The file is empty.',
            'duplicate_file' => 'This file has already been imported (duplicate).',
            'unavailable' => 'Bank import is an optional, paid add-on module and is not enabled in this installation. It can be unlocked on request at :contact.',
            'unavailable_badge' => 'Add-on module not enabled',
            'unsupported_format' => 'The format :format is not supported for bank statement import (expected: CAMT.053, CAMT.052/054, MT940, MT942, OFX, QIF, QXF, PAIN.001/008).',
        ],
    ],
    'reconcile' => [
        'flash' => [
            'confirmed' => 'Allocation confirmed.',
            'ignored' => 'Transaction set aside.',
            'unassignable' => 'Transaction marked as unassignable.',
            'unmatched' => 'Allocation undone.',
        ],
        'error' => [
            'provisional' => 'Provisional transactions (CAMT.052/054, MT942, PAIN) are not reconciled. Wait for the binding account statement.',
            'no_allocations' => 'No allocation was provided.',
            'target_not_found' => 'The allocation target was not found.',
            'document_amount_missing' => 'The document is in :document, the payment in :currency. Enter the amount in :document that it settles.',
        ],
    ],
    // Sammelbuchungs-Auflösung je TransactionDetail (Toolkit-Folgepaket 2).
    // Freie Belegsuche beim Einzelumsatz (MVP-1557).
    'assign' => [
        'title' => 'Find and assign a document',
        'hint' => 'All open invoices, approved incoming invoices and expenses, membership fees and customer accounts — even without a suggestion. A smaller amount is a partial payment, a larger one an overpayment.',
        'target' => 'Document',
        'kind' => 'Kind',
        'kind_auto' => 'Automatically from the amount',
        'note' => 'Note',
        'action' => 'Find document',
        'document_amount_hint' => 'Only needed if the document is not in :currency: the amount in its currency that this payment settles. The open amount is prefilled; the rate of the payment results from it.',
        'settles' => 'settles :amount (rate :rate)',
    ],
    'split' => [
        'title' => 'Resolve batch booking',
        'return_title' => 'Batch direct debit return — process per single transaction',
        'target' => 'Item',
        'target_placeholder' => '— Select item —',
        'no_match' => 'No matching item found',
    ],
    // Lastschrift-Rückläufer-Workflow (MVP-334).
    'return' => [
        'badge' => 'Return',
        'title' => 'Process direct debit return',
        'action' => 'Compensate',
        'reason_placeholder' => 'Reason (e.g. AC04)',
        'flash' => [
            'processed' => 'Return processed — original allocation compensated, item reopened.',
        ],
        'error' => [
            'same_transaction' => 'The allocation belongs to the return transaction itself.',
            'not_compensatable' => 'This allocation cannot be compensated.',
            'already_compensated' => 'This allocation has already been compensated.',
        ],
        'reason' => [
            'amount' => 'Amount matches',
            'reference' => 'Reference match',
            'mandate' => 'Mandate reference',
            'date' => 'Date proximity',
        ],
    ],
    'account' => [
        'flash' => [
            'created' => 'Bank account created.',
            'updated' => 'Bank account updated.',
            'deleted' => 'Bank account deleted.',
        ],
        'error' => [
            'duplicate_iban' => 'A bank account already exists for this IBAN.',
        ],
    ],
    'statement' => [
        'provisional' => 'provisional',
        'superseded' => 'superseded',
        'provisional_hint' => 'Provisional statement (:format): these transactions are for preview only. They are neither reconciled nor posted and do not count towards liquidity or key figures. The binding account statement (CAMT.053 or MT940) for the same account replaces them.',
        'superseded_hint' => 'Superseded on :date by the binding account statement.',
        'chain_gap_hint' => 'Business days are missing between the previous statement (until :date) and this one. Please import the missing statement.',
        'chain_mismatch_hint' => 'The opening balance (:opening) differs from the closing balance of the previous statement (:previous).',
    ],
    'empty' => [
        'statements' => 'No bank statements imported yet.',
        'transactions' => 'No transactions in this statement.',
        'suggestions' => 'No suggestions – allocate manually or set aside.',
        'accounts' => 'No bank accounts created yet.',
    ],
    'incoming' => [
        'label' => 'Incoming invoice',
        'discount_note' => 'Cash discount granted by the supplier',
        'payments' => 'Payments',
        'show_statement' => 'Open bank statement',
        'open_amount' => 'Still open',
        'paid' => 'Fully paid',
    ],
];
