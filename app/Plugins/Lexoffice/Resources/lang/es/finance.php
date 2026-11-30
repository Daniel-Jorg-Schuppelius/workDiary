<?php
/*
 * Created on   : Wed Sep 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : finance.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    // Steuerfall der Übergabe (MVP-1712)
    'tax_case' => [
        'not_taxable_outside_third_country' => 'Para servicios no sujetos en Alemania, Lexoffice solo ofrece «servicios a terceros países». Si el lugar de prestación está en la UE (por ejemplo, un inmueble en otro país de la UE) o en varias zonas, no hay un tipo de impuesto adecuado: facture en workDiary o registre el documento manualmente en Lexoffice.',
        'contact_required' => 'Para «:case», Lexoffice exige un contacto creado allí; el cliente aún no está vinculado con Lexoffice. Transfiera primero el contacto.',
        'time_voucher' => 'Para el caso fiscal «:case», la interfaz de comprobantes de Lexoffice no tiene categoría contable (por ejemplo, § 13b en Alemania o exención según el § 4 UStG). Transfiera los tiempos a Lexoffice mediante la entrega de facturación, que envía el tipo de impuesto adecuado.',
        'time_voucher_mixed' => 'Los tiempos dan lugar a varios casos fiscales (:case); un comprobante solo admite uno. Facture los tiempos por separado, por ejemplo mediante la entrega de facturación por caso fiscal.',
        'time_voucher_currency' => 'Un comprobante de Lexoffice solo admite importes en euros, pero al cliente se le factura en :currency. Facture en workDiary o registre el comprobante manualmente en Lexoffice.',
    ],
    'time_voucher' => [
        'flat_repeat' => 'El comprobante contiene de nuevo una tarifa plana para :count pedido aunque ya se habían facturado tiempos de este pedido (:orders). Revise el comprobante en Lexoffice.|El comprobante contiene de nuevo una tarifa plana para :count pedidos aunque ya se habían facturado tiempos de estos pedidos (:orders). Revise el comprobante en Lexoffice.',
        'outcome_unclear' => 'Lexoffice no respondió para el comprobante de tiempos :number. Vuelva a transferir en unos minutos: entonces se comprueba primero si Lexoffice creó el comprobante y los tiempos no se envían dos veces.',
        'incomplete' => 'El comprobante de tiempos :number aún no está completado: la respuesta de Lexoffice está pendiente o la incorporación se interrumpió. La próxima transferencia lo completa primero.',
        'preview' => [
            'title' => 'Tiempos como comprobante a Lexoffice',
            'period' => 'Periodo de prestación :from – :to. La vista previa no envía nada; solo «Crear comprobante» transfiere a Lexoffice.',
            'submit' => 'Crear comprobante',
            'submit_open' => 'Completar el comprobante abierto',
            'open_note' => 'Sus tiempos no figuran en esta vista previa. Si Lexoffice no lo creó, salen con el próximo comprobante.',
            'flat_repeat' => 'Se vuelve a cobrar una tarifa plana para :count pedido aunque ya se han facturado tiempos de este pedido (:orders). Si no debe cobrarse otra vez, cancele y excluya los tiempos (otro periodo o no facturable).|Se vuelve a cobrar una tarifa plana para :count pedidos aunque ya se han facturado tiempos de estos pedidos (:orders). Si no debe cobrarse otra vez, cancele y excluya los tiempos (otro periodo o no facturable).',
            'entry_count' => ':count registro de tiempo|:count registros de tiempo',
            'hint' => 'Lexoffice recibe un comprobante contable con los importes por tipo impositivo, no las posiciones individuales.',
            'column' => ['position' => 'Posición', 'quantity' => 'Cantidad', 'unit_price' => 'Precio unitario', 'vat' => 'IVA', 'net' => 'Neto'],
            'total' => ['net' => 'Neto', 'tax' => 'IVA', 'gross' => 'Bruto'],
        ],
    ],
    'error' => [
        'lexoffice_contact_missing' => 'No hay contacto de Lexoffice para el cliente — sincronice primero el contacto.',
        'lexoffice_delivery_no_customer' => 'Una entrega sin cliente no puede transferirse como albarán.',
        'lexoffice_delivery_not_linked' => 'No hay ningún albarán de Lexoffice vinculado a esta entrega.',
        'lexoffice_dunning_not_invoice' => 'Solo se puede crear un aviso de pago para una factura.',
        'lexoffice_not_configured' => 'Lexoffice no está configurado para esta organización (falta la clave API).',
        'lexoffice_outcome_unclear' => 'Resultado del traspaso a Lexoffice incierto (tiempo de espera agotado tras el envío): no repita a ciegas; la próxima ejecución busca el borrador mediante el marcador de origen.',
        'contact_billing_address' => 'El contacto «:customer» necesita exactamente una dirección de facturación en Lexoffice, pero tiene :count. Corrija la dirección allí y repita el traspaso.',
        'lexoffice_oc_no_customer' => 'Una orden de fabricación sin cliente no puede transferirse como confirmación de pedido.',
        'lexoffice_oc_not_linked' => 'No hay ninguna confirmación de pedido de Lexoffice vinculada a esta orden de fabricación.',
        'lexoffice_quote_no_customer' => 'Una orden de fabricación sin cliente no puede transferirse como oferta.',
        'lexoffice_document_no_customer' => 'Un documento sin cliente no puede transferirse a Lexoffice.',
        'lexoffice_quote_not_linked' => 'No hay ninguna oferta de Lexoffice vinculada a esta orden de fabricación.',
    ],
    'lexoffice' => [
        'introduction' => 'Les facturamos como sigue nuestras entregas y servicios.',
        'delivery_title' => 'Albarán',
        'transfer_marker' => 'Referencia de traspaso :marker',
    ],
    'vouchers' => [
        'sync_now' => 'Sincronizar comprobantes ahora',
        'sync_confirm' => "¿Sincronizar ahora los comprobantes con Lexoffice? La ejecución obtiene en segundo plano los comprobantes nuevos y modificados; la sincronización completa diaria no se ve afectada.",
        'sync_hint' => "Obtiene en segundo plano los comprobantes nuevos y modificados de Lexoffice: el equivalente manual de la sincronización de comprobantes programada.",
    ],
];
