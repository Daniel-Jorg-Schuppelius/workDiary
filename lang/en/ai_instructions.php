<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ai_instructions.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Anweisungsbibliothek und Kurzfassungen (Feature 025, MVP-2076).
return [
    'title' => 'Instructions',
    'subtitle' => 'Approved instructions for reply drafts, summaries and translations',
    'notice' => 'An approved instruction replaces the tone and length of the built-in instruction. Fixed rules on content, placeholders and data protection always apply. Only an approved version is used; nobody may approve a version they wrote or changed.',
    'empty' => 'No instructions yet — the built-in instruction applies everywhere.',
    'version_label' => ':purpose · version :version',
    'version_no' => 'Version :version',
    'approved_by' => 'approved on :date by :name',
    'written_by' => 'last changed by :name',
    'none_approved' => 'none — built-in instruction',
    'default' => 'Default',
    'choose' => 'Choose instruction',
    'used' => 'Instruction: :label',
    'builtin' => 'Built-in instruction',
    'field' => [
        'capability' => 'Capability',
        'purpose' => 'Purpose',
        'body' => 'Instruction',
        'in_use' => 'In use',
        'draft' => 'Draft',
        'author' => 'Written by',
        'editor' => 'Last changed by',
        'approved' => 'Approved',
        'withdrawn' => 'Withdrawn',
    ],
    'help' => [
        'purpose' => 'What the instruction is for, e.g. “Short, deadlines first”. Shown in the selection and on the result.',
        'body' => 'Tone, length and structure of the result. Do not include customer names or credentials; the text is sent to the AI service.',
        'four_eyes' => 'A draft is saved. Another person with the permission “Approve AI instructions” approves it; until then the previous version stays in use.',
    ],
    'action' => [
        'new' => 'New instruction',
        'edit_draft' => 'Edit draft',
        'new_version' => 'New version',
        'save_draft' => 'Save as draft',
        'versions' => 'Versions',
        'approve' => 'Approve',
        'discard' => 'Discard draft',
        'withdraw' => 'Withdraw',
        'make_default' => 'Use as default',
    ],
    'confirm' => [
        'approve' => 'Approve this version? It replaces the previously approved version immediately.',
        'discard' => 'Discard this draft?',
        'withdraw' => 'Withdraw the approved version? Afterwards the default instruction or the built-in one applies.',
    ],
    'flash' => [
        'saved' => 'Instruction created. The draft is awaiting approval.',
        'draft_saved' => 'Draft saved. It is awaiting approval.',
        'approved' => 'Version approved.',
        'discarded' => 'Draft discarded.',
        'withdrawn' => 'Instruction withdrawn.',
        'default_set' => 'The instruction is now the default for this capability.',
    ],
    'error' => [
        'not_draft' => 'Only a draft can be approved or discarded.',
        'own_version' => 'A version you wrote or changed must be approved by someone else.',
        'not_approved' => 'This instruction is not approved.',
    ],
    'summary' => [
        'title' => 'Summary',
        'hint' => 'Summarises the current version with AI; the previous summary is replaced.',
        'create' => 'Create summary',
        'regenerate' => 'Regenerate',
        'empty' => 'No summary yet.',
        'meta' => 'Created on :date by :name',
        'stale' => [
            'version' => 'There is a new version of the document since the summary was created.',
            'instruction' => 'The instruction has changed since the summary was created.',
        ],
        'error' => [
            'failed' => 'The summary could not be created.',
        ],
        'flash' => [
            'created' => 'Summary created.',
        ],
    ],
    'since_visit' => [
        'action' => 'Summary',
        'hint' => 'Summarises what is new with AI; nothing is stored.',
        'busy' => 'Creating summary …',
        'error' => [
            'empty' => 'There is nothing new to summarise since the reference point.',
        ],
    ],
];
