<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : address_book.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'title' => 'Address book',
    'intro' => 'Your personal contacts and the shared address book. Personal contacts are only visible to the person who created them.',
    'empty' => 'No contacts found',
    'confirm_delete' => 'Delete this contact?',
    'conflict' => 'The contact has been changed in the meantime. Please open it again and check the current version.',
    'action' => [
        'create' => 'New contact',
        'edit' => 'Edit contact',
        'delete' => 'Delete',
        'save' => 'Save',
        'share' => 'Share with everyone',
        'import' => 'Import',
        'export' => 'Export',
        'external' => 'External participants',
    ],
    'export' => [
        'vcf' => 'As vCard',
        'csv' => 'As CSV (Outlook)',
    ],
    'filter' => [
        'search' => 'Search',
        'search_placeholder' => 'Name, company, address or phone …',
        'book' => 'Address book',
    ],
    'book' => [
        'all' => 'All contacts',
        'personal' => 'Personal',
        'shared' => 'Shared',
    ],
    'field' => [
        'name' => 'Name',
        'company' => 'Company',
        'job_title' => 'Job title',
        'email' => 'Email',
        'phone' => 'Phone',
        'mobile' => 'Mobile',
        'note' => 'Note',
        'book' => 'Address book',
        'shared_by' => 'Shared by',
    ],
    'group' => [
        'contact' => 'Contact',
        'address' => 'Postal address',
    ],
    'flash' => [
        'created' => 'Contact added to your personal address book.',
        'updated' => 'Contact saved.',
        'deleted' => 'Contact deleted.',
        'shared' => 'The contact is now in the shared address book.',
    ],
    'validation' => [
        'identity_required' => 'Please enter at least a name, a company or an email address.',
    ],
    'share' => [
        'title' => 'Share with everyone',
        'intro' => 'The contact moves to the shared address book. Everyone in your organisation can then see it and choose it as a recipient; it is no longer personal.',
        'submit' => 'Share',
        'duplicates' => 'The shared address book already has entries for this person (:count). Please decide.',
        'decision' => 'How would you like to proceed?',
        'separate' => 'Share as a separate entry',
        'merge' => 'Complete “:name”: fill in empty fields, my personal contact is removed',
        'merge_target_invalid' => 'The selected entry is no longer in the shared address book.',
        'duplicate_decision_required' => 'This person is already in the shared address book. Choose whether to share a separate entry or to complete the existing one.',
    ],
    'import' => [
        'title' => 'Import contacts',
        'hint' => 'vCard (.vcf) or CSV from Outlook or Google, at most :max contacts. The contacts go into your personal address book; before saving you will see a preview with duplicates.',
        'file' => 'File',
        'preview' => 'Preview',
        'preview_title' => 'Review import',
        'preview_intro' => 'Review the findings and decide on duplicates. Nothing is saved until you click “Apply”.',
        'confirm' => 'Apply',
        'rows_title' => 'Contacts from the file',
        'line' => 'Row',
        'finding' => 'Finding',
        'decision' => 'Decision',
        'unreadable' => 'The file cannot be read as vCard or CSV.',
        'empty' => 'The file contains no contacts.',
        'too_many' => 'The file contains more than :max contacts. Please split it.',
        'done' => 'Import finished: :created new, :updated updated, :skipped skipped, :changed changed since the preview, :invalid invalid.',
        'status' => [
            'new' => 'New',
            'duplicate_personal' => 'Already in your address book',
            'duplicate_shared' => 'Already in the shared address book',
            'duplicate_file' => 'Duplicate in the file',
            'invalid' => 'Invalid',
        ],
        'decisions' => [
            'skip' => 'Skip',
            'update' => 'Update existing',
            'create' => 'Create new',
        ],
    ],
    'recipients' => [
        'label' => 'Recipient suggestions',
    ],
    'source' => [
        'personal' => 'Personal',
        'shared' => 'Shared',
        'customer' => 'Customer',
        'supplier' => 'Supplier',
        'external' => 'External',
        'mail' => 'Mail partner',
    ],
    'privacy' => [
        'title' => 'Address books',
        'personal' => 'Personal address books (with your email address)',
        'shared' => 'Shared address book of the organisation',
    ],
];
