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
    'action' => 'Convertir archivo de factura en factura electrónica', 'title' => 'Importar archivo de factura', 'eyebrow' => 'Asistente de factura electrónica', 'submit' => 'Leer factura',
    'intro' => 'Las facturas PDF, Word y Excel se leen sin ejecutar macros. Los valores reconocidos deben revisarse antes de la emisión.',
    'group_source' => 'Documento de origen', 'group_target' => 'Destino y salida', 'group_invoice' => 'Datos de la factura', 'group_einvoice' => 'Factura electrónica',
    'file' => 'Archivo de factura', 'file_hint' => 'PDF, XML (XRechnung), DOCX, DOC, XLSX o XLS hasta 20 MB. Los PDF ZUGFeRD y los XML XRechnung se importan de forma estructurada; para escaneos PDF se usa OCR si está disponible.', 'delivery_format' => 'Formato de salida preferido',
    'review_hint' => 'El original permanece sin cambios en el DMS. Los datos reconocidos automáticamente son propuestas, no una aprobación.',
    'format' => ['pdf' => 'PDF', 'xrechnung' => 'XRechnung (XML)', 'xrechnung_cii' => 'XRechnung (XML, sintaxis CII)', 'zugferd' => 'ZUGFeRD (PDF híbrido)', 'pdf_xrechnung' => 'PDF y XRechnung (XML)'],
    'default_line' => 'Servicios según la factura original :number', 'source_title' => 'Archivo original de la factura :number', 'source_description' => 'Documento de origen sin cambios de la importación de la factura.',
    'success' => 'Archivo de factura leído y creado como borrador. Revise los datos y las líneas de la factura.', 'options_title' => 'Datos de factura y factura electrónica', 'options_action' => 'Datos de e-factura', 'options_saved' => 'Datos de factura y factura electrónica guardados.',
    'invoice_number' => 'Número de factura', 'currency' => 'Moneda', 'issue_date' => 'Fecha de factura', 'due_date' => 'Vencimiento', 'buyer_reference' => 'Referencia del comprador / Leitweg-ID',
    'buyer_reference_hint' => 'Sustituye para esta factura la referencia del comprador de la ficha del cliente.', 'buyer_reference_create_hint' => 'Opcional por factura; si está vacío se usa la ficha del cliente.',
    'imported_notice' => 'Precargada desde un archivo de factura', 'imported_detail' => 'Grado de reconocimiento: :confidence %. Compruebe número, fechas, importes, IVA y líneas con el original.', 'original' => 'Archivo original',
    'structured_detail' => 'Factura electrónica estructurada (:profile) — se importaron :lines línea(s).',
    'table_lines_detail' => ':lines línea(s) importadas de una tabla reconocida (control de totales superado).',
    'validation' => ['passed' => 'Validación KoSIT superada.', 'failed' => 'Validación KoSIT fallida (:count errores) — detalles en la validación de e-factura.', 'unavailable' => 'Validación KoSIT no disponible (validador no instalado).'],
    'preferred_format' => 'Salida preferida:', 'flexibility_hint' => 'PDF, XRechnung y ZUGFeRD siguen disponibles por separado.', 'mail_hint' => 'Elija el formato del adjunto. Los borradores se emiten automáticamente al enviar.',
    'customer_default_option' => 'Estándar del cliente (si no, PDF)', 'customer_default_format' => 'Formato de e-factura predeterminado', 'customer_default_format_hint' => 'Valor por defecto para nuevas facturas e importaciones de archivos de este cliente.', 'no_default_format' => 'Sin estándar (PDF)',
    'review_title' => 'Revisar importación — :nr', 'review_nav' => 'Revisar importación', 'review_action' => 'Revisar importación', 'review_confirm' => 'Confirmar revisión', 'review_confirmed' => 'Revisión de la importación confirmada.',
    'review_badge_open' => 'Revisión pendiente', 'review_badge_done' => 'Revisada', 'review_back_to_invoice' => 'A la factura', 'review_original' => 'Archivo original', 'review_detected' => 'Valores reconocidos',
    'review_no_preview' => 'No hay vista previa integrada para este formato — descargue el archivo original.',
    'review_field' => 'Campo', 'review_detected_value' => 'Reconocido', 'review_current_value' => 'En el borrador',
    'review_net' => 'Importe neto', 'review_tax' => 'Importe de IVA', 'review_gross' => 'Importe bruto', 'review_tax_rate' => 'Tipo de IVA (%)',
    'review_skonto' => 'Descuento por pronto pago', 'review_skonto_value' => ':percent % pagando en :days días', 'review_payment_terms' => 'Plazo de pago (días)',
    'review_iban' => 'IBAN en el documento', 'review_seller_vat' => 'NIF-IVA en el documento',
    'review_items' => 'Líneas del borrador', 'review_items_hint' => 'Las líneas se editan en la página de la factura; los datos de cabecera y e-factura mediante «Datos de e-factura».',
    'review_item_description' => 'Descripción', 'review_item_quantity' => 'Cantidad', 'review_item_unit' => 'Unidad', 'review_item_price' => 'Precio unitario', 'review_item_amount' => 'Importe',
    'error' => ['external_billing' => 'Una aplicación externa gestiona la facturación de este cliente. La importación local está bloqueada.', 'duplicate' => 'Este archivo de factura ya fue importado.', 'no_text' => 'No se pudieron leer datos de factura del archivo.', 'xml_not_einvoice' => 'El archivo XML no es una factura electrónica legible (XRechnung UBL/CII).', 'unsupported_format' => 'Se admiten PDF, XML, DOCX, DOC, XLSX y XLS.', 'unreadable' => 'El archivo de factura está dañado o no se pudo leer de forma segura.', 'proforma' => 'Las facturas proforma solo pueden enviarse como PDF.'],
    'warning' => [
        'missing_number' => 'El número de factura no se reconoció de forma fiable.', 'missing_issued_on' => 'La fecha de factura no se reconoció de forma fiable.', 'missing_net' => 'El importe neto no se reconoció de forma fiable.',
        'totals_mismatch' => 'Los importes neto, IVA y bruto reconocidos son incoherentes.',
        'pages_unread' => 'No se pudieron leer algunas páginas escaneadas; faltan sus datos. Compruébelo en el original.',
        'duplicate_number' => 'El número de factura reconocido ya existe; se usó un número local libre.',
        'credit_note_source' => 'El documento de origen es un abono/factura rectificativa — compruebe el tipo de documento.',
        'prepaid_ignored' => 'El documento de origen contiene anticipos (BT-113); no se importaron.',
        'charges_present' => 'El documento de origen contiene recargos a nivel de documento; no se importaron.',
        'kosit_invalid' => 'La validación KoSIT del documento de origen indica errores.',
        'totals_recalculated_mismatch' => 'El recálculo local difiere del total del documento de origen.',
        'line_items_rejected_totals' => 'Se reconoció una tabla de líneas pero su suma contradice el neto reconocido — se usó la línea resumen.',
        'seller_iban_mismatch' => 'El IBAN del documento difiere del IBAN registrado de la organización.',
        'seller_vat_mismatch' => 'El NIF-IVA del documento difiere del registrado de la organización.',
        'ai_fields_filled' => 'Algunos campos se completaron mediante propuesta de IA (con control de confianza) — verifíquelos con el original.',
    ],
];
