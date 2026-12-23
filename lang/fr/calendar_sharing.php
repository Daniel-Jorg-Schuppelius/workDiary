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
        'availability' => 'Disponibilité uniquement',
        'read' => 'Lire les détails',
        'edit' => 'Modifier',
    ],
    'level_hint' => [
        'availability' => 'Voit uniquement quand vous êtes occupé — sans titre, lieu ni participants.',
        'read' => 'Voit vos rendez-vous avec titre, lieu et participants. Les rendez-vous privés restent « occupé ».',
        'edit' => 'Peut en outre créer et modifier des rendez-vous dans votre calendrier. Les rendez-vous privés restent « occupé ».',
    ],
    'busy' => 'Occupé',
    'busy_of' => 'Occupé · :name',
    'conflict' => 'Entre-temps, quelqu’un d’autre a modifié ce rendez-vous. Fermez la boîte de dialogue et rouvrez le rendez-vous pour voir l’état actuel.',
    'page' => [
        'subtitle' => 'Vos rendez-vous, les calendriers partagés, les astreintes, le service d’urgence et les échéances en un coup d’œil.',
    ],
    'layer' => [
        'label' => 'Calendriers',
        'own' => 'Mes rendez-vous',
        'duty' => 'Services',
        'modules' => 'Échéances',
    ],
    'legend' => [
        'own' => 'Mes rendez-vous',
        'shared' => 'Calendriers partagés',
    ],
    'action' => [
        'new_appointment' => 'Rendez-vous',
        'shares' => 'Partager le calendrier',
        'edit' => 'Modifier',
        'cancel' => 'Annuler le rendez-vous',
        'delete' => 'Supprimer',
    ],
    'flash' => [
        'created' => 'Rendez-vous créé.',
        'updated' => 'Rendez-vous enregistré.',
        'cancelled' => 'Rendez-vous annulé.',
        'deleted' => 'Rendez-vous supprimé.',
        'shared' => 'Calendrier partagé avec :name.',
        'share_updated' => 'Partage pour :name modifié.',
        'revoked' => 'Partage pour :name retiré.',
    ],
    'error' => [
        'owner' => 'Vous ne pouvez pas ajouter de rendez-vous à ce calendrier.',
        'grantee' => 'Cette personne ne peut pas recevoir le calendrier.',
        'room' => 'Cette salle n’existe pas ou ne peut pas être réservée.',
        'room_private' => 'Un rendez-vous privé ne réserve pas de salle : l’occupation des salles n’affiche pas les rendez-vous privés. Décochez « Privé » ou laissez la salle vide.',
        'room_series' => 'Seul un rendez-vous unique peut réserver une salle. Pour une série avec salle, créez un événement.',
    ],
    'field' => [
        'title' => 'Titre',
        'description' => 'Description',
        'period' => 'Période',
        'started_at' => 'Début',
        'ended_at' => 'Fin',
        'is_all_day' => 'Toute la journée',
        'is_all_day_hint' => 'Couvre les journées entières du début à la fin dans le fuseau horaire du rendez-vous.',
        'is_private' => 'Privé',
        'is_private_hint' => 'Les autres ne voient que « occupé » — y compris les administrateurs et les personnes disposant d’un partage. Les rendez-vous privés ne sont envoyés à aucun calendrier connecté.',
        'timezone' => 'Fuseau horaire',
        'category_id' => 'Catégorie',
        'recurrence_rule' => 'Récurrence (iCal RRULE)',
        'recurrence_rule_hint' => 'Facultatif, p. ex. FREQ=WEEKLY;BYDAY=MO pour chaque lundi.',
        'series_until' => 'Série jusqu’au',
        'owner' => 'Calendrier',
        'owner_self' => 'Mon calendrier',
        'room_id' => 'Salle',
        'room_id_hint' => 'Facultatif. Réserve la salle pour la durée du rendez-vous ; si elle est déjà occupée, rien n’est enregistré.',
        'rooms_fixed' => 'Les salles de ce rendez-vous sont gérées dans l’événement.',
        'cancel_reason' => 'Motif de l’annulation',
        'grantee' => 'Personne',
        'level' => 'Partage',
    ],
    'dialog' => [
        'eyebrow' => 'Calendrier',
        'title_create' => 'Nouveau rendez-vous',
        'title_edit' => 'Modifier le rendez-vous',
        'create' => 'Créer',
        'save' => 'Enregistrer',
        'group_appointment' => 'Rendez-vous',
        'group_series' => 'Série',
        'occurrence_hint' => 'Ce rendez-vous fait partie d’une série. Les modifications ne s’appliquent qu’à ce seul rendez-vous.',
        'series_hint' => 'Il s’agit du premier rendez-vous d’une série. Si vous modifiez l’heure ou la règle, tous les rendez-vous futurs sont recréés ; les rendez-vous futurs modifiés individuellement sont abandonnés.',
    ],
    'badge' => [
        'private' => 'Privé',
    ],
    'show' => [
        'status' => 'Statut',
        'cancelled' => 'Annulé',
        'series' => 'Série',
        'occurrence' => 'Rendez-vous d’une série',
        'series_master' => 'Premier rendez-vous de la série',
        'owner' => 'Calendrier de',
        'rooms' => 'Salles',
        'participants' => 'Participants',
    ],
    'confirm' => [
        'cancel' => 'Annuler ce rendez-vous ?',
        'cancel_series' => 'Annuler la série ? Tous les rendez-vous futurs de la série seront également annulés.',
        'delete' => 'Supprimer ce rendez-vous ?',
        'delete_series' => 'Supprimer la série ? Tous les rendez-vous futurs de la série seront également supprimés ; les rendez-vous passés restent des rendez-vous isolés.',
    ],
    'shares' => [
        'title' => 'Partages de calendrier',
        'subtitle' => 'Qui peut voir ou modifier votre calendrier.',
        'back' => 'Retour au calendrier',
        'hint' => 'Personne d’autre que vous et les participants ne voit les rendez-vous privés — même avec un partage. Un partage retiré prend effet immédiatement.',
        'direction' => [
            'granted' => 'Partagé par moi',
            'received' => 'Partagé avec moi',
        ],
        'empty' => 'Aucun partage. Vous n’avez partagé votre calendrier avec personne, et personne ne vous a partagé de calendrier.',
        'column' => [
            'person' => 'Personne',
            'direction' => 'Sens',
            'level' => 'Partage',
            'actions' => 'Actions',
        ],
        'badge' => [
            'deactivated' => 'Désactivé',
            'until' => 'jusqu’au :date',
            'expired' => 'expirée',
        ],
        'action' => [
            'add' => 'Partager',
            'edit' => 'Modifier le partage pour :name',
            'revoke' => 'Retirer le partage pour :name',
            'revoke_short' => 'Retirer',
            'open' => 'Ouvrir le calendrier de :name',
        ],
        'confirm' => [
            'revoke' => 'Retirer le partage pour :name ? Vos rendez-vous disparaissent immédiatement de la vue calendrier de cette personne.',
        ],
        'dialog' => [
            'title_add' => 'Partager le calendrier',
            'title_edit' => 'Modifier le partage',
            'add' => 'Partager',
            'save' => 'Enregistrer',
            'no_candidates' => 'Il n’y a aucune autre personne avec qui vous pouvez partager votre calendrier.',
        ],
    ],
];
