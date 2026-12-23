<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_filing.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'action' => [
        'open' => 'Archivar',
    ],

    'dialog' => [
        'title' => 'Archivar en el expediente',
        'submit' => 'Archivar',
        'existing' => 'Este mensaje ya está archivado aquí:',
        'body_failure' => 'El texto no se puede cargar en este momento; sin él no es posible archivar. :reason',
        'target_group' => 'Destino',
        'target_hint' => 'El mensaje se archiva en el destino más preciso: pedido antes que proyecto antes que cliente. Las sugerencias proceden del remitente y de los números de referencia; revíselas, por favor.',
        'customer_search' => 'Buscar cliente…',
        'suggested' => 'Sugerencias',
        'all_customers' => 'Todos los clientes',
        'order_hint' => 'Pedidos abiertos que usted puede ver.',
        'attachments_group' => 'Adjuntos',
        'attachments_hint' => 'Solo se archivan los adjuntos marcados.',
        'attachment_too_large' => 'Demasiado grande para archivar.',
        'attachment_unchecked' => 'Tipo de archivo no permitido.',
        'storage_hint' => 'En la gestión documental, los adjuntos pasan a ser documentos propios en el destino.',
        'storage' => [
            'note' => 'En la nota',
            'documents' => 'En la gestión documental',
        ],
        'visibility_title' => 'Quién lo verá',
        'visibility_body' => 'El mensaje se convierte en una nota en el destino. Puede leerla cualquier persona autorizada a ver las notas allí, incluso sin acceso a este buzón.',
        'visibility_scope' => 'Se archivan remitente, destinatarios, fecha, asunto, texto y los adjuntos marcados. CCO, el resto de la conversación y la gestión en equipo permanecen en el buzón; el buzón no se abre a nadie.',
        'confidential_hint' => 'Las notas confidenciales solo las ven usted y las personas con el permiso para notas confidenciales.',
    ],

    'field' => [
        'customer' => 'Cliente',
        'project' => 'Proyecto',
        'order' => 'Pedido',
        'storage_target' => 'Archivar adjuntos',
        'confidential' => 'Confidencial',
    ],

    'reason' => [
        'vat_id' => 'NIF-IVA',
        'accounting_number' => 'Número de cliente contable',
        'email' => 'Dirección de correo electrónico',
        'company_zip' => 'Empresa y código postal',
        'name' => 'Nombre',
    ],

    'error' => [
        'target_required' => 'Elija un cliente, un proyecto o un pedido.',
        'body_unavailable' => 'El texto del mensaje no se puede cargar en este momento.',
        'attachment_unavailable' => 'El adjunto «:name» no se puede cargar en este momento.',
        'attachment_rejected' => 'El tipo de archivo del adjunto «:name» no está permitido.',
        'attachment_too_large' => 'El adjunto «:name» es demasiado grande.',
        'total_too_large' => 'Los adjuntos marcados son demasiado grandes en conjunto. Elija menos, por favor.',
        'busy' => 'Este mensaje se está archivando ahora mismo. Inténtelo de nuevo en un momento.',
    ],

    'flash' => [
        'created' => 'Archivado en el expediente (:kind: :target).',
        'existing' => 'El mensaje ya estaba en el expediente (:kind: :target); no se ha creado nada dos veces.',
    ],

    'panel' => [
        'title' => 'Expediente',
        'filed_by' => 'Archivado por :name el :at',
        'someone' => 'Alguien',
        'open' => 'Abrir nota',
    ],

    'order_fallback' => 'Pedido sin título',
];
