<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mail_trust.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Echtheitsprüfung eingehender Mails (Feature 214, MVP-2059/2060).
return [
    'label' => 'Authenticity',
    'level' => 'Authenticity: :level',
    'unknown_reason' => 'Unknown reason',
    'attachment_unknown' => 'Attachment',
    'attachment_blocked' => 'Blocked',
    'attachment_released' => 'Released',
    'release_action' => 'Release',
    'release_confirm' => 'Release this attachment despite the warning? It can then be taken over and downloaded.',
    'iban_tail' => 'IBAN …:last4',
    'iban_state' => [
        'first' => 'Mentioned for the first time',
        'changed' => 'New from a known sender',
        'own_domain' => 'From your own domain',
        'known' => 'Known',
    ],
    'verify_action' => 'Verified by phone',
    'verify_confirm' => 'Have you confirmed the bank details with the sender via a known phone number? They will then count as known for this sender.',
    'flash' => [
        'released' => 'The attachment has been released.',
        'closed' => 'The case is already closed; attachments can no longer be released.',
        'not_blocked' => 'This attachment is not blocked.',
        'verified' => 'The bank details have been marked as verified by phone.',
        'not_verifiable' => 'These bank details cannot be marked as verified here.',
    ],
    'group' => 'Authenticity check',
    'field' => [
        'authserv_ids' => 'Identifier of your own verification service (authserv-id)',
        'authserv_ids_hint' => 'Name with which your incoming server starts its Authentication-Results header, e.g. mx.example.test; separate several with commas. Without an entry, no mail counts as confirmed. The server must add this line to every incoming mail itself.',
        'topmost' => 'Accept the topmost result line without identifier (Microsoft 365)',
        'topmost_hint' => 'Only for Microsoft 365 mailboxes: their result line carries no identifier. Applies to the topmost line only.',
    ],
    'privacy' => [
        'title' => 'Mail authenticity check',
        'family' => [
            'fingerprints' => 'Bank details mentioned in mails',
            'events' => 'Releases and verification notes',
        ],
        'column' => [
            'sender' => 'Sender',
            'iban_last4' => 'IBAN (last four digits)',
            'first_seen_at' => 'First seen',
            'is_change' => 'Change',
            'verified_at' => 'Verified by phone on',
            'occurred_at' => 'Time',
            'event' => 'Action',
            'sender_domain' => 'Sender domain',
        ],
    ],
    // Phase 206: Weitere eigene Domains (Feature 214, MVP-2082)
    'own_domains' => [
        'action' => 'Own domains',
        'title' => 'Additional own domains',
        'legend' => 'Domains of your organisation',
        'description' => 'If your organisation also writes from a second domain ending (such as “company.com” next to “company.de”), enter it here. Emails from there are then not treated as an imitation of your domain. If they come from a foreign server or mention bank details, the check still warns.',
        'field' => 'Domains',
        'hint' => 'One domain per line, such as company.com. Free email providers and domains of customers or suppliers are not allowed.',
        'detected' => 'Already recognised as your own (inboxes, shared mail accounts, contact address for e-invoices): :domains',
        // Phase 209: A — abgeleitete Domains, die auch eine Partei nutzt (MVP-2103)
        'conflicts' => 'Not counted as your own because a customer or supplier also uses them: :domains. If the domain is yours, the customer or supplier probably has a wrong address; please correct it there.',
        'saved' => 'The own domains have been saved.',
        'error' => [
            'invalid' => '“:domain” is not a valid domain.',
            'freemail' => '“:domain” belongs to a free email provider and cannot be an own domain.',
            'party' => '“:domain” is the domain of a customer or supplier and cannot be an own domain.',
            'too_many' => 'At most :max domains.',
        ],
    ],
    // Phase 206: Echtheitsurteil an der Eingangsrechnung (Feature 214, MVP-2096)
    'invoice' => [
        'title' => 'Authenticity of the source email',
        'new_party_untrusted' => 'The email this invoice came with is rated red: the sender\'s email address and IBAN are not prefilled. Only enter them after checking back through a known channel.',
        'checked_at' => 'Checked on',
        'released_at' => 'Released for payment',
        'held' => 'The email this invoice came with is rated red. The payment run only includes the invoice once two people with the right to release payments have released it — one, if there is no second. Ideally, check with the sender through a known channel first.',
        'yellow_hint' => 'The email this invoice came with is rated yellow. This is a hint; payment is not blocked.',
        'released_hint' => 'Rated red and released for payment. A new red verdict blocks it again.',
        'note' => 'Reason for the release',
        'note_hint' => 'For example: called the supplier back on the known number, sender and bank details confirmed.',
        'release_action' => 'Release for payment',
        'release_confirm' => 'Release the invoice for payment despite the email being rated red? The release is recorded in the journal with your name and the reason.',
        'badge_released' => 'Authenticity: red, released',
        'open' => 'Check authenticity',
        // Phase 209: A — vier Augen (MVP-2098), Prüfung der Bankverbindung (MVP-2099), Urteil über den Datei-Hash (MVP-2100)
        'first_released_at' => 'First release',
        'awaiting_second' => ':name has released this version. Payment stays blocked until a second person with the right to release payments releases it too.',
        'awaiting_second_self' => 'You have released this version. The second release must come from another person with the right to release payments.',
        'release_action_second' => 'Give second release',
        'sole_hint' => 'Released by one person: there is no second person in the organisation with the right to release payments.',
        'iban_verified_hint' => 'Released through the phone check of the bank details with the sender.',
        'verify_hint' => 'The invoice is red only because of its bank details (IBAN …:last4). If you have confirmed them with the sender using a known phone number, the note lifts the block; no second release is needed then.',
        'verify_action' => 'Bank details checked by phone',
        'verify_confirm' => 'Have you confirmed the bank details with the sender using a known phone number? They then count as known for this sender, and the invoice is released for payment.',
        'inherited_hint' => 'This file already came with a checked email. The verdict also applies to this receipt; an earlier release does not apply here.',
        'flash' => [
            'released' => 'The invoice is released for payment.',
            'stale' => 'The verdict has changed in the meantime. Please check it again.',
            'not_held' => 'This invoice is not blocked because of its authenticity.',
            'first_released' => 'Your release has been recorded. Payment stays blocked until a second person with the right to release payments releases it.',
            'same_person' => 'You have already released this version. The second release must come from another person.',
            'iban_verified' => 'The bank details are recorded as checked by phone, and the invoice is released for payment.',
            'not_verifiable' => 'The block is not due to the bank details alone; the check does not lift it here.',
            'inherited' => 'This file already came with an email on :date (authenticity: :level). The receipt takes over this verdict; if it is red, payment needs a new release.',
            'inherited_count' => ':count of them already came with an email and take over its authenticity verdict.',
        ],
    ],
    // Phase 209: A — Urteil in der Einzelansicht des Mailclients (Feature 214, MVP-2102)
    'mailclient' => [
        'title' => 'Authenticity according to the mail intake',
        'hint' => 'The verdict comes from the organisation\'s mail intake, which checked the same email. The mail client does not check by itself.',
        'open' => 'Go to record',
    ],
];
