<?php
/*
 * Created on   : Wed Jun 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : communication.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'title' => [
        'index' => 'Kommunikation',
        'followups' => 'Offene Folgeaktionen',
        'notes' => 'Notizen',
        'note' => 'Notiz',
    ],

    'field' => [

        'tags' => 'Schlagwörter',
        'type' => 'Typ',
        'direction' => 'Richtung',
        'occurred_at' => 'Zeitpunkt',
        'subject' => 'Betreff',
        'body' => 'Inhalt / Verlauf',
        'result' => 'Ergebnis / Vereinbarung',
        'next_action' => 'Folgeaktion',
        'next_action_due_at' => 'Frist',
        'next_action_user' => 'Verantwortlich',
        'visibility' => 'Sichtbarkeit',
        'confidential' => 'Vertraulich',
        'customer_visible' => 'Für Kunden sichtbar',
        'participants' => 'Beteiligte',
        'participant_name' => 'Name',
        'participant_role' => 'Rolle',
        'participant_party' => 'Partei',
        'creator' => 'Erfasst von',
        'storage' => 'Ablage',
        'customer' => 'Kunde',
        'actions' => 'Aktionen',
        'direction_choose' => 'Bitte wählen',
        'private' => 'Nur für mich (privat)',
    ],

    'action' => [
        'create' => 'Notiz erfassen',
        'edit' => 'Bearbeiten',
        'save' => 'Speichern',
        'delete' => 'Löschen',
        'publish' => 'Für Kunden freigeben',
        'mark_confidential' => 'Vertraulich markieren',
        'unmark_confidential' => 'Vertraulichkeit aufheben',
        'complete_followup' => 'Folgeaktion erledigt',
        'add_participant' => 'Beteiligten hinzufügen',
        'remove_participant' => 'Beteiligten entfernen',
        'show' => 'Anzeigen',
    ],

    'flash' => [
        'created' => 'Kommunikationsnotiz wurde erfasst.',
        'updated' => 'Kommunikationsnotiz wurde aktualisiert.',
        'deleted' => 'Kommunikationsnotiz wurde gelöscht.',
        'published' => 'Notiz wurde für den Kunden freigegeben.',
        'confidential_set' => 'Notiz wurde als vertraulich markiert.',
        'confidential_unset' => 'Vertraulichkeit wurde aufgehoben.',
        'followup_completed' => 'Folgeaktion wurde als erledigt markiert.',
    ],

    'error' => [
        'internal_type_requires_internal_direction' => 'Interne Rücksprachen müssen die Richtung „Intern" haben.',
        'internal_direction_requires_internal_visibility' => 'Interne Kommunikation kann nicht für Kunden sichtbar sein.',
        'confidential_requires_internal_visibility' => 'Vertrauliche Notizen müssen intern bleiben.',
        'private_not_publishable' => 'Private Notizen bleiben bei der verfassenden Person und können nicht veröffentlicht werden.',
        'occurred_at_in_future' => 'Der Zeitpunkt darf nicht in der Zukunft liegen.',
        'due_before_occurrence' => 'Die Frist der Folgeaktion muss nach dem Kommunikationszeitpunkt liegen.',
        'unknown_type' => 'Unbekannter Kommunikationstyp.',
        'unknown_direction' => 'Unbekannte Richtung.',
        'confidential_not_publishable' => 'Vertrauliche Notizen können nicht für Kunden freigegeben werden.',
        'internal_not_publishable' => 'Interne Kommunikation kann nicht für Kunden freigegeben werden.',
        'no_followup' => 'Diese Notiz hat keine Folgeaktion.',
        'organization_note_not_publishable' => 'Interne Notizen der Organisation können nicht für Kunden freigegeben werden.',
        'call_requires_external_direction' => 'Bei einem Telefonat bitte angeben, ob es eingehend oder ausgehend war.',
        'direction_required' => 'Bitte eine Richtung wählen.',
        'private_locked' => 'Eine private Notiz bleibt privat, und eine geteilte Notiz wird nicht nachträglich privat.',
        'private_confidential' => 'Eine private Notiz lässt sich nicht als vertraulich markieren; sie ist ohnehin nur für Sie sichtbar.',
        'private_assignee' => 'Die Folgeaktion einer privaten Notiz kann nur Ihnen selbst zugeordnet werden.',
    ],

    'badge' => [
        'confidential' => 'Vertraulich',
        'followup_done' => 'Erledigt',
    ],

    'subtitle' => [
        'notes' => 'Notizen schnell festhalten und wiederfinden – intern oder beim Kunden.',
    ],

    'storage' => [
        'all' => 'Alle Ablagen',
        'internal' => 'Intern',
        'customer' => 'Kunde',
    ],

    'filter' => [

        'all_tags' => 'Alle Schlagwörter',
        'search' => 'Suche',
        'search_placeholder' => 'Betreff oder Inhalt …',
        'all_customers' => 'Alle Kunden',
        'all_types' => 'Alle Arten',
        'open_followups' => 'Offene Wiedervorlagen',
    ],

    'hint' => [

        'tags' => 'Mehrere durch Komma trennen, z. B. Wartung, Heizung.',
        'customer_not_published' => 'Die Notiz erscheint in der Kundenakte, aber nicht im Kundenportal.',
        'private' => 'Niemand sonst sieht die Notiz, auch die Administration nicht. Sie wird nie geteilt.',
        'private_note' => 'Private Notiz: nur für Sie sichtbar. Sie bleibt privat.',
    ],

    'section' => [
        'more' => 'Weitere Angaben',
    ],

    'empty' => 'Noch keine Kommunikationsnotizen vorhanden.',
    'empty_filtered' => 'Keine Notizen gefunden.',
    'confirm_delete' => 'Kommunikationsnotiz wirklich löschen?',
    'confirm_publish' => 'Notiz wirklich für den Kunden sichtbar machen?',
    'convert' => [
        'action' => 'In Wissensartikel überführen',
        'error' => [
            'confidential' => 'Vertrauliche Notizen lassen sich nicht in einen Wissensartikel überführen.',
        ],
        'flash' => [
            'created' => 'Wissensartikel als Entwurf angelegt; er verweist auf die Notiz.',
            'existing' => 'Diese Notiz wurde bereits überführt.',
        ],
    ],

    'mail' => [
        'section' => 'E-Mail',
        'from' => 'Absender',
        'to' => 'Empfänger',
        'cc' => 'CC',
        'received_at' => 'Empfangen',
        'sent_at' => 'Gesendet',
        'mailbox' => 'Postfach',
        'reply_to' => 'Antwortadresse',
        'inquiry' => 'Rechnungsnachfrage',
        'inquiry_number' => 'Nachfrage zu Rechnung :number',
        'notification_title' => 'E-Mail von :sender zu :customer',
        'notification_message' => ':subject — Nachfrage zu Rechnung :number',
    ],

    'reply' => [
        'title' => 'Auf E-Mail antworten',
        'action' => 'Antworten',
        'action_send' => 'Senden',
        'recipients_legend' => 'Empfänger',
        'recipients' => 'An',
        'recipients_hint' => 'Mehrere Adressen durch Komma trennen.',
        'cc' => 'CC',
        'body_legend' => 'Antwort',
        'body' => 'Text',
        'subject_prefix' => 'AW: ',
        'quote_header' => 'Am :date schrieb :sender:',
        'quote_hint' => 'Die ursprüngliche Nachricht wird unter Ihrer Antwort zitiert.',
        'reply_to_hint' => 'Antworten gehen an :address und erscheinen wieder im Mail-Eingang.',
        'signature_legend' => 'Signatur und Fußzeile',
        'signature_hint' => 'Wird unter Ihrer Antwort angefügt. Die Signatur pflegen Sie im Profil, die Fußzeile die Organisation in den Einstellungen.',
        'error' => [
            'recipients' => 'Bitte mindestens eine gültige E-Mail-Adresse angeben.',
            'invalid_address' => 'Ungültige E-Mail-Adresse: :address',
        ],
        'flash' => [
            'sent' => 'Die Antwort wurde gesendet und als Notiz abgelegt.',
            'failed' => 'Die Antwort konnte nicht gesendet werden. Details stehen im Protokoll.',
        ],
    ],

    'work_queue' => [
        'source' => 'Wiedervorlagen aus Notizen',
        'private' => 'Private Notiz',
    ],

    'privacy' => [
        'authored' => 'Eigene Kommunikationsnotizen (auch private)',
        'involved' => 'Notizen anderer, in denen Sie zuständig oder beteiligt sind',
        'private_mentions' => 'Private Notizen anderer, in denen Sie als beteiligt genannt sind',
    ],
];
