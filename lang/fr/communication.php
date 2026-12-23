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
        'index' => 'Communication',
        'followups' => 'Actions de suivi ouvertes',
        'notes' => 'Notes',
        'note' => 'Note',
    ],

    'field' => [

        'tags' => 'Mots-clés',
        'type' => 'Type',
        'direction' => 'Direction',
        'occurred_at' => 'Date et heure',
        'subject' => 'Objet',
        'body' => 'Contenu / déroulement',
        'result' => 'Résultat / accord',
        'next_action' => 'Action de suivi',
        'next_action_due_at' => 'Échéance',
        'next_action_user' => 'Responsable',
        'visibility' => 'Visibilité',
        'confidential' => 'Confidentiel',
        'customer_visible' => 'Visible pour le client',
        'participants' => 'Participants',
        'participant_name' => 'Nom',
        'participant_role' => 'Rôle',
        'participant_party' => 'Partie',
        'creator' => 'Saisi par',
        'storage' => 'Rattachement',
        'customer' => 'Client',
        'actions' => 'Actions',
        'direction_choose' => 'Veuillez choisir',
        'private' => 'Uniquement pour moi (privée)',
    ],

    'action' => [
        'create' => 'Saisir une note',
        'edit' => 'Modifier',
        'save' => 'Enregistrer',
        'delete' => 'Supprimer',
        'publish' => 'Publier pour le client',
        'mark_confidential' => 'Marquer confidentiel',
        'unmark_confidential' => 'Lever la confidentialité',
        'complete_followup' => 'Suivi terminé',
        'add_participant' => 'Ajouter un participant',
        'remove_participant' => 'Retirer le participant',
        'show' => 'Afficher',
    ],

    'flash' => [
        'created' => 'La note de communication a été enregistrée.',
        'updated' => 'La note de communication a été mise à jour.',
        'deleted' => 'La note de communication a été supprimée.',
        'published' => 'La note a été publiée pour le client.',
        'confidential_set' => 'La note a été marquée comme confidentielle.',
        'confidential_unset' => 'La confidentialité a été levée.',
        'followup_completed' => 'L\'action de suivi a été marquée comme terminée.',
    ],

    'error' => [
        'internal_type_requires_internal_direction' => 'Les concertations internes doivent utiliser la direction « Interne ».',
        'internal_direction_requires_internal_visibility' => 'La communication interne ne peut pas être visible pour les clients.',
        'confidential_requires_internal_visibility' => 'Les notes confidentielles doivent rester internes.',
        'private_not_publishable' => 'Les notes privées restent chez leur auteur et ne peuvent pas être publiées.',
        'occurred_at_in_future' => 'La date ne doit pas être dans le futur.',
        'due_before_occurrence' => 'L\'échéance du suivi doit être postérieure à la date de communication.',
        'unknown_type' => 'Type de communication inconnu.',
        'unknown_direction' => 'Direction inconnue.',
        'confidential_not_publishable' => 'Les notes confidentielles ne peuvent pas être publiées pour les clients.',
        'internal_not_publishable' => 'La communication interne ne peut pas être publiée pour les clients.',
        'no_followup' => 'Cette note n\'a pas d\'action de suivi.',
        'organization_note_not_publishable' => 'Les notes internes de l\'organisation ne peuvent pas être partagées avec les clients.',
        'call_requires_external_direction' => 'Pour un appel, veuillez indiquer s\'il était entrant ou sortant.',
        'direction_required' => 'Veuillez choisir une direction.',
        'private_locked' => 'Une note privée reste privée, et une note partagée ne peut pas devenir privée après coup.',
        'private_confidential' => 'Une note privée ne peut pas être marquée comme confidentielle ; elle n’est de toute façon visible que par vous.',
        'private_assignee' => 'Le suivi d’une note privée ne peut être attribué qu’à vous-même.',
    ],

    'badge' => [
        'confidential' => 'Confidentiel',
        'followup_done' => 'Terminé',
    ],

    'subtitle' => [
        'notes' => 'Saisir rapidement des notes et les retrouver – en interne ou pour un client.',
    ],

    'storage' => [
        'all' => 'Tous les rattachements',
        'internal' => 'Interne',
        'customer' => 'Client',
    ],

    'filter' => [

        'all_tags' => 'Tous les mots-clés',
        'search' => 'Recherche',
        'search_placeholder' => 'Objet ou contenu …',
        'all_customers' => 'Tous les clients',
        'all_types' => 'Tous les types',
        'open_followups' => 'Suivis ouverts',
    ],

    'hint' => [

        'tags' => 'Séparez-en plusieurs par des virgules, p. ex. maintenance, chauffage.',
        'customer_not_published' => 'La note apparaît dans la fiche client, mais pas dans le portail client.',
        'private' => 'Personne d’autre ne voit la note, pas même l’administration. Elle n’est jamais partagée.',
        'private_note' => 'Note privée : visible uniquement par vous. Elle reste privée.',
    ],

    'section' => [
        'more' => 'Plus de détails',
    ],

    'empty' => 'Aucune note de communication pour le moment.',
    'empty_filtered' => 'Aucune note trouvée.',
    'confirm_delete' => 'Supprimer vraiment cette note de communication ?',
    'confirm_publish' => 'Rendre vraiment cette note visible pour le client ?',
    'convert' => [
        'action' => 'Convertir en article de connaissances',
        'error' => [
            'confidential' => 'Les notes confidentielles ne peuvent pas être converties en article de connaissances.',
        ],
        'flash' => [
            'created' => 'Article de connaissances créé en brouillon ; il renvoie à la note.',
            'existing' => 'Cette note a déjà été convertie.',
        ],
    ],

    'mail' => [
        'section' => 'E-mail',
        'from' => 'Expéditeur',
        'to' => 'Destinataires',
        'cc' => 'CC',
        'received_at' => 'Reçu',
        'sent_at' => 'Envoyé',
        'mailbox' => 'Boîte aux lettres',
        'reply_to' => 'Adresse de réponse',
        'inquiry' => 'Demande sur facture',
        'inquiry_number' => 'Demande concernant la facture :number',
        'notification_title' => 'E-mail de :sender concernant :customer',
        'notification_message' => ':subject — demande concernant la facture :number',
    ],

    'reply' => [
        'title' => 'Répondre à l’e-mail',
        'action' => 'Répondre',
        'action_send' => 'Envoyer',
        'recipients_legend' => 'Destinataires',
        'recipients' => 'À',
        'recipients_hint' => 'Séparez plusieurs adresses par des virgules.',
        'cc' => 'CC',
        'body_legend' => 'Réponse',
        'body' => 'Texte',
        'subject_prefix' => 'RE : ',
        'quote_header' => 'Le :date, :sender a écrit :',
        'quote_hint' => 'Le message d’origine est cité sous votre réponse.',
        'reply_to_hint' => 'Les réponses vont à :address et réapparaissent dans la boîte de réception.',
        'signature_legend' => 'Signature et pied de page',
        'signature_hint' => 'Ajouté sous votre réponse. Vous gérez la signature dans votre profil, l’organisation gère le pied de page dans les paramètres.',
        'error' => [
            'recipients' => 'Veuillez indiquer au moins une adresse e-mail valide.',
            'invalid_address' => 'Adresse e-mail non valide : :address',
        ],
        'flash' => [
            'sent' => 'La réponse a été envoyée et classée comme note.',
            'failed' => 'La réponse n’a pas pu être envoyée. Les détails figurent dans le journal.',
        ],
    ],

    'work_queue' => [
        'source' => 'Rappels issus des notes',
        'private' => 'Note privée',
    ],

    'privacy' => [
        'authored' => 'Propres notes de communication (y compris privées)',
        'involved' => 'Notes d’autres personnes dont vous êtes responsable ou participant',
        'private_mentions' => 'Notes privées d’autres personnes vous citant comme participant',
    ],
];
