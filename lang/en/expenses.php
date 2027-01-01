<?php
/*
 * Created on   : Fri May 22 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : expenses.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'error' => [
        'self_approval' => 'You cannot approve your own expense.',
        'receipt_required' => 'The category ":category" requires a receipt. The expense is saved but not submitted — upload the receipt and then submit it.',
        'receipt_required_change' => 'The category ":category" requires a receipt. The change was not saved — upload the receipt first, then switch the category.',
        'receipt_required_approve' => 'The category ":category" requires a receipt, but the expense has none. Have the receipt added or reject the expense.',
        'not_submittable' => 'Only drafts and rejected expenses can be submitted. This expense has the status “:status”.',
        'invalid_transition' => 'The action :action is not possible in status :status.',
        'exchange_rate_missing' => 'The expense “:expense” is in :currency, the invoice in :target. No exchange rate is stored for :month, so no expense was added. Maintain the monthly rate in accounting under “Posting rules” → “Exchange rates”, then add the expenses again.',
    ],
    'per_diem' => [
        'overnight' => 'Stayed overnight?',
        'overnight_hint' => 'Only counts for trips past midnight. Without an overnight stay, for example for night work, a rate is due only for more than 8 hours. The calculation that is better for you applies: each day on its own or both days together.',
        'overnight_open' => 'It is not stated whether there was an overnight stay. The calculation assumes one. Please add this under “Edit” before you submit the trip.',
        'overnight_conflict' => 'Accommodation provided by the employer and a trip without an overnight stay exclude each other.',
        'with_overnight' => 'With overnight stay',
        'without_overnight' => 'Without overnight stay',
        'without_overnight_note' => 'Without an overnight stay, the better calculation applies: each day on its own or both days together (section 9 (4a) sentence 3 EStG, BMF letter of 25 November 2020, para. 47). If only one of two days has a rate, the meals of both days reduce it.',
        'not_stated' => 'Not stated',
        'limit' => [
            'until' => 'until :date',
            'not_running' => 'not running',
            'late' => '{1} The three-month limit for “:location” ran from :from to :until. One day of this trip is later; there is no tax-free allowance for it any more.|[2,*] The three-month limit for “:location” ran from :from to :until. :count days of this trip are later; there is no tax-free allowance for them any more.',
        ],
        'cancel_blocked' => 'The expense for this trip has already been approved, reimbursed, invoiced or corrected. The trip can therefore no longer be cancelled.',
        'nothing_due' => 'No per-diem allowance is due for this trip. It cannot be submitted as an expense.',
    ],
    'receipt' => [
        'no_vendor' => 'No vendor',
        'link_title' => 'Accounting voucher',
        'link' => 'Link',
        'unlink' => 'Remove link',
        'unlink_confirm' => 'Really remove the link to the accounting voucher? The expense will count as its own cost again.',
        'suggestions_hint' => 'Vouchers with the same amount within the time window. Linking confirms it is the same transaction — the expense then stops counting twice.',
        'no_suggestions' => 'No matching voucher found',
        'no_suggestions_hint' => 'Without a link the expense is reported separately as an internal expense.',
        'no_provider' => 'No accounting system connected',
        'no_provider_hint' => 'Without a connected accounting system there are neither voucher suggestions nor a hand-over — the expense is reported separately as an internal expense.',
        'linked' => 'Voucher :number linked.',
        'unlinked' => 'Link removed.',
        'voucher_unknown' => 'The selected document is unknown or not a purchase document of this organisation.',
        'voucher_taken' => 'Document :number is already linked to another expense.',
        'push_unsupported' => ':program does not accept expenses as documents — link an existing document instead.',
        'push_unclear' => 'The accounting system did not give a clear answer, so the voucher may exist. Please check there first and link an existing voucher instead of transferring again.',
        'files_pending' => 'The voucher has been created, but the receipt is not attached yet. “Add files” only sends the files again; no second voucher is created.',
        'files_retry' => 'Add files',
        'files_rejected' => 'The voucher has been created. The accounting system does not accept these files because of their format or size; please add them there by hand: :files',
        'title' => 'Receipt file',
        'hint' => 'Attach the receipt to the expense — without it the expense can neither be verified on its own nor handed to accounting later.',
        'required_hint' => 'This category requires a receipt. You can save at any time; the expense can only be submitted once a receipt is attached ("Receipt file" action in the list).',
        'replace_hint' => 'To replace the receipt, upload the new one first, then delete the old one. After approval no receipt can be deleted.',
        'required_present' => 'This category requires a receipt — it is attached.',
    ],
    'title' => [
        'index'           => 'Expenses',
        'create'          => 'Record expense',
        'edit'            => 'Edit expense',
        'inbox'           => 'Expense approval',
        'category_index'  => 'Expense categories',
        'category_create' => 'Create expense category',
        'category_edit'   => 'Edit expense category',
    ],

    'intro' => [
        'category' => 'Expense categories group receipts (e.g. meals, lodging, hospitality) and control defaults such as tax rate, required receipt upload and whether the expense is billable to customers by default. Icon and color define the appearance in lists and reports.',
    ],

    'field' => [
        'label'             => 'Label',
        'slug'              => 'Slug',
        'icon'              => 'Icon (material symbol)',
        'color'             => 'Color',
        'description'       => 'Description',
        'sort'              => 'Order',
        'is_active'         => 'Active',
        'default_tax_rate'  => 'Tax rate (default, %)',
        'requires_receipt'  => 'Receipt upload required',
        'default_billable'  => 'Billable to customer by default',
        'date'              => 'Receipt date',
        'category'          => 'Category',
        'vendor'            => 'Vendor',
        'amount_gross'      => 'Gross amount',
        'amount_net'        => 'Net amount',
        'tax_rate'          => 'Tax rate (%)',
        'tax_amount'        => 'Tax amount',
        'currency'          => 'Currency',
        'payment_method'    => 'Payment method',
        'project'           => 'Project',
        'customer'          => 'Customer',
        'task'              => 'Task',
        'billable'          => 'Billable to customer',
        'notes'             => 'Notes',
        'status'            => 'Status',
        'attachments'       => 'Receipts',
        'reimbursement_reference' => 'Reimbursement reference',
        'reject_reason'     => 'Rejection reason',
        'decided_at'        => 'Decided at',
        'reimbursed_at'     => 'Reimbursed at',
    ],

    'action' => [
        'create_category' => 'Create category',
        'create'   => 'Record expense',
        'submit'   => 'Submit for approval',
        'approve'  => 'Approve',
        'reject'   => 'Reject',
        'cancel'   => 'Cancel',
        'reimburse' => 'Mark as reimbursed',
        'export'   => 'Export CSV',
    ],

    'help' => [
        'color'          => 'Defines the accent color for icon, badge and highlights in lists.',
        'gross_first'    => 'Enter the gross amount from the receipt. Net and tax amount are calculated automatically.',
        'requires_receipt' => 'When active, at least one receipt attachment (photo/PDF) is required when recording.',
    ],

    'empty' => [
        'categories' => 'No expense categories yet.',
        'expenses'   => 'No expenses recorded yet.',
    ],

    'confirm' => [
        'delete_category' => 'Really delete this expense category?',
        'delete_expense'  => 'Really delete this expense?',
    ],
];
