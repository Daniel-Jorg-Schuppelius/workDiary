<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_lifecycle.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'cause' => [
        'server_changed' => 'Serveur ou utilisateur modifié',
        'offboarding' => 'Départ d’un membre',
        'handover' => 'Transfert après un départ',
    ],
    'offboarding' => [
        'handover' => '{1} Une boîte partagée sans autre gestionnaire|[2,*] :count boîtes partagées sans autre gestionnaire',
    ],
    'diagnostics' => [
        'title' => 'Diagnostic',
        'title_account' => 'Diagnostic : :name',
        'overview_title' => 'Diagnostic des boîtes',
        'subtitle' => 'État de fonctionnement de toutes les boîtes, sans contenu de messages',
        'back' => 'Boîtes aux lettres',
        'empty' => 'Aucune boîte connectée pour l’instant',
        'no_content_note' => 'Le diagnostic n’affiche aucun contenu de message, aucune adresse et aucun identifiant.',
        'section' => [
            'sync' => 'Relève',
            'queue' => 'File d’attente',
            'cache' => 'Cache',
            'network' => 'Serveur et réseau',
            'errors' => 'Dernières erreurs',
            'journal' => 'Historique sur la période choisie',
        ],
        'field' => [
            'last_synced' => 'Dernière relève réussie',
            'next_run' => 'Prochaine relève',
            'interval' => 'Cadence',
            'last_error' => 'Dernière erreur',
            'paused_at' => 'En pause depuis',
            'disconnected_at' => 'Déconnectée depuis',
            'initial_sync' => 'Première relève',
            'sent_copy_pending' => 'Copie dans « Envoyés » en attente',
            'sent_copy_failed' => 'Copie dans « Envoyés » échouée',
            'folders' => 'Dossiers',
            'messages' => 'Messages',
            'removed' => 'Supprimés chez le fournisseur',
            'bodies' => 'Textes chargés',
            'attachments' => 'Listes de pièces jointes',
            'drafts' => 'Brouillons',
            'open_handlings' => 'Traitements ouverts',
            'oldest' => 'Message le plus ancien',
            'provider' => 'Fournisseur',
            'certificate' => 'Vérification du certificat',
            'private_network' => 'Réseau interne',
            'token_expires' => 'Connexion valable jusqu’au',
            'grant_holder' => 'Connecté par',
        ],
        'next_run_none' => 'Aucune relève dans cet état',
        'next_run_due' => 'À la prochaine cadence',
        'interval' => 'Toutes les :minutes minutes',
        'backoff' => '{1} Après un échec : dans :minutes minutes|[2,*] Après :count échecs consécutifs : dans :minutes minutes',
        'of_limit' => ':value sur :limit',
        'limits' => 'Limites : messages :message_days jours, textes chargés :body_days jours, messages supprimés chez le fournisseur :removed_days jours, boîtes déconnectées :disconnected_days jours ; pièces jointes jusqu’à :attachment par relève.',
        'server' => [
            'imap' => 'Réception (IMAP)',
            'smtp' => 'Envoi (SMTP)',
        ],
        'provider_managed' => 'Le fournisseur gère le serveur et la connexion',
        'certificate_always' => 'Toujours active',
        'private_network_on' => 'Autorisé pour cette boîte',
        'private_network_off' => 'Non autorisé',
        'private_network_operator_off' => 'bloqué par l’exploitant',
        'no_errors' => 'Aucune erreur enregistrée.',
        'column' => [
            'at' => 'Date et heure',
            'source' => 'Opération',
            'code' => 'Code',
            'text' => 'Signification',
            'failures' => 'Échecs',
            'queue' => 'En attente',
        ],
        'source' => [
            'sync' => 'Relève',
            'test' => 'Test de connexion',
            'send' => 'Envoi',
        ],
        'queue_summary' => ':dispatches envoi · :copies classement',
        'journal_empty' => 'Aucun événement sur la période choisie.',
        'cancelled_dispatches' => '{1} Un envoi en attente annulé|[2,*] :count envois en attente annulés',
    ],
];
