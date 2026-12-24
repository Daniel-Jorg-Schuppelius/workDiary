<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mail_filing.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Classement automatique des e-mails et « Répartir les pièces jointes » (Feature 215).
return [
    'title' => 'Classé automatiquement',
    'subtitle' => 'Niveau : :mode · seuil :threshold',
    'empty_title' => 'Aucun classement automatique',
    'empty_message' => 'La réception des e-mails n’a rien classé dans la période choisie.',
    'score' => 'Valeur :score',
    'trust_missing' => 'Sans verdict',
    'filter' => ['all' => 'Tous'],
    'column' => [
        'filed_at' => 'Heure',
        'subject' => 'Objet',
        'customer' => 'Client',
        'order' => 'Commande',
        'recipient' => 'À',
        'reason' => 'Motif',
        'checks' => 'Authenticité et tonalité',
        'status' => 'État',
        'actions' => 'Actions',
    ],
    'action' => [
        'acknowledge' => 'Vu',
        'undo' => 'Annuler',
        'list' => 'Classé automatiquement',
    ],
    'settings' => [
        'title' => 'Classement automatique',
        'organization' => 'Organisation',
        'description' => 'La réception des e-mails classe elle-même les correspondances sûres dans la commande. Observez d’abord en simulation.',
        'mode' => 'Niveau',
        'threshold' => 'Seuil',
        'threshold_hint' => 'Référence 100, expéditeur avec une commande ouverte 90, avec une commande en attente 85.',
        'mailboxes' => 'Boîtes',
        'mailboxes_hint' => 'Une boîte peut différer de l’organisation. « Désactivé » pour l’organisation s’applique à toutes.',
        'inherit' => 'Comme l’organisation',
    ],
    'undo' => [
        'title' => 'Annuler le classement',
        'intro' => 'L’e-mail est classé dans la commande « :order » (:customer) avec :documents document(s) et :positions position(s) reçue(s). Annuler supprime la note et les documents et rouvre les positions ainsi que le cas dans la réception.',
        'correction' => 'Bon client',
        'correction_hint' => 'Facultatif : enregistrer directement l’e-mail comme note chez le bon client.',
        'customer' => 'Client',
        'no_customer' => 'Seulement annuler',
        'candidate' => 'Proposition de la réception',
        'remember_sender' => 'Attribuer désormais l’expéditeur à ce client',
        'submit' => 'Annuler',
        'note_reason' => 'Classement automatique annulé',
        // Phase 209: verkürzte Wiedervorlage und seither Ergänztes (MVP-2107)
        'park_hint' => 'Si la réception a rendu un rappel échu, la date précédente s’applique de nouveau.',
        'kept_intro' => 'Complété depuis, donc conservé :',
        'kept_note' => 'la note « :subject » (pièces jointes ajoutées à la main ou modifiée ensuite)',
        'kept_document' => 'le document « :title » (nouvelle version)',
    ],
    'flash' => [
        'undone' => 'Le classement est annulé. Le cas est de nouveau dans la réception.',
        'undone_corrected' => 'Le classement est annulé et l’e-mail enregistré chez le bon client.',
        'acknowledged' => 'Marqué comme vu.',
        'settings_saved' => 'Les paramètres du classement automatique sont enregistrés.',
    ],
    'error' => [
        'not_undoable' => 'Ce classement ne peut plus être annulé.',
        'document_in_use' => 'Le document « :title » est désormais utilisé et ne peut pas être supprimé.',
        'case_not_reopenable' => 'Le cas de la réception ne peut pas être rouvert.',
        'not_acknowledgeable' => 'Ce classement a déjà été vu ou annulé.',
        'customer_unknown' => 'Ce client n’existe pas ou vous ne pouvez pas le voir.',
    ],
    'work_queue' => [
        'source' => 'E-mails classés automatiquement',
        'item' => 'E-mail classé : :subject (commande :order)',
    ],
    'distribute' => [
        'action' => 'Répartir les pièces jointes',
        'title' => 'Répartir les pièces jointes',
        'intro' => 'Choisissez pour chaque pièce jointe une cible et le type de document. Les pièces jointes sans cible restent de côté.',
        'submit' => 'Classer',
        'empty_title' => 'Aucune pièce jointe',
        'empty_message' => 'Cet e-mail n’a pas de pièces jointes enregistrées.',
        'no_targets' => 'Il n’y a aucune cible où vous pouvez classer.',
        'column' => ['file' => 'Fichier', 'target' => 'Cible', 'type' => 'Type de document'],
        'type_auto' => 'Détecter automatiquement',
        'in_archive' => 'de :archive',
        'blocked' => 'Bloqué jusqu’à la libération',
        'refusal' => [
            'nested_archive' => 'Archive dans une archive, non extraite',
            'dangerous' => 'Exécutable ou camouflé, bloqué',
            'mime' => 'Type de fichier non autorisé',
            'size' => 'Trop volumineux',
            'archive_limit' => 'Archive au-delà de la limite (100 fichiers, 50 Mo)',
            'archive_unsafe' => 'Chemin non sûr dans l’archive',
            'archive_unreadable' => 'Archive illisible',
            'missing' => 'Fichier manquant',
        ],
        'skip' => 'Ne pas classer',
        'not_distributable' => 'Ne peut pas être classé',
        'group' => ['customers' => 'Client', 'orders' => 'Commande', 'positions' => 'Position d’une demande'],
        'flash' => [
            'filed' => '{0} Rien n’a été classé.|{1} Une pièce jointe a été classée.|[2,*] :count pièces jointes ont été classées.',
            'existing' => 'Déjà classées : :names.',
            'denied' => 'Sans droit sur la cible : :names.',
            'refused' => 'Non classables : :names.',
        ],
        'origin' => 'Réparti depuis l’e-mail : :subject (Message-ID :message_id)',
        'origin_archive' => 'Réparti depuis l’e-mail : :subject (Message-ID :message_id), archive :archive, chemin :path',
    ],
    'privacy' => [
        'title' => 'Classement automatique des e-mails',
        'family' => [
            'filings' => 'E-mails classés automatiquement',
            'steps' => 'Étapes du journal de classement',
            'rules' => 'Règles d’expéditeur',
        ],
        'column' => [
            'filed_at' => 'Heure',
            'subject' => 'Objet',
            'status' => 'État',
            'reason' => 'Motif',
            'trust' => 'Authenticité',
            'tone' => 'Tonalité',
            'occurred_at' => 'Heure',
            'event' => 'Étape',
            'sender' => 'Expéditeur',
            'created_at' => 'Créé',
        ],
    ],
];
