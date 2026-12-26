<?php
/*
 * Created on   : Thu Aug 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : circular.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

return [
    'title' => 'Rundschreiben',
    'subtitle' => 'Geschäftsmitteilungen an einen gefilterten Kundenkreis',
    'empty' => 'Noch kein Rundschreiben angelegt.',
    'empty_recipients' => 'Keine Empfänger erfasst.',
    'created' => 'Rundschreiben angelegt.',
    'sent' => 'Versand gestartet — läuft im Hintergrund; der Stand erscheint je Empfänger in der Nachweisliste.',
    'already_sent' => 'Dieses Rundschreiben wurde bereits versendet.',
    'no_recipients' => 'Der gewählte Filter trifft auf keinen Kunden zu.',
    'mandatory_short' => 'Pflichtmitteilung',
    'portal_short' => 'Im Portal sichtbar',
    'no_email' => 'keine E-Mail-Adresse',
    'confirm_send' => 'Rundschreiben jetzt an :count Empfänger versenden?',
    'body_hint' => 'Platzhalter: :firma, :kunde, :ansprechpartner',
    'attachment_hint' => 'Optional: eine Datei, die jeder Mail beiliegt.',
    'template' => [
        'heading' => 'Vorlagen',
        'save' => 'Als Vorlage speichern',
        'saved' => 'Vorlage gespeichert.',
        'use' => 'Aus Vorlage anlegen',
        'based_on' => 'Auf Grundlage der Vorlage „:subject“.',
        'attachments' => 'Aus der Vorlage kommen mit: :names',
        'not_sendable' => 'Eine Vorlage wird nicht versendet — legen Sie daraus ein Rundschreiben an.',
    ],
    'mandatory_hint' => 'Pflichtmitteilungen gehen auch an Kunden, die Sammelmails abbestellt haben — nur für rechtlich gebotene Informationen.',
    'portal_hint' => 'Die Mitteilung erscheint zusätzlich im Kundenportal.',

    'audience' => [
        'heading' => 'Empfänger (:count)',
    ],

    'approved' => 'Rundschreiben freigegeben.',
    'approved_by' => 'Freigegeben von :name',
    'approval_pending' => 'Freigabe steht aus',

    'error' => [
        'approval_missing' => 'Der Versand braucht die Freigabe einer zweiten Person.',
        'approval_self' => 'Wer das Rundschreiben angelegt hat, kann es nicht selbst freigeben.',
    ],

    'action' => [
        'approve' => 'Freigeben',
        'create' => 'Rundschreiben anlegen',
        'save_draft' => 'Als Entwurf speichern',
        'send' => 'Versenden',
        'show' => 'Ansehen',
    ],

    'column' => [
        'subject' => 'Betreff',
        'status' => 'Status',
        'recipients' => 'Empfänger',
        'skipped' => 'Nicht erreicht',
        'sent_at' => 'Versendet am',
        'customer' => 'Kunde',
        'email' => 'E-Mail',
    ],

    'field' => [
        'attachment' => 'Anhang',
        'body' => 'Text',
        'is_mandatory' => 'Pflichtmitteilung',
        'portal_notice' => 'Im Kundenportal anzeigen',
    ],

    'filter' => [
        'search' => 'Suche',
        'city' => 'Ort',
        'zip_prefix' => 'PLZ beginnt mit',
        'zip_hint' => 'z. B. 30 für den Raum Hannover',
        'with_active_projects' => 'nur Kunden mit aktivem Projekt',
    ],

    'status' => [
        'draft' => 'Entwurf',
        'sending' => 'wird versendet',
        'sent' => 'versendet',
    ],

    'recipient_status' => [
        'pending' => 'offen',
        'sent' => 'zugestellt',
        'skipped' => 'übersprungen',
        'failed' => 'fehlgeschlagen',
    ],

    'reason' => [
        'no_email' => 'keine E-Mail-Adresse hinterlegt',
    ],

    // Phase 206: benannte Verteiler, Bereich und formatierter Text (Feature 119, MVP-2068).
    'list' => [
        'heading' => 'Verteiler',
        'field' => 'Verteiler',
        'none' => 'ohne Verteiler (Filter unten)',
        'hint' => 'Ein Verteiler bringt Filter, ergänzte und ausgenommene Kunden und den Bereich mit; das Rundschreiben übernimmt ihn beim Speichern.',
        'name' => 'Name',
        'included' => 'Zusätzlich aufnehmen',
        'included_hint' => 'Kunden, die unabhängig vom Filter dazugehören. Ohne Filter bilden sie allein den Kreis.',
        'excluded' => 'Ausnehmen',
        'excluded_hint' => 'Diese Kunden erhalten Rundschreiben über diesen Verteiler nie.',
        'count' => ':count Empfänger',
        'new' => 'Neuer Verteiler',
        'edit' => 'Verteiler bearbeiten',
        'delete' => 'Verteiler löschen',
        'delete_confirm' => 'Verteiler löschen? Bereits angelegte Rundschreiben behalten ihren Empfängerkreis.',
        'saved' => 'Verteiler gespeichert.',
        'deleted' => 'Verteiler gelöscht.',
        'empty' => 'Noch kein Verteiler angelegt.',
        'from' => 'Verteiler: :name',
    ],
    'area' => [
        'field' => 'Empfänger je Kunde',
        'main' => 'Hauptkontakt',
        'hint' => 'Mit Bereich erhält der zuständige Ansprechpartner die Mail, ohne zuständige Person der Hauptkontakt.',
        'shown' => 'Bereich: :area',
    ],
    'body_html_hint' => 'Fett, Kursiv, Listen und Links. Platzhalter: :firma, :kunde, :ansprechpartner',
    'insert' => [
        'company' => 'Firma',
        'customer' => 'Kunde',
        'contact' => 'Ansprechpartner',
    ],
];
