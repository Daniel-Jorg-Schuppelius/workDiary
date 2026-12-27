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
    'untitled' => 'Réunion',

    'response' => [
        'accepted' => 'Acceptée',
        'tentative' => 'Acceptée provisoirement',
        'declined' => 'Refusée',
    ],

    'state' => [
        'new' => 'Vous n\'avez pas encore répondu à cette invitation.',
        'current' => 'Vous avez répondu à cette invitation. Vous pouvez modifier votre réponse.',
        'update' => 'L\'organisateur a modifié la réunion. Votre réponse reporte la nouvelle version dans votre agenda.',
        'stale' => 'Cette invitation est obsolète : votre agenda contient déjà une version plus récente. Elle ne modifie rien.',
        'cancel' => 'L\'organisateur a annulé la réunion.',
        'cancelled' => 'L\'annulation a été appliquée, ou la réunion ne figure pas dans votre agenda.',
        'cancel_unknown' => 'Annulation d\'une réunion à laquelle vous n\'avez pas répondu ici. Rien ne change dans votre agenda.',
        'cancel_stale' => 'Cette annulation est antérieure à la version de votre agenda. Elle ne modifie rien.',
        'unverified' => 'L\'expéditeur n\'est pas l\'organisateur dont vous avez accepté l\'invitation. Ce courriel ne modifie pas votre rendez-vous.',
        'reply' => 'Réponse à une invitation.',
        'unsupported' => 'Le courriel contient des données d\'agenda auxquelles il n\'est pas possible de répondre ici.',
    ],

    'partstat' => [
        'needs_action' => 'en attente',
        'accepted' => 'acceptée',
        'tentative' => 'provisoire',
        'declined' => 'refusée',
        'delegated' => 'déléguée',
    ],

    'panel' => [
        'title' => 'Invitation',
        'method' => [
            'request' => 'Invitation',
            'cancel' => 'Annulation',
            'reply' => 'Réponse',
            'other' => 'Données d\'agenda',
        ],
        'when' => 'Horaire',
        'all_day' => 'toute la journée',
        'series' => 'Série',
        'instance' => 'Occurrence unique de la série du :date',
        'unreadable_rule' => 'Le calendrier ne peut pas représenter la récurrence de cette invitation et ne reprend que le premier rendez-vous.',
        'additional_dates' => 'L’invitation mentionne aussi ces dates. Le calendrier ne les reprend pas, veuillez les saisir manuellement :',
        'organizer' => 'Organisateur',
        'sender_mismatch' => 'L\'expéditeur :sender n\'est pas l\'organisateur indiqué. Cette information n\'est pas vérifiée.',
        'location' => 'Lieu',
        'online' => 'Réunion en ligne',
        'join' => 'Rejoindre',
        'provider' => [
            'teams' => 'Microsoft Teams',
            'zoom' => 'Zoom',
            'google_meet' => 'Google Meet',
            'webex' => 'Webex',
            'jitsi' => 'Jitsi',
            'goto' => 'GoTo Meeting',
        ],
        'required' => 'Participants',
        'optional' => 'Facultatif',
        'more' => 'et :count autres',
        'rooms' => 'Salles',
        'room_busy' => '{1} occupée par un autre rendez-vous|[2,*] occupée par :count autres rendez-vous',
        'room_free' => 'libre',
        'room_external' => 'non gérée dans workDiary',
        'own_conflicts' => 'Chevauche vos rendez-vous',
        'answered' => 'Votre réponse : :response',
        'open_event' => 'Ouvrir dans l\'agenda',
        'availability' => 'Disponibilités des invités de votre organisation',
        'reply_from' => 'Réponse de :name',
        'block' => [
            'led_elsewhere' => 'Votre agenda est géré dans un autre système. La réponse est envoyée ; le système de référence enregistre le rendez-vous.',
            'no_permission' => 'Vous n\'êtes pas autorisé à créer vos propres rendez-vous. La réponse est envoyée ; votre agenda reste inchangé.',
        ],
    ],

    'action' => [
        'accepted' => 'Accepter',
        'tentative' => 'Provisoire',
        'declined' => 'Refuser',
        'cancel' => 'Appliquer l\'annulation',
    ],

    'confirm' => [
        'cancel' => 'Marquer le rendez-vous de votre agenda comme annulé ?',
    ],

    'dialog' => [
        'title' => [
            'accepted' => 'Accepter l\'invitation',
            'tentative' => 'Accepter provisoirement',
            'declined' => 'Refuser l\'invitation',
        ],
        'submit' => [
            'accepted' => 'Accepter',
            'tentative' => 'Accepter provisoirement',
            'declined' => 'Refuser',
        ],
        'effect' => [
            'create' => 'La réunion est ajoutée à votre agenda en tant que rendez-vous privé.',
            'update' => 'Votre rendez-vous est mis à jour selon la nouvelle version de l\'organisateur.',
            'answer' => 'Votre rendez-vous reste inchangé ; seule votre réponse change.',
            'remove' => 'Le rendez-vous est retiré de votre agenda.',
            'none' => 'Rien ne change dans votre agenda.',
            'instance' => 'Cela ne concerne que cette occurrence de la série.',
        ],
        'reply' => 'Réponse à l\'organisateur',
        'reply_hint' => 'La réponse est envoyée à :address et transmet votre acceptation ou votre refus sous forme de réponse d\'agenda.',
        'no_accounts' => 'Vous n\'êtes autorisé à envoyer depuis aucune boîte aux lettres. Aucune réponse n\'est envoyée.',
        'own_conflicts' => 'Votre agenda contient déjà des rendez-vous à la même heure.',
    ],

    'field' => [
        'send_reply' => 'Envoyer la réponse',
        'reply_account' => 'Envoyer depuis',
    ],

    'hint' => [
        'reply_account' => 'Uniquement les boîtes aux lettres depuis lesquelles vous pouvez envoyer et créer des brouillons.',
        'send_reply' => 'Sans réponse, l\'organisateur ne connaîtra pas votre décision.',
    ],

    'error' => [
        'reply_account' => 'Vous ne pouvez pas répondre depuis cette boîte aux lettres.',
    ],

    'flash' => [
        'accepted' => 'L\'invitation a été acceptée.',
        'tentative' => 'L\'invitation a été acceptée provisoirement.',
        'declined' => 'L\'invitation a été refusée.',
        'cancelled' => 'L\'annulation a été reportée dans votre agenda.',
        'not_applicable' => 'Non appliqué : :reason',
    ],

    'notice' => [
        'series_head' => 'Le premier rendez-vous d\'une série porte toute la série. Il reste inchangé ; veuillez le vérifier dans l\'agenda.',
    ],

    'reply' => [
        'subject' => [
            'accepted' => 'Acceptée : :title',
            'tentative' => 'Acceptée provisoirement : :title',
            'declined' => 'Refusée : :title',
        ],
        'body' => [
            'accepted' => ':name a accepté l\'invitation « :title ».',
            'tentative' => ':name a accepté provisoirement l\'invitation « :title ».',
            'declined' => ':name a refusé l\'invitation « :title ».',
        ],
        'sent' => 'La réponse à l\'organisateur a été envoyée.',
        'queued' => 'La réponse à l\'organisateur est en cours d\'envoi ; la boîte d\'envoi en indique l\'état.',
        'failed' => 'La réponse à l\'organisateur n\'a pas été envoyée : :reason Le brouillon se trouve dans Brouillons.',
    ],
];
