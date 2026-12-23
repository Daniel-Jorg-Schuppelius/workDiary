<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : calendar_sharing.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'level' => [
        'availability' => 'Nur Verfügbarkeit',
        'read' => 'Details lesen',
        'edit' => 'Bearbeiten',
    ],
    'level_hint' => [
        'availability' => 'Sieht nur, wann Sie belegt sind — ohne Titel, Ort und Teilnehmende.',
        'read' => 'Sieht Ihre Termine mit Titel, Ort und Teilnehmenden. Private Termine bleiben „belegt“.',
        'edit' => 'Darf außerdem Termine in Ihrem Kalender anlegen und ändern. Private Termine bleiben „belegt“.',
    ],
    'busy' => 'Belegt',
    'busy_of' => 'Belegt · :name',
    'conflict' => 'Inzwischen hat jemand anderes den Termin geändert. Schließen Sie den Dialog und öffnen Sie den Termin neu, um den aktuellen Stand zu sehen.',
    'page' => [
        'subtitle' => 'Eigene Termine, freigegebene Kalender, Bereitschaft, Notdienst und Fristen im Überblick.',
    ],
    'layer' => [
        'label' => 'Kalender',
        'own' => 'Meine Termine',
        'duty' => 'Dienste',
        'modules' => 'Fristen',
    ],
    'legend' => [
        'own' => 'Meine Termine',
        'shared' => 'Freigegebene Kalender',
    ],
    'action' => [
        'new_appointment' => 'Termin',
        'shares' => 'Kalender freigeben',
        'edit' => 'Bearbeiten',
        'cancel' => 'Absagen',
        'delete' => 'Löschen',
    ],
    'flash' => [
        'created' => 'Termin angelegt.',
        'updated' => 'Termin gespeichert.',
        'cancelled' => 'Termin abgesagt.',
        'deleted' => 'Termin gelöscht.',
        'shared' => 'Kalender für :name freigegeben.',
        'share_updated' => 'Freigabe für :name geändert.',
        'revoked' => 'Freigabe für :name entzogen.',
    ],
    'error' => [
        'owner' => 'In diesen Kalender dürfen Sie keine Termine eintragen.',
        'grantee' => 'Diese Person kann den Kalender nicht erhalten.',
        'room' => 'Diesen Raum gibt es nicht oder er ist nicht buchbar.',
        'room_private' => 'Ein privater Termin bucht keinen Raum: Die Raumbelegung zeigt private Termine nicht. Nehmen Sie „Privat“ heraus oder lassen Sie den Raum leer.',
        'room_series' => 'Einen Raum bucht nur ein einzelner Termin. Für eine Serie mit Raum legen Sie eine Veranstaltung an.',
    ],
    'field' => [
        'title' => 'Titel',
        'description' => 'Beschreibung',
        'period' => 'Zeitraum',
        'started_at' => 'Beginn',
        'ended_at' => 'Ende',
        'is_all_day' => 'Ganztägig',
        'is_all_day_hint' => 'Gilt für die ganzen Tage von Beginn bis Ende in der Zeitzone des Termins.',
        'is_private' => 'Privat',
        'is_private_hint' => 'Andere sehen nur „belegt“ — auch Admins und Personen mit Freigabe. Private Termine gehen an keinen verbundenen Kalender.',
        'timezone' => 'Zeitzone',
        'category_id' => 'Kategorie',
        'recurrence_rule' => 'Wiederholung (iCal RRULE)',
        'recurrence_rule_hint' => 'Optional, z. B. FREQ=WEEKLY;BYDAY=MO für jeden Montag.',
        'series_until' => 'Serie bis',
        'owner' => 'Kalender',
        'owner_self' => 'Mein Kalender',
        'room_id' => 'Raum',
        'room_id_hint' => 'Optional. Belegt den Raum für die Dauer des Termins; ist er schon belegt, wird nicht gespeichert.',
        'rooms_fixed' => 'Die Räume dieses Termins pflegt die Veranstaltung.',
        'cancel_reason' => 'Grund der Absage',
        'grantee' => 'Person',
        'level' => 'Freigabe',
    ],
    'dialog' => [
        'eyebrow' => 'Kalender',
        'title_create' => 'Neuer Termin',
        'title_edit' => 'Termin bearbeiten',
        'create' => 'Anlegen',
        'save' => 'Speichern',
        'group_appointment' => 'Termin',
        'group_series' => 'Serie',
        'occurrence_hint' => 'Dieser Termin gehört zu einer Serie. Änderungen gelten nur für diesen einen Termin.',
        'series_hint' => 'Dies ist der erste Termin einer Serie. Ändern Sie Zeit oder Regel, entstehen alle künftigen Termine neu; einzeln geänderte künftige Termine entfallen dabei.',
    ],
    'badge' => [
        'private' => 'Privat',
    ],
    'show' => [
        'status' => 'Status',
        'cancelled' => 'Abgesagt',
        'series' => 'Serie',
        'occurrence' => 'Termin einer Serie',
        'series_master' => 'Erster Termin der Serie',
        'owner' => 'Kalender von',
        'rooms' => 'Räume',
        'participants' => 'Teilnehmende',
    ],
    'confirm' => [
        'cancel' => 'Termin absagen?',
        'cancel_series' => 'Serie absagen? Alle künftigen Termine der Serie werden ebenfalls abgesagt.',
        'delete' => 'Termin löschen?',
        'delete_series' => 'Serie löschen? Alle künftigen Termine der Serie werden ebenfalls gelöscht, vergangene bleiben als Einzeltermine.',
    ],
    'shares' => [
        'title' => 'Kalenderfreigaben',
        'subtitle' => 'Wer Ihren Kalender sehen oder bearbeiten darf.',
        'back' => 'Zum Kalender',
        'hint' => 'Private Termine sieht niemand außer Ihnen und den Teilnehmenden — auch nicht mit Freigabe. Eine entzogene Freigabe wirkt sofort.',
        'direction' => [
            'granted' => 'Von mir freigegeben',
            'received' => 'Für mich freigegeben',
        ],
        'empty' => 'Keine Freigaben. Sie haben Ihren Kalender niemandem freigegeben, und niemand hat Ihnen einen Kalender freigegeben.',
        'column' => [
            'person' => 'Person',
            'direction' => 'Richtung',
            'level' => 'Freigabe',
            'actions' => 'Aktionen',
        ],
        'badge' => [
            'deactivated' => 'Deaktiviert',
            'until' => 'bis :date',
            'expired' => 'abgelaufen',
        ],
        'action' => [
            'add' => 'Freigeben',
            'edit' => 'Freigabe für :name ändern',
            'revoke' => 'Freigabe für :name entziehen',
            'revoke_short' => 'Entziehen',
            'open' => 'Kalender von :name öffnen',
        ],
        'confirm' => [
            'revoke' => 'Freigabe für :name entziehen? Ihre Termine verschwinden sofort aus der Kalenderansicht dieser Person.',
        ],
        'dialog' => [
            'title_add' => 'Kalender freigeben',
            'title_edit' => 'Freigabe ändern',
            'add' => 'Freigeben',
            'save' => 'Speichern',
            'no_candidates' => 'Es gibt keine weitere Person, für die Sie den Kalender freigeben können.',
        ],
    ],
];
