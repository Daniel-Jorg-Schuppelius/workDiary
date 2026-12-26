<?php
/*
 * Created on   : Fri Aug 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : invoice-import.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'action' => 'Convertir un fichier de facture en facture électronique', 'title' => 'Importer un fichier de facture', 'eyebrow' => 'Assistant facture électronique', 'submit' => 'Lire la facture',
    'intro' => 'Les factures PDF, Word et Excel sont lues sans exécuter de macros. Les valeurs reconnues doivent être vérifiées avant l\'émission.',
    'group_source' => 'Document source', 'group_target' => 'Cible et sortie', 'group_invoice' => 'Données de facture', 'group_einvoice' => 'Facture électronique',
    'file' => 'Fichier de facture', 'file_hint' => 'PDF, XML (XRechnung), DOCX, DOC, XLSX ou XLS jusqu\'à 20 Mo. Les PDF ZUGFeRD et les XML XRechnung sont importés de manière structurée ; l\'OCR est utilisé pour les scans PDF si disponible.', 'delivery_format' => 'Format de sortie préféré',
    'review_hint' => 'L\'original reste inchangé dans la GED. Les données reconnues automatiquement sont des suggestions, pas une validation.',
    'format' => ['pdf' => 'PDF', 'xrechnung' => 'XRechnung (XML)', 'xrechnung_cii' => 'XRechnung (XML, syntaxe CII)', 'zugferd' => 'ZUGFeRD (PDF hybride)', 'pdf_xrechnung' => 'PDF et XRechnung (XML)'],
    'default_line' => 'Prestations selon la facture originale :number', 'source_title' => 'Fichier original de la facture :number', 'source_description' => 'Document source inchangé de l\'import de facture.',
    'success' => 'Fichier de facture lu et créé comme brouillon. Veuillez vérifier les données et les lignes de facture.', 'options_title' => 'Données de facture et de facture électronique', 'options_action' => 'Données e-facture', 'options_saved' => 'Données de facture et de facture électronique enregistrées.',
    'invoice_number' => 'Numéro de facture', 'currency' => 'Devise', 'issue_date' => 'Date de facture', 'due_date' => 'Échéance', 'buyer_reference' => 'Référence acheteur / Leitweg-ID',
    'buyer_reference_hint' => 'Remplace pour cette facture la référence acheteur de la fiche client.', 'buyer_reference_create_hint' => 'Optionnel par facture ; la fiche client est utilisée si vide.',
    'imported_notice' => 'Prérempli à partir d\'un fichier de facture', 'imported_detail' => 'Taux de reconnaissance : :confidence %. Vérifiez numéro, dates, montants, TVA et lignes sur l\'original.', 'original' => 'Fichier original',
    'structured_detail' => 'Facture électronique structurée (:profile) — :lines ligne(s) importée(s).',
    'table_lines_detail' => ':lines ligne(s) importée(s) depuis un tableau reconnu (contrôle des totaux réussi).',
    'validation' => ['passed' => 'Validation KoSIT réussie.', 'failed' => 'Validation KoSIT échouée (:count erreurs) — détails via la validation e-facture.', 'unavailable' => 'Validation KoSIT indisponible (validateur non installé).'],
    'preferred_format' => 'Sortie préférée :', 'flexibility_hint' => 'PDF, XRechnung et ZUGFeRD restent disponibles séparément.', 'mail_hint' => 'Choisissez le format de la pièce jointe. Les brouillons sont émis automatiquement à l\'envoi.',
    'customer_default_option' => 'Standard client (sinon PDF)', 'customer_default_format' => 'Format e-facture par défaut', 'customer_default_format_hint' => 'Préréglage pour les nouvelles factures et l\'import de fichiers de ce client.', 'no_default_format' => 'Aucun standard (PDF)',
    'review_title' => 'Vérifier l\'import — :nr', 'review_nav' => 'Vérifier l\'import', 'review_action' => 'Vérifier l\'import', 'review_confirm' => 'Confirmer la vérification', 'review_confirmed' => 'Vérification de l\'import confirmée.',
    'review_badge_open' => 'Vérification en attente', 'review_badge_done' => 'Vérifié', 'review_back_to_invoice' => 'Vers la facture', 'review_original' => 'Fichier original', 'review_detected' => 'Valeurs reconnues',
    'review_no_preview' => 'Pas d\'aperçu intégré pour ce format — veuillez télécharger le fichier original.',
    'review_field' => 'Champ', 'review_detected_value' => 'Reconnu', 'review_current_value' => 'Dans le brouillon',
    'review_net' => 'Montant net', 'review_tax' => 'Montant de TVA', 'review_gross' => 'Montant brut', 'review_tax_rate' => 'Taux de TVA (%)',
    'review_skonto' => 'Escompte', 'review_skonto_value' => ':percent % si paiement sous :days jours', 'review_payment_terms' => 'Délai de paiement (jours)',
    'review_iban' => 'IBAN dans le document', 'review_seller_vat' => 'N° TVA dans le document',
    'review_items' => 'Lignes du brouillon', 'review_items_hint' => 'Les lignes se modifient sur la page de la facture ; les données d\'en-tête et e-facture via « Données e-facture ».',
    'review_item_description' => 'Description', 'review_item_quantity' => 'Quantité', 'review_item_unit' => 'Unité', 'review_item_price' => 'Prix unitaire', 'review_item_amount' => 'Montant',
    'error' => ['external_billing' => 'Une application externe gère la facturation de ce client. L\'import local de factures est verrouillé.', 'duplicate' => 'Ce fichier de facture a déjà été importé.', 'no_text' => 'Aucune donnée de facture n\'a pu être lue dans le fichier.', 'xml_not_einvoice' => 'Le fichier XML n\'est pas une facture électronique lisible (XRechnung UBL/CII).', 'unsupported_format' => 'PDF, XML, DOCX, DOC, XLSX et XLS sont pris en charge.', 'unreadable' => 'Le fichier de facture est endommagé ou n\'a pas pu être lu en toute sécurité.', 'proforma' => 'Les factures pro forma ne peuvent être envoyées qu\'en PDF.'],
    'warning' => [
        'missing_number' => 'Le numéro de facture n\'a pas été reconnu de façon fiable.', 'missing_issued_on' => 'La date de facture n\'a pas été reconnue de façon fiable.', 'missing_net' => 'Le montant net n\'a pas été reconnu de façon fiable.',
        'totals_mismatch' => 'Les montants net, TVA et brut reconnus sont incohérents.',
        'pages_unread' => 'Certaines pages numérisées n’ont pas pu être lues ; leurs données manquent. Veuillez vérifier l’original.',
        'duplicate_number' => 'Le numéro de facture reconnu existe déjà ; un numéro local libre a été utilisé.',
        'credit_note_source' => 'Le document source est un avoir/une facture rectificative — vérifiez le type de document.',
        'prepaid_ignored' => 'Le document source contient des acomptes (BT-113) ; ils n\'ont pas été repris.',
        'charges_present' => 'Le document source contient des majorations au niveau du document ; elles n\'ont pas été reprises.',
        'kosit_invalid' => 'La validation KoSIT du document source signale des erreurs.',
        'totals_recalculated_mismatch' => 'Le recalcul local diffère du total du document source.',
        'line_items_rejected_totals' => 'Un tableau de lignes a été reconnu mais sa somme contredit le montant net reconnu — la ligne de synthèse a été utilisée.',
        'seller_iban_mismatch' => 'L\'IBAN du document diffère de l\'IBAN enregistré de l\'organisation.',
        'seller_vat_mismatch' => 'Le n° TVA du document diffère de celui enregistré de l\'organisation.',
        'ai_fields_filled' => 'Certains champs ont été complétés par suggestion IA (avec contrôle de confiance) — vérifiez sur l\'original.',
    ],
];
