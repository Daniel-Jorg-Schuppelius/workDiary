<?php
/*
 * Created on   : Mon Jul 06 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : shipping.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'title' => 'Expédition & logistique',
    'intro' => 'Connexions transporteur pour les étiquettes d\'expédition et le suivi des colis (DHL Paket, UPS, FedEx). Une connexion par transporteur et organisation ; les identifiants sont stockés chiffrés.',

    'form_heading' => 'Ajouter une connexion',
    'form_heading_edit' => 'Modifier la connexion :carrier',
    'form_hint' => 'Choisissez le transporteur et saisissez ses identifiants. Modifiez les connexions existantes via « Modifier » dans la liste.',
    'secret_hint' => 'Le mot de passe et la clé API sont stockés chiffrés et ne sont plus jamais affichés. Laissez-les vides lors de la modification pour conserver les valeurs enregistrées.',
    'connections_heading' => 'Connexions existantes',
    'no_connections' => 'Aucune connexion transporteur configurée pour le moment.',
    'carrier_switched_off' => 'Le plugin :carrier est désactivé. Activez-le avant de créer des étiquettes ou de suivre des envois.',

    'field' => [
        'carrier' => 'Transporteur',
        'name' => 'Désignation',
        'username' => 'Utilisateur / ID client',
        'password' => 'Mot de passe / secret client',
        'api_key' => 'Clé API (DHL uniquement : dhl-api-key)',
        'returns_receiver_id' => 'ID du destinataire des retours (DHL uniquement)',
        'returns_receiver_id_hint' => 'Destinataire des retours créé dans le portail clients professionnels DHL ; nécessaire pour les étiquettes de retour.',
        'billing_number' => 'Numéro de facturation / de compte',
        'sandbox' => 'Sandbox / environnement de test',
        'active' => 'Actif',
        'weight_grams' => 'Poids (g)',
        'length_cm' => 'Longueur (cm)',
        'width_cm' => 'Largeur (cm)',
        'height_cm' => 'Hauteur (cm)',
    ],

    'label_short' => 'Expédition',
    'last_tracked' => 'Dernière vérification : :time',
    'confirm_cancel' => 'Annuler cette expédition auprès du transporteur ? L’étiquette devient invalide ; vous pourrez ensuite créer une nouvelle expédition.',

    'col' => [
        'mode' => 'Mode',
        'status' => 'Statut',
    ],

    'mode' => [
        'sandbox' => 'Sandbox',
        'production' => 'Production',
    ],

    'status_label' => [
        'active' => 'Actif',
        'inactive' => 'Inactif',
    ],

    'action' => [
        'save' => 'Enregistrer',
        'disconnect' => 'Désactiver',
        'edit' => 'Modifier',
        'cancel_edit' => 'Annuler',
        'download_label' => 'Télécharger l’étiquette',
        'track_now' => 'Consulter le statut de l’envoi',
        'cancel_shipment' => 'Annuler l’expédition',
        'create' => 'Expédier',
    ],

    'flash' => [
        'saved' => 'Connexion transporteur enregistrée.',
        'disconnected' => 'Connexion transporteur désactivée.',
        'credentials_required' => 'Une nouvelle connexion requiert l\'utilisateur/ID client et le mot de passe/secret client (DHL en plus : clé API).',
        'no_recipient' => 'La livraison n\'a pas de client comme destinataire.',
        'already_created' => 'Une expédition existe déjà pour cette livraison.',
        'no_connection' => 'Aucune connexion active n\'est configurée pour le transporteur sélectionné.',
        'label_created' => 'Expédition créée et étiquette récupérée.',
        'label_failed' => 'Impossible de créer l\'étiquette d\'expédition : :reason',
        'tracked' => 'Statut de l’envoi consulté : :status',
        'track_failed' => 'Impossible de consulter le statut de l’envoi : :reason',
        'cancelled' => 'Expédition annulée.',
        'cancel_failed' => 'Impossible d’annuler l’expédition : :reason',
        'not_cancellable' => 'L’envoi est déjà pris en charge par le transporteur et ne peut plus être annulé.',
        'exists_use_edit' => 'Une connexion existe déjà pour ce transporteur. Veuillez la modifier via « Modifier ».',
    ],

    'notify' => [
        'delivery_problem' => [
            'title' => 'Problème de livraison d\'une expédition',
            'message' => 'L\'expédition :tracking (:carrier) signale un problème de livraison.',
        ],
    ],

    // Statut d'expédition (ShipmentStatus).
    'status' => [
        'draft' => 'Brouillon',
        'labeled' => 'Étiquette créée',
        'in_transit' => 'En transit',
        'delivered' => 'Livré',
        'problem' => 'Problème de livraison',
        'cancelled' => 'Annulé',
    ],
    'parcel' => [
        'add' => 'Ajouter un colis',
        'edit' => 'Modifier le colis :no',
        'delete' => 'Supprimer le colis',
        'confirm_delete' => 'Supprimer le colis :no ? Ses numéros de série redeviennent libres.',
        'label' => 'Colis :no sur :of',
        'serials' => 'Numéros de série dans le colis',
        'no_serials' => 'Cette livraison n\'a aucun numéro de série libre.',
        'serial_count' => ':count n° de série',
        'saved' => 'Colis enregistré.',
        'deleted' => 'Colis supprimé.',
        'serial_not_allowed' => 'Les numéros de série doivent provenir de cette livraison et ne figurer dans aucun autre colis.',
        'locked' => 'Un ordre d\'expédition existe déjà pour cette livraison ; les colis sont figés.',
    ],
    'customs' => [
        'action' => 'Documents douaniers',
        'dialog_title' => 'Créer les documents douaniers',
        'required_hint' => 'Destination hors de l’UE : des documents douaniers sont nécessaires à l’exportation.',
        'eu_hint' => 'Destination dans l’UE : en règle générale, aucun document douanier n’est nécessaire. Exceptions : les territoires hors du territoire douanier, comme les îles Canaries ou Heligoland.',
        'reason' => 'Motif de l’envoi',
        'reason_hint' => 'Une vente donne lieu à une facture commerciale, sinon à une facture pro forma. Le motif est enregistré sur la livraison.',
        'submit' => 'Créer le PDF',
        'commercial_invoice' => 'Facture commerciale',
        'proforma_invoice' => 'Facture pro forma',
        'value' => 'Valeur des marchandises (prix)',
        'reasons' => [
            'sale' => 'Vente',
            'gift' => 'Cadeau',
            'sample' => 'Échantillon commercial',
            'documents' => 'Documents',
            'returned_goods' => 'Marchandises retournées',
            'repair' => 'Réparation',
            'other' => 'Autre',
        ],
        'error' => [
            'no_customer' => 'La livraison n’a pas de destinataire.',
            'missing' => 'Pour les documents douaniers de « :article », il manque : :fields.',
        ],
        'pdf' => [
            'date' => 'Date',
            'delivery_note' => 'Bon de livraison',
            'invoice' => 'Facture',
            'tracking' => 'Numéro de suivi',
            'sender' => 'Expéditeur',
            'recipient' => 'Destinataire',
            'vat_id' => 'N° TVA',
            'eori' => 'Numéro EORI',
            'reason' => 'Motif de l’envoi',
            'currency' => 'Devise',
            'col' => [
                'description' => 'Désignation des marchandises',
                'tariff' => 'Nomenclature douanière',
                'origin' => 'Pays d’origine',
                'quantity' => 'Quantité',
                'net_weight' => 'Poids net (kg)',
                'unit_value' => 'Valeur unitaire',
                'total_value' => 'Valeur totale',
            ],
            'total_net_weight' => 'Poids net total',
            'gross_weight' => 'Poids brut',
            'parcels' => 'Colis',
            'total_value' => 'Valeur totale',
            'no_sale' => 'Pas de vente — la valeur n’est indiquée qu’à des fins douanières.',
            'declaration' => 'Nous certifions que les informations figurant dans ce document sont exactes et complètes.',
            'place_date' => 'Lieu, date',
            'signature' => 'Signature',
        ],
    ],
];
