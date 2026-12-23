<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : party_notice.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Hinweise an Kunde und Lieferant (Feature 213, MVP-2054).
return [
    'title' => 'Avis',
    'aria' => 'Avis concernant :party',
    'action' => [
        'create' => 'Ajouter un avis',
        'edit' => 'Modifier l\'avis',
        'delete' => 'Supprimer',
        'acknowledge' => 'Compris',
        'expired' => 'Expirés (:count)',
    ],
    'confirm' => [
        'delete' => 'Voulez-vous vraiment supprimer cet avis ? Ses confirmations seront également supprimées.',
    ],
    'field' => [
        'level' => 'Niveau',
        'level_hint' => '« Stop » demande à chaque personne de confirmer « Compris » une fois par jour ; rien n\'est bloqué.',
        'body' => 'Avis',
        'body_hint' => 'Court et factuel, par exemple « Uniquement par écrit ». Affiché sur le partenaire et ses dossiers, jamais dans le portail client.',
        'valid_until' => 'Valable jusqu\'au',
        'valid_until_hint' => 'Vide signifie sans échéance. À partir du lendemain, l\'avis n\'est plus affiché.',
    ],
    'valid_until' => 'valable jusqu\'au :date',
    'version' => 'Version :version',
    'acknowledged_by_you' => 'Confirmé par vous aujourd\'hui à :time',
    'needs_acknowledgement' => 'Veuillez confirmer cet avis avec « Compris ».',
    'acknowledgements' => [
        'title' => 'Confirmations',
        'empty' => 'Aucune confirmation pour l\'instant.',
        'row' => ':name · :at · version :version',
    ],
    'flash' => [
        'created' => 'Avis ajouté.',
        'updated' => 'Avis enregistré.',
        'deleted' => 'Avis supprimé.',
        'acknowledged' => 'Avis confirmé.',
    ],
    'briefing' => [
        'title' => 'À noter : :party',
        'eyebrow' => 'Avis et nouveautés',
        'notices' => 'Avis',
    ],
    'expired' => [
        'title' => 'Avis expirés',
        'hint' => 'Les avis expirés ne sont plus affichés nulle part. Prolongez l\'échéance ou supprimez l\'avis.',
        'empty' => 'Aucun avis expiré.',
    ],
    'demo' => [
        'stop' => 'Aucun travail avant le règlement de la facture en attente (démo).',
        'warning' => 'Contact uniquement par écrit, s\'il vous plaît (démo).',
    ],
    // Auskunft nach Art. 15 DSGVO (Phase 206).
    'privacy' => [
        'title' => 'Avis et visites',
        'family' => [
            'notices' => 'Avis',
            'acknowledgements' => 'Avis confirmés',
            'visits' => 'Clients, fournisseurs et commandes ouverts récemment',
        ],
        'column' => [
            'level' => 'Niveau',
            'body' => 'Avis',
            'valid_until' => 'Valable jusqu’au',
            'version' => 'Version',
            'created_at' => 'Créé le',
            'updated_at' => 'Modifié le',
            'acknowledged_at' => 'Confirmé le',
            'party' => 'Client ou fournisseur',
            'subject' => 'Enregistrement',
            'visited_at' => 'Dernière ouverture le',
            'previous_visited_at' => 'Ouverture précédente le',
        ],
    ],
];
