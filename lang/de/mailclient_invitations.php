<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_invitations.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'untitled' => 'Besprechung',

    'response' => [
        'accepted' => 'Zugesagt',
        'tentative' => 'Vorläufig zugesagt',
        'declined' => 'Abgesagt',
    ],

    'state' => [
        'new' => 'Sie haben diese Einladung noch nicht beantwortet.',
        'current' => 'Sie haben diese Einladung beantwortet. Sie können Ihre Antwort ändern.',
        'update' => 'Der Organisator hat die Besprechung geändert. Mit Ihrer Antwort übernehmen Sie den neuen Stand in Ihren Kalender.',
        'stale' => 'Diese Einladung ist veraltet: Ihr Kalender kennt schon einen neueren Stand. Sie ändert nichts.',
        'cancel' => 'Der Organisator hat die Besprechung abgesagt.',
        'cancelled' => 'Die Absage ist übernommen, oder die Besprechung steht nicht in Ihrem Kalender.',
        'cancel_unknown' => 'Absage einer Besprechung, die Sie hier nicht beantwortet haben. In Ihrem Kalender ändert sich nichts.',
        'cancel_stale' => 'Diese Absage ist älter als der Stand in Ihrem Kalender. Sie ändert nichts.',
        'unverified' => 'Der Absender ist nicht der Organisator, dessen Einladung Sie beantwortet haben. Diese Mail ändert Ihren Termin nicht.',
        'reply' => 'Antwort auf eine Einladung.',
        'unsupported' => 'Die Mail enthält Kalenderdaten, die hier nicht beantwortet werden können.',
    ],

    'partstat' => [
        'needs_action' => 'offen',
        'accepted' => 'zugesagt',
        'tentative' => 'vorläufig',
        'declined' => 'abgesagt',
        'delegated' => 'delegiert',
    ],

    'panel' => [
        'title' => 'Einladung',
        'method' => [
            'request' => 'Einladung',
            'cancel' => 'Absage',
            'reply' => 'Antwort',
            'other' => 'Kalenderdaten',
        ],
        'when' => 'Zeit',
        'all_day' => 'ganztägig',
        'series' => 'Serie',
        'instance' => 'Einzelner Termin der Serie vom :date',
        'unreadable_rule' => 'Der Kalender kann die Wiederholung dieser Einladung nicht abbilden und übernimmt nur den ersten Termin.',
        'additional_dates' => 'Diese Termine nennt die Einladung zusätzlich. Der Kalender übernimmt sie nicht, bitte tragen Sie sie selbst ein:',
        'organizer' => 'Organisator',
        'sender_mismatch' => 'Absender :sender ist nicht der angegebene Organisator. Die Angabe ist ungeprüft.',
        'location' => 'Ort',
        'online' => 'Online-Besprechung',
        'join' => 'Beitreten',
        'provider' => [
            'teams' => 'Microsoft Teams',
            'zoom' => 'Zoom',
            'google_meet' => 'Google Meet',
            'webex' => 'Webex',
            'jitsi' => 'Jitsi',
            'goto' => 'GoTo Meeting',
        ],
        'required' => 'Teilnehmende',
        'optional' => 'Optional',
        'more' => 'und :count weitere',
        'rooms' => 'Räume',
        'room_busy' => '{1} belegt durch einen anderen Termin|[2,*] belegt durch :count andere Termine',
        'room_free' => 'frei',
        'room_external' => 'nicht in workDiary verwaltet',
        'own_conflicts' => 'Überschneidet sich mit Ihren Terminen',
        'answered' => 'Ihre Antwort: :response',
        'open_event' => 'Im Kalender öffnen',
        'availability' => 'Frei/Gebucht der Eingeladenen aus Ihrer Organisation',
        'reply_from' => 'Antwort von :name',
        'block' => [
            'led_elsewhere' => 'Ihr Kalender wird in einem anderen System geführt. Die Antwort geht hinaus, den Termin trägt das führende System ein.',
            'no_permission' => 'Sie dürfen keine eigenen Termine anlegen. Die Antwort geht hinaus, Ihr Kalender bleibt unverändert.',
        ],
    ],

    'action' => [
        'accepted' => 'Zusagen',
        'tentative' => 'Vorläufig',
        'declined' => 'Absagen',
        'cancel' => 'Absage übernehmen',
    ],

    'confirm' => [
        'cancel' => 'Den Termin in Ihrem Kalender als abgesagt kennzeichnen?',
    ],

    'dialog' => [
        'title' => [
            'accepted' => 'Einladung annehmen',
            'tentative' => 'Vorläufig zusagen',
            'declined' => 'Einladung ablehnen',
        ],
        'submit' => [
            'accepted' => 'Zusagen',
            'tentative' => 'Vorläufig zusagen',
            'declined' => 'Absagen',
        ],
        'effect' => [
            'create' => 'Der Termin wird als privater Termin in Ihren Kalender eingetragen.',
            'update' => 'Ihr Termin wird auf den neuen Stand des Organisators gebracht.',
            'answer' => 'Ihr Termin bleibt, nur Ihre Antwort ändert sich.',
            'remove' => 'Der Termin wird aus Ihrem Kalender entfernt.',
            'none' => 'In Ihrem Kalender ändert sich nichts.',
            'instance' => 'Es betrifft nur diesen einen Termin der Serie.',
        ],
        'reply' => 'Antwort an den Organisator',
        'reply_hint' => 'Die Antwort geht an :address und trägt Ihre Zusage oder Absage als Kalenderantwort.',
        'no_accounts' => 'Sie dürfen aus keinem Postfach senden. Es geht keine Antwort hinaus.',
        'own_conflicts' => 'Zur selben Zeit stehen schon Termine in Ihrem Kalender.',
    ],

    'field' => [
        'send_reply' => 'Antwort senden',
        'reply_account' => 'Senden aus',
    ],

    'hint' => [
        'reply_account' => 'Nur Postfächer, aus denen Sie senden und Entwürfe anlegen dürfen.',
        'send_reply' => 'Ohne Antwort erfährt der Organisator nichts von Ihrer Entscheidung.',
    ],

    'error' => [
        'reply_account' => 'Aus diesem Postfach dürfen Sie nicht antworten.',
    ],

    'flash' => [
        'accepted' => 'Die Einladung ist angenommen.',
        'tentative' => 'Die Einladung ist vorläufig angenommen.',
        'declined' => 'Die Einladung ist abgelehnt.',
        'cancelled' => 'Die Absage ist in Ihren Kalender übernommen.',
        'not_applicable' => 'Nicht übernommen: :reason',
    ],

    'notice' => [
        'series_head' => 'Der erste Termin einer Serie trägt die ganze Serie. Er bleibt unverändert; bitte prüfen Sie ihn im Kalender.',
    ],

    'reply' => [
        'subject' => [
            'accepted' => 'Zugesagt: :title',
            'tentative' => 'Vorläufig zugesagt: :title',
            'declined' => 'Abgesagt: :title',
        ],
        'body' => [
            'accepted' => ':name hat die Einladung „:title“ angenommen.',
            'tentative' => ':name hat die Einladung „:title“ vorläufig angenommen.',
            'declined' => ':name hat die Einladung „:title“ abgelehnt.',
        ],
        'sent' => 'Die Antwort an den Organisator ist gesendet.',
        'queued' => 'Die Antwort an den Organisator wird gesendet; den Stand zeigt der Postausgang.',
        'failed' => 'Die Antwort an den Organisator ging nicht hinaus: :reason Der Entwurf liegt unter Entwürfe.',
    ],
];
