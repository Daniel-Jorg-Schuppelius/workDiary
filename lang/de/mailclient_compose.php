<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_compose.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'title' => 'Entwürfe',
    'subtitle' => 'Angefangene Nachrichten. Nur Sie sehen Ihre Entwürfe.',
    'back' => 'E-Mail',
    'no_subject' => '(ohne Betreff)',
    'no_recipients' => 'Noch kein Empfänger',
    'prefix' => [
        'reply' => 'AW: ',
        'forward' => 'WG: ',
    ],
    'quote' => [
        'reply_header' => 'Am :date schrieb :sender:',
        'forward_header' => '-------- Weitergeleitete Nachricht --------',
        'subject' => 'Betreff',
        'date' => 'Datum',
        'from' => 'Von',
        'to' => 'An',
        'cc' => 'Cc',
    ],
    'action' => [
        'compose' => 'Neue Nachricht',
        'drafts' => 'Entwürfe',
        'all_drafts' => 'Alle Entwürfe',
        'reply' => 'Antworten',
        'reply_all' => 'Allen antworten',
        'forward' => 'Weiterleiten',
        'edit' => 'Bearbeiten',
        'delete' => 'Löschen',
    ],
    'dialog' => [
        'group_options' => 'Versandoptionen',
        'priority' => 'Priorität',
        'scheduled_at' => 'Später senden',
        'scheduled_hint' => 'Leer lassen, um gleich zu senden. Bis zur Übergabe können Sie den Versand im Postausgang abbrechen.',
        'read_receipt' => 'Lesebestätigung anfordern',
        'read_receipt_hint' => 'Ob eine Bestätigung kommt, entscheidet der Empfänger; nicht jedes Programm unterstützt sie.',
        'template' => 'Vorlage',
        'template_none' => 'Vorlage wählen …',
        'template_apply' => 'Einfügen',
        'template_manage' => 'Vorlagen verwalten',
        'title_new' => 'Neue Nachricht',
        'title_reply' => 'Antworten',
        'title_reply_all' => 'Allen antworten',
        'title_forward' => 'Weiterleiten',
        'title_edit' => 'Entwurf bearbeiten',
        'group_recipients' => 'Absender und Empfänger',
        'group_message' => 'Nachricht',
        'group_attachments' => 'Anhänge',
        'account' => 'Postfach',
        'from' => 'Von',
        'to' => 'An',
        'cc' => 'Cc',
        'bcc' => 'Bcc',
        'subject' => 'Betreff',
        'body' => 'Text',
        'addresses_hint' => 'Mehrere Adressen mit Komma trennen.',
        'bcc_hint' => 'Bcc-Empfänger sehen die übrigen Empfänger nicht und werden nie in Antworten übernommen.',
        'attachments_add' => 'Dateien anhängen',
        'attachments_hint' => 'Bis :max je Datei, zusammen höchstens :total.',
        'source_attachments' => 'Anhänge der Nachricht mitsenden',
        'from_source' => 'aus der Nachricht',
        'remove_attachment' => ':name entfernen',
        'appendix' => 'Beim Versand unter Ihrem Text',
        'appendix_hint' => 'Signatur, Fußzeile der Organisation und Zitat werden beim Versand angefügt.',
        'private_hint' => 'Dieser Entwurf ist nur für Sie sichtbar, auch in einem gemeinsamen Postfach.',
        'save' => 'Entwurf speichern',
        'delete' => 'Entwurf löschen',
    ],
    'status' => [
        'template_applied' => 'Vorlage eingefügt.',
        'idle' => 'Wird beim Schreiben automatisch gespeichert.',
        'saving' => 'Wird gespeichert …',
        'saved' => 'Gespeichert um :time.',
        'failed' => 'Speichern fehlgeschlagen. Ihre Eingaben bleiben im Dialog; der zuletzt gespeicherte Stand bleibt erhalten.',
        'invalid' => 'Nicht gespeichert: :error',
    ],
    'conflict' => [
        'message' => 'Dieser Entwurf wurde inzwischen an anderer Stelle gespeichert, zum Beispiel in einem zweiten Tab. Ihre Änderungen hier wurden nicht gespeichert.',
        'reload' => 'Neuesten Stand laden',
    ],
    'error' => [
        'address_invalid' => '„:address“ ist keine gültige E-Mail-Adresse.',
        'header_injection' => 'Zeilenumbrüche und Steuerzeichen sind hier nicht erlaubt.',
        'too_many_recipients' => 'Eine Nachricht kann höchstens :max Empfänger haben.',
        'attachment_too_large' => 'Ein Anhang darf höchstens :size groß sein.',
        'attachments_total' => 'Alle Anhänge zusammen dürfen höchstens :size groß sein.',
        'too_many_attachments' => 'Eine Nachricht kann höchstens :max Anhänge haben.',
        'account_invalid' => 'Dieses Postfach steht Ihnen zum Verfassen nicht zur Verfügung.',
    ],
    'confirm' => [
        'delete' => 'Diesen Entwurf mit allen hochgeladenen Anhängen löschen?',
    ],
    'flash' => [
        'saved' => 'Entwurf gespeichert.',
        'deleted' => 'Entwurf gelöscht.',
        'attachment_removed' => 'Anhang entfernt.',
    ],
    'open' => [
        'title' => 'Offene Entwürfe',
        'saved' => 'gespeichert :time',
    ],
    'column' => [
        'subject' => 'Betreff',
        'recipients' => 'An',
        'account' => 'Postfach',
        'mode' => 'Art',
        'saved' => 'Gespeichert',
        'attachments' => 'Anhänge',
    ],
    'empty' => [
        'title' => 'Keine Entwürfe',
        'message' => 'Angefangene Nachrichten erscheinen hier, sobald sie gespeichert sind.',
    ],
];
