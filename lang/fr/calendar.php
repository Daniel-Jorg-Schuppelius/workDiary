<?php
/*
 * Created on   : Sun Dec 13 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : calendar.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'view' => [
        'day' => 'Jour',
    ],
    'empty' => 'Aucun rendez-vous sur cette période.',
    'tabs_truncated' => 'La période compte :total sections. :shown sont affichées autour de celle choisie ; pour les autres, réduisez la période dans l’en-tête.',
    'privacy' => [
        'title' => 'Calendrier',
        'family' => [
            'events' => 'Rendez-vous propres (vous en êtes responsable)',
            'participations' => 'Participations à des rendez-vous',
            'invitations' => 'Réponses aux invitations par e-mail',
            'shares_granted' => 'Partages de calendrier accordés par vous',
            'shares_received' => 'Partages de calendrier qui vous sont accordés',
            // Phase 208
            'availability' => 'Vos disponibilités',
            'reminders' => 'Vos rappels de rendez-vous',
            'appointments_assigned' => 'Demandes de rendez-vous qui vous sont attribuées',
            'appointment_requests' => 'Vos demandes de rendez-vous',
        ],
        'column' => [
            'started_at' => 'Début',
            'ended_at' => 'Fin',
            'title' => 'Titre',
            'type' => 'Type',
            'visibility' => 'Visibilité',
            'status' => 'Statut',
            'cancelled_at' => 'Annulé le',
            'role' => 'Rôle',
            'responded_at' => 'Répondu le',
            'attended_at' => 'Présent le',
            'note' => 'Note',
            'organizer' => 'Invitation de',
            'response' => 'Réponse',
            'event' => 'Rendez-vous',
            'location' => 'Lieu',
            'mailbox' => 'Boîte aux lettres',
            'person' => 'Personne',
            'level' => 'Niveau',
            'valid_until' => 'Limité jusqu’au',
            'created_at' => 'Créé',
            // Phase 208
            'description' => 'Description',
            'topic' => 'Sujet',
            'external_contact_note' => 'Contact externe',
            'cancel_reason' => 'Motif de l’annulation',
            'weekday' => 'Jour de la semaine',
            'date' => 'Date',
            'start_time' => 'De',
            'end_time' => 'À',
            'priority' => 'Priorité',
            'valid_from' => 'Valable à partir du',
            'remind_at' => 'Rappel le',
            'channel' => 'Canal',
            'sent_at' => 'Envoyé le',
            'service' => 'Prestation',
            'invitee' => 'Demandé par',
            'email' => 'Adresse e-mail',
            'requested_at' => 'Demandé le',
            'answers' => 'Vos indications',
            'tracking' => 'Origine de la réservation',
            'proposed_start_at' => 'Début proposé',
            'proposal_note' => 'Remarque sur la proposition',
            'decided_at' => 'Décidé le',
            'decline_reason' => 'Motif du refus',
        ],
    ],
];
