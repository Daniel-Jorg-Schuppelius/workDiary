<?php
/*
 * Created on   : Sun May 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : expenses.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'error' => [
        'self_approval' => 'Vous ne pouvez pas approuver votre propre note de frais.',
        'receipt_required' => 'La catégorie « :category » exige un justificatif. La note de frais est enregistrée mais pas soumise — téléversez le justificatif, puis soumettez-la.',
        'receipt_required_change' => 'La catégorie « :category » exige un justificatif. La modification n’est pas enregistrée — téléversez d’abord le justificatif, puis changez la catégorie.',
        'receipt_required_approve' => 'La catégorie « :category » exige un justificatif, mais la note de frais n’en a pas. Faites ajouter le justificatif ou refusez la note de frais.',
        'not_submittable' => 'Seuls les brouillons et les frais refusés peuvent être soumis. Cette note de frais a le statut « :status ».',
        'invalid_transition' => 'L’action :action n’est pas possible dans l’état :status.',
    ],
    'receipt' => [
        'no_vendor' => 'Sans fournisseur',
        'link_title' => 'Pièce comptable',
        'link' => 'Associer',
        'unlink' => 'Dissocier',
        'unlink_confirm' => 'Dissocier la pièce comptable ? La note de frais comptera de nouveau comme charge propre.',
        'suggestions_hint' => 'Pièces du même montant dans la fenêtre de temps. L\'association confirme qu\'il s\'agit de la même opération — la note de frais ne compte alors plus deux fois.',
        'no_suggestions' => 'Aucune pièce correspondante',
        'no_suggestions_hint' => 'Sans association, la note de frais est présentée séparément comme charge interne.',
        'no_provider' => 'Aucune comptabilité connectée',
        'no_provider_hint' => 'Sans système comptable connecté, il n’y a ni suggestions de pièces ni transfert — la note de frais est présentée séparément comme charge interne.',
        'linked' => 'Pièce :number associée.',
        'unlinked' => 'Association supprimée.',
        'voucher_unknown' => 'La pièce choisie est inconnue ou n’est pas une pièce d’achat de cette organisation.',
        'voucher_taken' => 'La pièce :number est déjà associée à une autre dépense.',
        'push_unsupported' => ':program n’accepte pas les dépenses comme pièces — associez plutôt une pièce existante.',
        'title' => 'Justificatif',
        'hint' => 'Joignez le justificatif à la note de frais — sans lui, elle n\'est ni vérifiable ni transmissible à la comptabilité.',
        'required_hint' => 'Cette catégorie exige un justificatif. Vous pouvez enregistrer à tout moment ; la note de frais ne peut être soumise qu\'avec un justificatif joint (action « Justificatif » dans la liste).',
        'replace_hint' => 'Pour remplacer le justificatif, téléversez d’abord le nouveau, puis supprimez l’ancien. Après l’approbation, aucun justificatif ne peut être supprimé.',
        'required_present' => 'Cette catégorie exige un justificatif — il est joint.',
    ],
    'title' => [
        'index' => 'Frais',
        'create' => 'Enregistrer un frais',
        'edit' => 'Modifier le frais',
        'inbox' => 'Approbation des frais',
        'category_index' => 'Catégories de frais',
        'category_create' => 'Créer une catégorie de frais',
        'category_edit' => 'Modifier la catégorie de frais',
    ],
    'intro' => [
        'category' => 'Les catégories de frais regroupent les justificatifs (p. ex. repas, hébergement, réception) et définissent des valeurs par défaut comme le taux de TVA, l\'obligation de joindre un justificatif et si le frais est par défaut refacturable au client. L\'icône et la couleur définissent l\'apparence dans les listes et les rapports.',
    ],
    'field' => [
        'label' => 'Libellé',
        'slug' => 'Slug',
        'icon' => 'Icône (material symbol)',
        'color' => 'Couleur',
        'description' => 'Description',
        'sort' => 'Ordre',
        'is_active' => 'Actif',
        'default_tax_rate' => 'Taux de TVA (par défaut, %)',
        'requires_receipt' => 'Justificatif obligatoire',
        'default_billable' => 'Refacturable au client par défaut',
        'date' => 'Date du justificatif',
        'category' => 'Catégorie',
        'vendor' => 'Fournisseur',
        'amount_gross' => 'Montant brut',
        'amount_net' => 'Montant net',
        'tax_rate' => 'Taux de TVA (%)',
        'tax_amount' => 'Montant de TVA',
        'currency' => 'Devise',
        'payment_method' => 'Mode de paiement',
        'project' => 'Projet',
        'customer' => 'Client',
        'task' => 'Tâche',
        'billable' => 'Refacturable au client',
        'notes' => 'Notes',
        'status' => 'Statut',
        'attachments' => 'Justificatifs',
        'reimbursement_reference' => 'Référence de remboursement',
        'reject_reason' => 'Motif de rejet',
        'decided_at' => 'Décidé le',
        'reimbursed_at' => 'Remboursé le',
    ],
    'action' => [
        'create_category' => 'Créer une catégorie',
        'create' => 'Enregistrer un frais',
        'submit' => 'Soumettre pour approbation',
        'approve' => 'Approuver',
        'reject' => 'Rejeter',
        'cancel' => 'Annuler',
        'reimburse' => 'Marquer comme remboursé',
        'export' => 'Exporter en CSV',
    ],
    'help' => [
        'color' => 'Définit la couleur d\'accent pour l\'icône, le badge et les surbrillances dans les listes.',
        'gross_first' => 'Saisissez le montant brut du justificatif. Le montant net et la TVA sont calculés automatiquement.',
        'requires_receipt' => 'Si actif, au moins un justificatif (photo/PDF) est requis lors de la saisie.',
    ],
    'empty' => [
        'categories' => 'Aucune catégorie de frais pour le moment.',
        'expenses' => 'Aucun frais enregistré pour le moment.',
    ],
    'confirm' => [
        'delete_category' => 'Vraiment supprimer cette catégorie de frais ?',
        'delete_expense' => 'Vraiment supprimer ce frais ?',
    ],
];
