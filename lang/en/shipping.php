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
    'title' => 'Shipping & Logistics',
    'intro' => 'Carrier connections for shipping labels and shipment tracking (DHL Parcel, UPS, FedEx). One connection per carrier and organization; credentials are stored encrypted.',

    'form_heading' => 'Add connection',
    'form_heading_edit' => 'Edit :carrier connection',
    'form_hint' => 'Pick the carrier and enter its credentials. Change existing connections via “Edit” in the list.',
    'secret_hint' => 'Password and API key are stored encrypted and never shown again. Leave them blank when editing to keep the stored values.',
    'connections_heading' => 'Existing connections',
    'no_connections' => 'No carrier connection configured yet.',
    'carrier_switched_off' => 'The plugin :carrier is switched off. Switch it on before creating labels or tracking shipments.',

    'field' => [
        'carrier' => 'Carrier',
        'name' => 'Label',
        'username' => 'User / client ID',
        'password' => 'Password / client secret',
        'api_key' => 'API key (DHL only: dhl-api-key)',
        'returns_receiver_id' => 'Returns receiver ID (DHL only)',
        'returns_receiver_id_hint' => 'Returns receiver set up in the DHL business customer portal; required for return labels.',
        'billing_number' => 'Billing/account number',
        'sandbox' => 'Sandbox / test environment',
        'active' => 'Active',
        'weight_grams' => 'Weight (g)',
        'length_cm' => 'Length (cm)',
        'width_cm' => 'Width (cm)',
        'height_cm' => 'Height (cm)',
    ],

    'label_short' => 'Shipping',
    'last_tracked' => 'Last checked: :time',
    'confirm_cancel' => 'Cancel this shipment with the carrier? The label becomes invalid; you can then create a new shipment.',

    'col' => [
        'mode' => 'Mode',
        'status' => 'Status',
    ],

    'mode' => [
        'sandbox' => 'Sandbox',
        'production' => 'Production',
    ],

    'status_label' => [
        'active' => 'Active',
        'inactive' => 'Inactive',
    ],

    'action' => [
        'save' => 'Save',
        'disconnect' => 'Deactivate',
        'edit' => 'Edit',
        'cancel_edit' => 'Cancel',
        'download_label' => 'Download label',
        'track_now' => 'Check shipment status',
        'cancel_shipment' => 'Cancel shipment',
        'create' => 'Ship',
    ],

    'flash' => [
        'saved' => 'Carrier connection saved.',
        'disconnected' => 'Carrier connection deactivated.',
        'credentials_required' => 'A new connection requires user/client ID and password/client secret (DHL additionally: API key).',
        'no_recipient' => 'The delivery has no customer as recipient.',
        'already_created' => 'A shipment already exists for this delivery.',
        'no_connection' => 'No active connection is configured for the selected carrier.',
        'label_created' => 'Shipment created and label retrieved.',
        'label_failed' => 'Could not create the shipping label: :reason',
        'tracked' => 'Shipment status checked: :status',
        'track_failed' => 'Could not check the shipment status: :reason',
        'cancelled' => 'Shipment cancelled.',
        'cancel_failed' => 'Could not cancel the shipment: :reason',
        'not_cancellable' => 'The shipment is already with the carrier and can no longer be cancelled.',
        'exists_use_edit' => 'A connection for this carrier already exists. Please change it via “Edit”.',
    ],

    'notify' => [
        'delivery_problem' => [
            'title' => 'Delivery problem with a shipment',
            'message' => 'Shipment :tracking (:carrier) reports a delivery problem.',
        ],
    ],

    // Shipment status (ShipmentStatus).
    'status' => [
        'draft' => 'Draft',
        'labeled' => 'Label created',
        'in_transit' => 'In transit',
        'delivered' => 'Delivered',
        'problem' => 'Delivery problem',
        'cancelled' => 'Cancelled',
    ],
    'parcel' => [
        'add' => 'Add parcel',
        'edit' => 'Edit parcel :no',
        'delete' => 'Delete parcel',
        'confirm_delete' => 'Delete parcel :no? Its serial numbers become free again.',
        'label' => 'Parcel :no of :of',
        'serials' => 'Serial numbers in the parcel',
        'no_serials' => 'This delivery has no free serial numbers.',
        'serial_count' => ':count serial no.',
        'saved' => 'Parcel saved.',
        'deleted' => 'Parcel deleted.',
        'serial_not_allowed' => 'Serial numbers must come from this delivery and must not be in another parcel.',
        'locked' => 'A shipping order already exists for this delivery; the parcels are fixed.',
    ],
    'customs' => [
        'action' => 'Customs documents',
        'dialog_title' => 'Create customs documents',
        'required_hint' => 'Destination outside the EU: customs documents are required for export.',
        'eu_hint' => 'Destination inside the EU: customs documents are usually not required. Exceptions are areas outside the customs territory such as the Canary Islands or Heligoland.',
        'reason' => 'Reason for export',
        'reason_hint' => 'A sale produces a commercial invoice, anything else a pro forma invoice. The reason is stored on the delivery.',
        'submit' => 'Create PDF',
        'commercial_invoice' => 'Commercial invoice',
        'proforma_invoice' => 'Pro forma invoice',
        'value' => 'Value of goods (price)',
        'reasons' => [
            'sale' => 'Sale of goods',
            'gift' => 'Gift',
            'sample' => 'Commercial sample',
            'documents' => 'Documents',
            'returned_goods' => 'Returned goods',
            'repair' => 'Repair',
            'other' => 'Other',
        ],
        'error' => [
            'no_customer' => 'The delivery has no recipient.',
            'missing' => 'The customs documents for “:article” are missing: :fields.',
        ],
        'pdf' => [
            'date' => 'Date',
            'delivery_note' => 'Delivery note',
            'invoice' => 'Invoice',
            'tracking' => 'Tracking number',
            'sender' => 'Sender',
            'recipient' => 'Recipient',
            'vat_id' => 'VAT ID',
            'eori' => 'EORI number',
            'reason' => 'Reason for export',
            'currency' => 'Currency',
            'col' => [
                'description' => 'Description of goods',
                'tariff' => 'HS tariff number',
                'origin' => 'Country of origin',
                'quantity' => 'Quantity',
                'net_weight' => 'Net weight (kg)',
                'unit_value' => 'Unit value',
                'total_value' => 'Total value',
            ],
            'total_net_weight' => 'Total net weight',
            'gross_weight' => 'Gross weight',
            'parcels' => 'Parcels',
            'total_value' => 'Total value',
            'no_sale' => 'No sale — the value is stated for customs purposes only.',
            'declaration' => 'We declare that the information in this document is true and complete.',
            'place_date' => 'Place, date',
            'signature' => 'Signature',
        ],
    ],
];
