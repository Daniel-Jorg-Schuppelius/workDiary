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
    'title' => 'Adressbuch',
    'intro' => 'Ihre persönlichen Kontakte und das gemeinsame Adressbuch. Persönliche Kontakte sieht nur, wer sie angelegt hat.',
    'empty' => 'Keine Kontakte gefunden',
    'confirm_delete' => 'Diesen Kontakt löschen?',
    'conflict' => 'Der Kontakt wurde inzwischen geändert. Bitte öffnen Sie ihn neu und prüfen Sie den aktuellen Stand.',
    'action' => [
        'create' => 'Neuer Kontakt',
        'edit' => 'Kontakt bearbeiten',
        'delete' => 'Löschen',
        'save' => 'Speichern',
        'share' => 'Für alle freigeben',
        'import' => 'Importieren',
        'export' => 'Exportieren',
        'external' => 'Externe Beteiligte',
    ],
    'export' => [
        'vcf' => 'Als vCard',
        'csv' => 'Als CSV (Outlook)',
    ],
    'filter' => [
        'search' => 'Suche',
        'search_placeholder' => 'Name, Firma, Adresse oder Telefon …',
        'book' => 'Adressbuch',
    ],
    'book' => [
        'all' => 'Alle Kontakte',
        'personal' => 'Persönlich',
        'shared' => 'Gemeinsam',
    ],
    'field' => [
        'name' => 'Name',
        'company' => 'Firma',
        'job_title' => 'Funktion',
        'email' => 'E-Mail',
        'phone' => 'Telefon',
        'mobile' => 'Mobil',
        'note' => 'Notiz',
        'book' => 'Adressbuch',
        'shared_by' => 'Freigegeben von',
    ],
    'group' => [
        'contact' => 'Kontakt',
        'address' => 'Anschrift',
    ],
    'flash' => [
        'created' => 'Kontakt in Ihr persönliches Adressbuch übernommen.',
        'updated' => 'Kontakt gespeichert.',
        'deleted' => 'Kontakt gelöscht.',
        'shared' => 'Kontakt steht jetzt im gemeinsamen Adressbuch.',
    ],
    'validation' => [
        'identity_required' => 'Geben Sie mindestens einen Namen, eine Firma oder eine E-Mail-Adresse an.',
    ],
    'share' => [
        'title' => 'Für alle freigeben',
        'intro' => 'Der Kontakt wechselt in das gemeinsame Adressbuch. Alle in Ihrer Organisation sehen ihn dann und können ihn als Empfänger wählen; er ist nicht mehr persönlich.',
        'submit' => 'Freigeben',
        'duplicates' => 'Im gemeinsamen Adressbuch gibt es schon Einträge zu dieser Person (:count). Bitte entscheiden Sie.',
        'decision' => 'Wie soll es weitergehen?',
        'separate' => 'Als eigenen Eintrag freigeben',
        'merge' => '„:name“ ergänzen: leere Felder übernehmen, mein persönlicher Kontakt entfällt',
        'merge_target_invalid' => 'Der gewählte Eintrag ist nicht mehr im gemeinsamen Adressbuch.',
        'duplicate_decision_required' => 'Im gemeinsamen Adressbuch steht diese Person schon. Wählen Sie, ob Sie einen eigenen Eintrag freigeben oder den vorhandenen ergänzen.',
    ],
    'import' => [
        'title' => 'Kontakte importieren',
        'hint' => 'vCard (.vcf) oder CSV aus Outlook oder Google, höchstens :max Kontakte. Die Kontakte kommen in Ihr persönliches Adressbuch; vor dem Speichern sehen Sie eine Vorschau mit Dubletten.',
        'file' => 'Datei',
        'preview' => 'Vorschau',
        'preview_title' => 'Import prüfen',
        'preview_intro' => 'Prüfen Sie den Befund und entscheiden Sie bei Dubletten. Gespeichert wird erst mit „Übernehmen“.',
        'confirm' => 'Übernehmen',
        'rows_title' => 'Kontakte aus der Datei',
        'line' => 'Zeile',
        'finding' => 'Befund',
        'decision' => 'Entscheidung',
        'unreadable' => 'Die Datei lässt sich nicht als vCard oder CSV lesen.',
        'empty' => 'Die Datei enthält keine Kontakte.',
        'too_many' => 'Die Datei enthält mehr als :max Kontakte. Bitte teilen Sie sie auf.',
        'done' => 'Import abgeschlossen: :created neu, :updated ergänzt, :skipped übersprungen, :changed seit der Vorschau geändert, :invalid ungültig.',
        'status' => [
            'new' => 'Neu',
            'duplicate_personal' => 'Schon in Ihrem Adressbuch',
            'duplicate_shared' => 'Schon im gemeinsamen Adressbuch',
            'duplicate_file' => 'Doppelt in der Datei',
            'invalid' => 'Ungültig',
        ],
        'decisions' => [
            'skip' => 'Überspringen',
            'update' => 'Vorhandenen aktualisieren',
            'create' => 'Neu anlegen',
        ],
    ],
    'recipients' => [
        'label' => 'Empfängervorschläge',
    ],
    'source' => [
        'personal' => 'Persönlich',
        'shared' => 'Gemeinsam',
        'customer' => 'Kunde',
        'supplier' => 'Lieferant',
        'external' => 'Extern',
        'mail' => 'Mailpartner',
    ],
    'privacy' => [
        'title' => 'Adressbücher',
        'personal' => 'Persönliche Adressbücher (mit Ihrer E-Mail-Adresse)',
        'shared' => 'Gemeinsames Adressbuch der Organisation',
    ],
];
