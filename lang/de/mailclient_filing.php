<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_filing.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'action' => [
        'open' => 'Zuordnen',
    ],

    'dialog' => [
        'title' => 'In die Fachakte übernehmen',
        'submit' => 'Übernehmen',
        'existing' => 'Diese Nachricht liegt bereits hier:',
        'body_failure' => 'Der Text kann gerade nicht geladen werden; ohne ihn ist keine Übernahme möglich. :reason',
        'target_group' => 'Ziel',
        'target_hint' => 'Abgelegt wird beim genauesten Ziel: Auftrag vor Projekt vor Kunde. Vorschläge stammen aus Absender und Referenznummern; bitte prüfen Sie sie.',
        'customer_search' => 'Kunden suchen…',
        'suggested' => 'Vorschläge',
        'all_customers' => 'Alle Kunden',
        'order_hint' => 'Offene Aufträge, die Sie sehen dürfen.',
        'attachments_group' => 'Anhänge',
        'attachments_hint' => 'Übernommen werden nur die markierten Anhänge.',
        'attachment_too_large' => 'Zu groß für die Übernahme.',
        'attachment_unchecked' => 'Dateityp nicht zugelassen.',
        'storage_hint' => 'In der Dokumentenablage werden die Anhänge eigene Dokumente am Ziel.',
        'storage' => [
            'note' => 'An der Notiz',
            'documents' => 'In der Dokumentenablage',
        ],
        'visibility_title' => 'Wer die Übernahme sieht',
        'visibility_body' => 'Die Nachricht wird eine Notiz am Ziel. Lesen kann sie jede Person, die dort Notizen sehen darf, auch ohne Zugriff auf dieses Postfach.',
        'visibility_scope' => 'Übernommen werden Absender, Empfänger, Datum, Betreff, Text und die markierten Anhänge. Bcc, der übrige Verlauf und die Bearbeitung im Team bleiben im Postfach; das Postfach selbst öffnet sich dadurch niemandem.',
        'confidential_hint' => 'Vertrauliche Notizen sehen nur Sie und Personen mit dem Recht für vertrauliche Notizen.',
    ],

    'field' => [
        'customer' => 'Kunde',
        'project' => 'Projekt',
        'order' => 'Auftrag',
        'storage_target' => 'Anhänge ablegen',
        'confidential' => 'Vertraulich',
    ],

    'reason' => [
        'vat_id' => 'USt-IdNr.',
        'accounting_number' => 'Kundennummer der Buchhaltung',
        'email' => 'E-Mail-Adresse',
        'company_zip' => 'Firma und Postleitzahl',
        'name' => 'Name',
    ],

    'error' => [
        'target_required' => 'Bitte wählen Sie einen Kunden, ein Projekt oder einen Auftrag.',
        'body_unavailable' => 'Der Text der Nachricht kann gerade nicht geladen werden.',
        'attachment_unavailable' => 'Der Anhang „:name“ kann gerade nicht geladen werden.',
        'attachment_rejected' => 'Der Anhang „:name“ ist als Dateityp nicht zugelassen.',
        'attachment_too_large' => 'Der Anhang „:name“ ist zu groß.',
        'total_too_large' => 'Die markierten Anhänge sind zusammen zu groß. Bitte wählen Sie weniger aus.',
        'busy' => 'Diese Nachricht wird gerade übernommen. Bitte versuchen Sie es gleich noch einmal.',
    ],

    'flash' => [
        'created' => 'In die Fachakte übernommen (:kind: :target).',
        'existing' => 'Die Nachricht lag bereits in der Fachakte (:kind: :target); es wurde nichts doppelt angelegt.',
    ],

    'panel' => [
        'title' => 'Fachakte',
        'filed_by' => 'Übernommen von :name am :at',
        'someone' => 'Jemand',
        'open' => 'Notiz öffnen',
    ],

    'order_fallback' => 'Auftrag ohne Titel',
];
