<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : invoice_requirements.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Pflichtangaben einer Eingangsrechnung als PDF oder Bild (Feature 208, MVP-2079).
return [
    'title' => 'Mentions obligatoires de la facture (§ 14 UStG)',
    'intro' => 'Liste de contrôle établie à partir du texte du PDF ou de l’image. Une indication pour la comptabilité : elle ne bloque ni la validation ni le paiement.',
    'action' => 'Contrôler les mentions obligatoires',
    'checked_at' => 'Contrôlé le :date.',
    'stale' => 'Le document a une nouvelle version ; la liste sera recréée pour celle-ci.',
    'lines' => '{1} :count ligne|[2,*] :count lignes',
    'status' => [
        'found' => 'trouvé',
        'missing' => 'non trouvé',
        'uncertain' => 'incertain',
    ],
    'item' => [
        'supplier' => 'Nom et adresse du fournisseur',
        'recipient' => 'Nom et adresse du destinataire',
        'tax_id' => 'Numéro fiscal ou numéro de TVA du fournisseur',
        'issue_date' => 'Date d’émission',
        'invoice_number' => 'Numéro de facture',
        'supply' => 'Quantité et nature de la prestation',
        'supply_date' => 'Date de la livraison ou de la prestation',
        'net_by_rate' => 'Montant hors taxe par taux',
        'tax' => 'Taux et montant de la taxe ou mention de l’exonération',
        'credit_note' => 'Mention « Gutschrift » (autofacturation)',
        'total' => 'Montant et taxe en un seul total',
        'tax_rate' => 'Taux de taxe ou mention de l’exonération',
    ],
    'scope' => [
        'small_amount' => 'Facture de faible montant jusqu’à 250 euros : liste abrégée selon le § 33 UStDV.',
    ],
    'scope_reason' => [
        'currency' => 'Total jusqu’à 250, mais pas en euros : la liste complète du § 14, al. 4 UStG est contrôlée.',
        'reverse_charge' => 'Jusqu’à 250 euros, mais avec autoliquidation (§ 13b UStG) : le § 33 UStDV ne s’applique pas, la liste complète est contrôlée.',
        'intra_community' => 'Jusqu’à 250 euros, mais livraison intracommunautaire (§ 6a UStG) : le § 33 UStDV ne s’applique pas, la liste complète est contrôlée.',
    ],
    'exemption' => [
        'reverse_charge' => 'Autoliquidation (§ 13b UStG)',
        'intra_community' => 'Livraison intracommunautaire exonérée',
        'export' => 'Exportation exonérée',
        'small_business' => 'Petite entreprise (§ 19 UStG)',
        'exempt' => 'Exonération (§ 4 UStG)',
    ],
    'note' => [
        'name_differs' => 'Le nom diffère des données de base de votre organisation.',
        'address_differs' => 'L’adresse diffère des données de base de votre organisation.',
        'address_missing' => 'Le nom de votre organisation figure sur la facture, mais aucune adresse n’a été trouvée.',
        'other_party' => 'Seule une autre adresse a été trouvée — la facture est-elle adressée à votre organisation ?',
        'no_master_address' => 'Sans adresse dans les données de base de l’organisation (paramètres de facture électronique), seul le nom a été comparé.',
        'address_incomplete' => 'Le nom ou la rue manque ; l’adresse complète est exigée.',
        'checksum' => 'Le numéro a le format d’un numéro de TVA, mais la clé de contrôle est fausse.',
        'only_own' => 'Seul le numéro de votre organisation a été trouvé, pas celui du fournisseur.',
        'ai' => 'La valeur provient de la reconnaissance par IA — veuillez la vérifier sur l’original.',
        'order_reference' => 'Seul un numéro de commande a été trouvé.',
        'equals_issue_date' => 'La facture indique la date de facture comme date de la prestation.',
        'several_rates' => 'Plusieurs taux de taxe, mais aucune ventilation du montant hors taxe trouvée.',
        'descriptive' => 'Lignes trouvées, mais aucune quantité avec unité.',
        'partial' => 'Trouvé en partie seulement : le taux et le montant de la taxe doivent tous deux figurer sur la facture.',
        'zero_tax' => 'Aucune taxe indiquée et aucune mention d’exonération trouvée.',
        'credit_note_roles' => 'En autofacturation, c’est le destinataire qui émet : la liste contrôle votre organisation en tant que fournisseur.',
    ],
    'transition' => [
        'notice' => 'Prestation :year : entre entreprises nationales, une facture PDF ou papier de plus de 250 euros n’est admise que si l’émetteur a réalisé au plus 800 000 euros de chiffre d’affaires total l’année précédente ou facture par EDI (§ 27, al. 38 UStG). workDiary ne connaît pas le chiffre d’affaires de l’émetteur ; demandez une facture électronique si nécessaire.',
        'warning' => 'Prestation :year : entre entreprises nationales, une facture PDF ou papier de plus de 250 euros ne suffit plus ; la facture doit être électronique (§ 27, al. 38 UStG). Veuillez demander une facture électronique.',
        'basis_issue_date' => 'Sans date de prestation, la date de facture est retenue ici.',
    ],
    'state' => [
        'none' => 'Aucune liste de contrôle n’existe encore pour cette facture reçue.',
        'pending' => 'Contrôle des mentions obligatoires en cours …',
        'no_text' => 'Aucun texte lisible n’a été trouvé dans le document.',
        'failed' => 'Le texte du document n’a pas pu être lu.',
        'too_large' => 'Le fichier dépasse la limite de la reconnaissance de texte.',
        'too_many_pages' => 'Le PDF n’a pas de couche texte et compte plus de pages que la reconnaissance de texte n’en lit.',
        'unsupported' => 'Aucun texte ne peut être lu dans ce format de fichier.',
    ],
    'flash' => [
        'queued' => 'Les mentions obligatoires sont en cours de contrôle ; le résultat apparaîtra sous peu.',
        'not_applicable' => 'La liste de contrôle ne s’applique qu’aux factures en PDF ou en image.',
    ],
];
