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
    'title' => 'Datos obligatorios de la factura (§ 14 UStG)',
    'intro' => 'Lista de comprobación a partir del texto del PDF o de la imagen. Es un aviso para la contabilidad: no bloquea ni la autorización ni el pago.',
    'action' => 'Comprobar datos obligatorios',
    'checked_at' => 'Comprobado el :date.',
    'stale' => 'El documento tiene una nueva versión; la lista se volverá a crear para ella.',
    'lines' => '{1} :count posición|[2,*] :count posiciones',
    'status' => [
        'found' => 'encontrado',
        'missing' => 'no encontrado',
        'uncertain' => 'dudoso',
    ],
    'item' => [
        'supplier' => 'Nombre y dirección del proveedor',
        'recipient' => 'Nombre y dirección del destinatario',
        'tax_id' => 'Número fiscal o NIF-IVA del proveedor',
        'issue_date' => 'Fecha de emisión',
        'invoice_number' => 'Número de factura',
        'supply' => 'Cantidad y tipo de la prestación',
        'supply_date' => 'Fecha de la entrega o prestación',
        'net_by_rate' => 'Base imponible por tipo de IVA',
        'tax' => 'Tipo y cuota de IVA o referencia a la exención',
        'credit_note' => 'Mención «Gutschrift» (autofacturación)',
        'total' => 'Base e impuesto en un solo importe',
        'tax_rate' => 'Tipo de IVA o referencia a la exención',
    ],
    'scope' => [
        'small_amount' => 'Factura de importe reducido hasta 250 euros: lista abreviada según el § 33 UStDV.',
    ],
    'scope_reason' => [
        'currency' => 'Importe total hasta 250, pero no en euros: se comprueba la lista completa del § 14, apdo. 4 UStG.',
        'reverse_charge' => 'Hasta 250 euros, pero con inversión del sujeto pasivo (§ 13b UStG): el § 33 UStDV no se aplica, se comprueba la lista completa.',
        'intra_community' => 'Hasta 250 euros, pero entrega intracomunitaria (§ 6a UStG): el § 33 UStDV no se aplica, se comprueba la lista completa.',
    ],
    'exemption' => [
        'reverse_charge' => 'Inversión del sujeto pasivo (§ 13b UStG)',
        'intra_community' => 'Entrega intracomunitaria exenta',
        'export' => 'Exportación exenta',
        'small_business' => 'Pequeño empresario (§ 19 UStG)',
        'exempt' => 'Exención fiscal (§ 4 UStG)',
    ],
    'note' => [
        'name_differs' => 'El nombre no coincide con los datos maestros de su organización.',
        'address_differs' => 'La dirección no coincide con los datos maestros de su organización.',
        'address_missing' => 'El nombre de su organización figura en la factura, pero no se encontró la dirección.',
        'other_party' => 'Solo se encontró otra dirección: ¿está la factura dirigida a su organización?',
        'no_master_address' => 'Sin dirección en los datos maestros de la organización (ajustes de factura electrónica) solo se comparó el nombre.',
        'address_incomplete' => 'Falta el nombre o la calle; se exige la dirección completa.',
        'checksum' => 'El número tiene el formato de un NIF-IVA, pero el dígito de control no es correcto.',
        'only_own' => 'Solo se encontró el número de su organización, no el del proveedor.',
        'ai' => 'El valor procede del reconocimiento por IA; compruébelo en el original.',
        'order_reference' => 'Solo se encontró un número de pedido.',
        'equals_issue_date' => 'La factura indica la fecha de factura como fecha de la prestación.',
        'several_rates' => 'Varios tipos de IVA, pero no se encontró el desglose de la base.',
        'descriptive' => 'Se encontraron posiciones, pero ninguna cantidad con unidad.',
        'partial' => 'Solo se encontró una parte: el tipo y la cuota de IVA deben figurar ambos en la factura.',
        'zero_tax' => 'No se indica impuesto ni se encontró referencia a una exención.',
        'credit_note_roles' => 'En la autofacturación emite el destinatario: la lista comprueba a su organización como proveedor.',
    ],
    'transition' => [
        'notice' => 'Prestación :year: entre empresarios nacionales, una factura en PDF o papel de más de 250 euros solo se admite si el emisor tuvo un volumen de negocio total de 800 000 euros como máximo el año anterior o factura por EDI (§ 27, apdo. 38 UStG). workDiary no conoce el volumen de negocio del emisor; solicite una factura electrónica si es necesario.',
        'warning' => 'Prestación :year: entre empresarios nacionales ya no basta una factura en PDF o papel de más de 250 euros; la factura debe ser electrónica (§ 27, apdo. 38 UStG). Solicite una factura electrónica.',
        'basis_issue_date' => 'Sin fecha de prestación, aquí cuenta la fecha de la factura.',
    ],
    'state' => [
        'none' => 'Todavía no hay lista de comprobación para esta factura recibida.',
        'pending' => 'Se están comprobando los datos obligatorios …',
        'no_text' => 'No se encontró texto legible en el documento.',
        'failed' => 'No se pudo leer el texto del documento.',
        'too_large' => 'El archivo supera el límite del reconocimiento de texto.',
        'too_many_pages' => 'El PDF no tiene capa de texto y tiene más páginas de las que lee el reconocimiento de texto.',
        'unsupported' => 'No se puede leer texto de este formato de archivo.',
    ],
    'flash' => [
        'queued' => 'Se están comprobando los datos obligatorios; el resultado aparecerá en breve.',
        'not_applicable' => 'La lista de comprobación solo se aplica a facturas en PDF o imagen.',
    ],
];
