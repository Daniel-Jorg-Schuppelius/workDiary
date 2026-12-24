<?php
/*
 * Created on   : Sun Jul 05 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mail.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'title' => 'Email intake',
    'intro' => 'Mailboxes are polled regularly from the last position reached, including mails already read. New mails arrive as suggestions in the integration inbox, invoices in incoming invoices; processed mails are only flagged or moved, never deleted.',
    'to_inbox' => 'Go to matching inbox',
    'title_edit' => 'Edit mailbox',
    'to_inbox_count' => 'Go to matching inbox (:count)',

    'mailboxes_heading' => 'Mailboxes',
    'no_connections' => 'No mailbox connected yet.',
    'add_heading' => 'Add mailbox',

    'inbox' => [
        'invoice_action' => 'Take over as incoming invoice',
        'no_subject' => '(no subject)',
        'invoice_mailbox' => 'Invoice mailbox · :from',
        'book_action' => 'Book as communication note',
        'book_ticket_action' => 'Book as service ticket',
        'book_customer_placeholder' => '… customer (blank = detected sender)',
        // Rechnungsnachfrage und Notiz am Auftrag (Feature 166, MVP-1201)
        'inquiry_action' => 'Record as invoice inquiry',
        'inquiry_number_placeholder' => 'Invoice/document number',
        'order_action' => 'Book as note on the order',
        'order_placeholder' => '… choose order',
        'order_no_customer' => 'No customer',
        'invoice_review' => [
            'multiple' => 'Several invoices detected – please assign',
            'sender_unknown' => 'Invoice detected, sender unknown – please check',
            'no_customer' => 'Document detected, no customer assigned – please check',
            'generic' => 'Invoice detected – please check',
        ],
    ],

    'dms' => [
        'action' => 'Import into the document store',
        'origin' => 'Imported from email: :subject (Message-ID :message_id)',
        'imported' => 'Imported :count attachment(s) into the document store.',
        'none' => 'No importable attachments available.',
    ],

    'encryption' => [
        'none' => 'None',
    ],

    'field' => [
        'mailbox_address' => 'Mailbox address',
        'mailbox_address_hint' => 'Leave empty for the mailbox of the connected account. For a shared mailbox (e.g. invoices@…) the account needs full access to it in Exchange, and mail sending in the Microsoft 365 plugin must be reconnected afterwards so the app receives the Mail.ReadWrite.Shared permission.',
        'password_keep' => 'Leave empty to keep the stored password.',
        'fetch_since' => 'Fetch from',
        'fetch_since_hint' => 'Mails received before this day are not fetched. An earlier date fetches older mails.',
        'folder_hint_error' => 'The folder list could not be loaded (:error). Enter the folder manually and separate subfolders with “/”.',
        'folder_hint_select' => 'Folders of the mailbox; the list reloads after the mailbox address changes.',
        'folder_hint_unavailable' => 'The folder list could not be loaded (:error). Check the mailbox address and access.',
        'folder_hint_free' => 'After the first save, the dialog suggests the mailbox folders. Separate subfolders with “/”, e.g. INBOX/Invoices.',
        'einvoice_intake' => 'Invoice mailbox: take invoices from the attachments into incoming invoices',
        'einvoice_intake_hint' => 'Every PDF, XML or image file of a mail becomes an incoming invoice. Ideally choose a dedicated folder into which a rule sorts the invoices.',
        'callreport_intake' => 'Call report mailbox: take FRITZ!Box call lists (CSV) into the call list import',
        'name' => 'Label',
        'transport' => 'Transport',
        'host' => 'IMAP server',
        'port' => 'Port',
        'encryption' => 'Encryption',
        'username' => 'Username',
        'password' => 'Password',
        'folder' => 'Folder',
        'processed_folder' => 'Target folder (processed)',
        'processed_folder_placeholder' => 'optional, e.g. Processed',
        'processed_folder_none' => 'do not move',
        // Phase 209: B — Gesendet-Ordner (MVP-2109) und Ordner je Bearbeiter (MVP-2110).
        'sent_folder' => 'Sent folder',
        'sent_folder_none' => 'do not file',
        'sent_folder_placeholder' => 'optional, e.g. Sent',
        'sent_folder_hint' => 'Sent mails with an order tag in the subject are filed as an outgoing note on the order, starting on the day this is set.',
        'filing_folder_pattern' => 'Folder per assignee',
        'filing_folder_pattern_placeholder' => 'optional, e.g. Filed/:placeholder',
        'filing_folder_pattern_hint' => 'The fetch moves automatically filed mails to this folder on the server; :placeholder stands for the name of the responsible person. Leave empty to move nothing.',
        'active' => 'Active',
        'private_network' => 'Allow server in own network',
        'private_network_hint' => 'Only for a mail server in your own network or on this machine, e.g. 192.168.… or localhost. A server without encryption is only allowed with this option.',
    ],

    'action' => [
        'create' => 'New mailbox',
        'edit' => 'Edit',
        'backfill' => 'Fetch older mails',
        'activate' => 'Activate',
        'poll' => 'Poll now',
        'disconnect' => 'Disconnect',
        'save' => 'Save',
    ],

    'col' => [
        'purpose' => 'Usage',
        'fetch_since' => 'from :date',
        'sent_folder' => 'Sent: :folder',
        'filing_folder' => 'per assignee: :folder',
        'host' => 'Account',
        'status' => 'Status',
        'last_polled' => 'Last polled',
    ],

    'status' => [
        'error' => 'Error',
        'backfill_running' => 'Fetching older mails · :count processed',
        'active' => 'Active',
        'inactive' => 'Inactive',
    ],

    'flash' => [
        'invoice_imported' => 'Taken over into incoming invoices: :count.',
        'invoice_duplicate' => 'This invoice is already in incoming invoices.',
        'invoice_none' => 'None of the attachments is a PDF, XML or image file.',
        'invoice_failed' => 'Taking over into incoming invoices failed.',
        'backfill_started' => 'Backfill started. The next polls process the older mails in batches.',
        'activated' => 'Mailbox activated.',
        'chained_folders' => 'Note: a folder of this mailbox is also the fetch or processed folder of “:name”. Mails would be passed on between the entries.',
        'saved' => 'Mailbox saved.',
        'disconnected' => 'Mailbox disconnected.',
        'polled' => 'Poll started.',
        'booked' => 'Mail recorded as a communication entry.',
        'book_failed' => 'Recording failed.',
        'ticket_booked' => 'Mail booked as a service ticket.',
        'ticket_failed' => 'Ticket booking failed.',
        'dms_failed' => 'DMS import failed.',
        'already_resolved' => 'This entry has already been resolved.',
        'password_required' => 'A new mailbox requires a password.',
        'customer_required' => 'No customer assigned.',
        'inquiry_booked' => 'Inquiry for :number recorded.',
        'inquiry_not_found' => 'There is neither an invoice nor a document for :number.',
        'inquiry_ambiguous' => 'There are several documents for :number – please enter the exact number.',
        'inquiry_duplicate' => 'This message is already recorded as an inquiry.',
        'inquiry_failed' => 'The inquiry could not be recorded.',
        'order_booked' => 'E-mail booked as a note on the order.',
        'order_required' => 'No order selected.',
        'order_failed' => 'Booking to the order failed.',
    ],
    'transport' => [
        'imap' => 'IMAP mailbox',
    ],
    'access' => [
        'own_mailbox' => 'Mailbox of the connected account',
    ],
    'group' => [
        'mailbox' => 'Mailbox',
        'folders' => 'Folders and start date',
        'purpose' => 'Usage',
    ],
    'purpose' => [
        'invoices' => 'Invoices',
        'callreports' => 'Call lists',
        'inbox' => 'Inbox',
    ],
    'validation' => [
        'duplicate_folder' => 'There is already an entry with this folder for this account.',
    ],
    'backfill' => [
        'title' => 'Fetch older mails',
        'submit' => 'Fetch',
        'intro' => 'The next polls process all mails in the folder “:folder” from the chosen day on, including mails already read.',
        'note_folder' => 'Only this folder is fetched. For a general mailbox, create a second entry with the invoice folder.',
        'note_inbox' => 'Mails without an invoice arrive in the integration inbox as usual.',
        'note_duplicates' => 'Mails and files already taken over are recognised and not created twice.',
        'note_graph_limit' => 'Microsoft 365 returns at most 5,000 mails per pass.',
    ],
    'error' => [
        'transport_switched_off' => 'The plugin for the retrieval method “:transport” is switched off. Switch it on; the next retrieval catches up on the messages.',
        'folder_missing' => 'The folder “:folder” was not found in the mailbox.',
    ],
    'host_guard' => [
        'invalid_host' => '“:host” is not a valid server name.',
        'internal' => 'The server “:host” is in an internal network.',
        'unresolved' => 'The server “:host” could not be resolved.',
        'plaintext' => 'Without encryption only a server in your own network is allowed; over the internet the password would travel in plain text.',
        'opt_in_hint' => 'For a server in your own network, enable “:option”.',
        'port' => 'The port must be between 1 and 65535.',
        'encryption' => 'Unknown encryption; allowed are SSL, STARTTLS and none.',
    ],
    'reference' => [
        'customer_number' => 'Customer number in text: :number',
        'invoice_number' => 'Invoice number in text: :number',
        'project_number' => 'Project number in text: :number',
        // Phase 206: Mail-Ablage (Feature 215, MVP-2062)
        'order_tag' => 'Order reference: :title',
    ],
];
