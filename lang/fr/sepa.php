<?php
/*
 * Created on   : Thu Aug 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : sepa.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

return [
    'title' => 'Ordres de paiement',
    'subtitle' => 'Virements et prélèvements groupés au format SEPA',
    'empty' => 'Aucun ordre de paiement créé pour l’instant.',
    'no_items' => 'Aucune position dans cet ordre.',
    'run_created' => 'Ordre de paiement créé.',
    'direct_debit_created' => 'Prélèvement créé.',
    'direct_debit_title' => 'Prélèvement',
    'direct_debit_hint' => 'Prélèvement sur un mandat actif ; la date la plus proche découle du délai de préavis.',
    'direct_debit_mandate' => 'Mandat',
    'direct_debit_amount' => 'Montant',
    'direct_debit_reference' => 'Motif du paiement',
    'direct_debit_submit' => 'Créer le prélèvement',
    'direct_debit_invoice' => 'Facture',
    'direct_debit_invoice_none' => '— sans référence de facture —',
    'direct_debit_from_invoice' => 'Encaisser par prélèvement',
    'run_released' => 'Ordre de paiement validé.',
    'run_cancelled' => 'Ordre de paiement annulé.',
    'item_removed' => 'Position retirée.',
    'item_adjusted' => 'Montant du paiement ajusté.',
    'confirm_release' => 'Valider l’ordre de paiement avec :count position ?|Valider l’ordre de paiement avec :count positions ?',
    'confirm_cancel' => 'Annuler l’ordre de paiement ? Les factures redeviennent payables.',
    'released_by' => 'Validé par',
    'file_hash' => 'Empreinte du fichier (SHA-256)',
    'execution_hint' => 'Date proposée ; la banque exécute au plus tôt ce jour-là.',
    'discount_used' => 'Escompte :percent %',
    'adjust_hint' => 'Montant facturé : :gross. Un paiement inférieur exige un motif.',
    'reference' => 'Facture :number',
    'reference_unknown' => 'Facture sans numéro',
    'document_description' => 'Fichier SEPA de l’ordre de paiement :id',

    'proposal' => [
        'title' => 'Proposition de paiement',
        'subtitle' => 'Factures fournisseurs validées avec la date d’exécution la plus avantageuse',
        'empty' => 'Aucune facture ouverte validée pour paiement.',
    ],

    'action' => [
        'confirm_iban' => 'Confirmer l’IBAN',
        'proposal' => 'Proposition de paiement',
        'create_run' => 'Créer l’ordre de paiement',
        'show' => 'Afficher',
        'release' => 'Valider',
        'export' => 'Fichier SEPA',
        'cancel' => 'Annuler',
        'adjust' => 'Ajuster le montant',
        'remove_item' => 'Retirer la position',
    ],

    'column' => [
        'label' => 'Libellé',
        'kind' => 'Type',
        'account' => 'Compte bancaire',
        'execution_date' => 'Exécution',
        'positions' => 'Positions',
        'total' => 'Total',
        'status' => 'Statut',
        'creditor' => 'Bénéficiaire',
        'invoice_number' => 'Facture',
        'due_date' => 'Échéance',
        'execute_on' => 'Payer le',
        'gross' => 'Montant facturé',
        'amount' => 'Montant payé',
        'note' => 'Remarque',
        'reference' => 'Motif du virement',
        'deduction' => 'Retenue',
    ],

    'status' => [
        'draft' => 'Brouillon',
        'released' => 'validé',
        'exported' => 'exporté',
        'cancelled' => 'annulé',
    ],

    'iban_confirmed' => 'L’IBAN divergent a été confirmé — la position est désormais payable.',

    'blocked' => [
        'missing_iban' => 'IBAN manquant',
        'invalid_iban' => 'IBAN non valide',
        'missing_name' => 'Nom du bénéficiaire manquant',
        'zero_amount' => 'Montant nul',
        'iban_differs' => 'IBAN différent des données de base ou des indications antérieures de l’expéditeur',
        'girocode_differs' => 'IBAN du GiroCode non vérifié — confirmation requise',
        'bundle_unresolved' => 'PDF groupé pas encore scindé',
        'disputed' => 'Poste ouvert litigieux',
        'already_paid' => 'Déjà payée',
        'foreign_currency' => 'Devise — virement à effectuer à la main',
        // Phase 206: Echtheitsprüfung (Feature 214, MVP-2096)
        'mail_trust_red' => 'Authenticité de l’e-mail d’origine rouge — libération sur la pièce requise',
        'iban_changed' => 'IBAN modifié depuis la constitution de l’ordre — reprendre la position',
        'amount_changed' => 'Montant restant dû en baisse depuis la constitution de l’ordre — reprendre la position',
    ],

    'error' => [
        'no_iban_deviation' => 'L’IBAN de la facture ne diffère pas (ou plus) des données de base du fournisseur.',
        'no_positions' => 'L’ordre de paiement ne contient aucune position.',
        'not_draft' => 'L’ordre de paiement n’est plus un brouillon.',
        'not_released' => 'L’ordre de paiement n’est pas validé.',
        'four_eyes' => 'Principe des quatre yeux : la personne qui a préparé l’ordre de paiement ne peut pas le valider elle-même.',
        'girocode_unconfirmed' => 'La facture :number porte un GiroCode avec un IBAN différent. Confirmez l’écart sur la position de l’ordre ou retirez la position.',
        'position_held' => 'La facture :number est bloquée pour le paiement (:reason). Confirmez un IBAN différent sur la position de l’ordre ; clarifiez les autres motifs sur la pièce ou retirez la position.',
        'position_held_released' => 'La facture :number est bloquée pour le paiement (:reason). Clarifiez le motif sur la pièce ; un ordre libéré peut aussi être annulé puis constitué à nouveau.',
        'confirmation_stale' => 'La situation a changé depuis le chargement de la page — veuillez vérifier et confirmer à nouveau.',
        'exported_final' => 'Un ordre de paiement exporté ne s’annule plus.',
        'invalid_amount' => 'Le montant payé doit être supérieur à 0 et ne pas dépasser le montant facturé.',
        'reason_required' => 'Un montant réduit exige un motif.',
        'zero_amount' => 'Le montant doit être supérieur à 0.',
        'account_without_iban' => 'Aucun IBAN n’est enregistré pour le compte bancaire choisi.',
        'missing_creditor_id' => 'Aucun identifiant créancier n’est enregistré (paramètre finance.sepa_creditor_id).',
        'mandate_unusable' => 'Le mandat est révoqué ou inutilisé depuis plus de 36 mois.',
        'item_without_mandate' => 'Une position de prélèvement sans mandat ne peut pas être exportée.',
        'unavailable' => 'L’export SEPA n’est pas activé dans cette installation. Activation via :contact.',
        'invoice_not_collectable' => 'La facture n’appartient pas au client du mandat ou n’est plus ouverte.',
        'file_rejected' => 'La banque rejetterait ce fichier : :reason',
        'invalid_creditor_id' => 'L’identifiant créancier SEPA n’est pas valide – la structure ou la clé de contrôle ne correspond pas.',
        'purpose_too_long' => 'Dans le jeu de caractères SEPA, le motif du paiement compte :length caractères (« ä » devient « ae ») ; 140 sont autorisés.',
    ],

    'mandate' => [
        'title' => 'Mandats SEPA',
        'subtitle' => 'Mandats de prélèvement des clients',
        'empty' => 'Aucun mandat enregistré pour l’instant.',
        'created' => 'Mandat créé.',
        'revoked' => 'Mandat révoqué.',
        'confirm_revoke' => 'Révoquer le mandat ? Aucun prélèvement ne sera plus autorisé.',
        'not_usable' => 'non prélevable',
        'reference_hint' => 'Unique par créancier ; figure sur le relevé du client.',

        'action' => [
            'create' => 'Enregistrer un mandat',
            'revoke' => 'Révoquer',
        ],

        'column' => [
            'reference' => 'Référence du mandat',
            'customer' => 'Client',
            'kind' => 'Type',
            'signed_on' => 'Signé le',
            'last_collected_on' => 'Dernier prélèvement',
            'status' => 'Statut',
            'iban' => 'IBAN',
            'bic' => 'BIC',
            'account_holder' => 'Titulaire du compte',
            'note' => 'Note',
        ],
    ],
    // Einbehalte an Eingangsrechnungen (MVP-953).
    'retention' => [
        'title' => 'Retenues',
        'empty' => 'Aucune retenue',
        'hint' => 'Une retenue réduit le paiement jusqu’à sa libération.',
        'add' => 'Ajouter une retenue',
        'release' => 'Libérer',
        'confirm_release' => 'Libérer la retenue ? Elle sera ensuite proposée au paiement.',
        'confirm_remove' => 'Supprimer la retenue ?',
        'due' => 'échue',
        'in_run' => 'dans un lot de paiement',
        'select' => 'Payer la retenue',
        'retained' => 'Retenue :amount €',
        'payable_title' => 'Retenues libérées',
        'deduction' => 'Retenue',
        'reference' => 'Retenue facture :number',
        'field' => [
            'kind' => 'Type',
            'percent' => 'Pourcentage',
            'amount' => 'Montant',
            'due_on' => 'Libération le',
            'released_on' => 'Libérée le',
            'note' => 'Note',
        ],
        'percent_hint' => 'Du montant brut :amount.',
        'amount_hint' => 'Montant fixe au lieu d’un pourcentage.',
        'error' => [
            'in_run' => 'La facture est déjà dans un lot de paiement.',
            'outgoing' => 'Les documents sortants de la boîte des factures n’ont pas de retenue.',
            'rejected' => 'Les documents rejetés n’ont pas de retenue.', // Sicherheitsaudit 2026-11-02, sec-07
            'amount' => 'Veuillez indiquer un pourcentage ou un montant supérieur à 0.',
            'exceeds' => 'Les retenues dépassent le montant de la facture.',
            'not_open' => 'Seules les retenues ouvertes peuvent être libérées.',
            'locked' => 'La retenue ne peut plus être supprimée.',
        ],
        'flash' => [
            'saved' => 'Retenue ajoutée.',
            'released' => 'Retenue libérée.',
            'removed' => 'Retenue supprimée.',
        ],
        'notification' => [
            'title' => 'Retenue :supplier (:number)',
            'due' => 'Libération de la retenue le :date.',
            'overdue' => 'La libération de la retenue était due le :date.',
        ],
    ],
    'partial_payment' => [
        'deduction' => 'Paiement partiel',
        'paid' => ':amount € payés',
    ],
];
