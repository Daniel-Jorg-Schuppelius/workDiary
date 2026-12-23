<?php
/*
 * Created on   : Thu Aug 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : circular.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

return [
    'title' => 'Circulares',
    'subtitle' => 'Comunicaciones comerciales a un grupo filtrado de clientes',
    'empty' => 'Todavía no se ha creado ninguna circular.',
    'empty_recipients' => 'No hay destinatarios registrados.',
    'created' => 'Circular creada.',
    'sent' => 'Envío iniciado — se ejecuta en segundo plano; el estado aparece por destinatario en la lista de comprobantes.',
    'already_sent' => 'Esta circular ya se ha enviado.',
    'no_recipients' => 'El filtro seleccionado no coincide con ningún cliente.',
    'mandatory_short' => 'Comunicación obligatoria',
    'portal_short' => 'Visible en el portal',
    'no_email' => 'sin dirección de correo',
    'confirm_send' => '¿Enviar ahora la circular a :count destinatarios?',
    'body_hint' => 'Marcadores: :firma, :kunde, :ansprechpartner',
    'attachment_hint' => 'Opcional: un archivo que se adjunta a cada correo.',
    'template' => [
        'heading' => 'Plantillas',
        'save' => 'Guardar como plantilla',
        'saved' => 'Plantilla guardada.',
        'use' => 'Crear desde la plantilla',
        'based_on' => 'Basado en la plantilla «:subject».',
        'attachments' => 'Se toman de la plantilla: :names',
        'not_sendable' => 'Una plantilla no se envía: cree una circular a partir de ella.',
    ],
    'mandatory_hint' => 'Las comunicaciones obligatorias también llegan a clientes que rechazaron los envíos masivos — solo para información exigida legalmente.',
    'portal_hint' => 'La comunicación aparece además en el portal de clientes.',

    'audience' => [
        'heading' => 'Destinatarios (:count)',
    ],

    'approved' => 'Circular aprobada.',
    'approved_by' => 'Aprobada por :name',
    'approval_pending' => 'Aprobación pendiente',

    'error' => [
        'approval_missing' => 'El envío requiere la aprobación de una segunda persona.',
        'approval_self' => 'Quien creó la circular no puede aprobarla por sí mismo.',
    ],

    'action' => [
        'approve' => 'Aprobar',
        'create' => 'Crear circular',
        'save_draft' => 'Guardar como borrador',
        'send' => 'Enviar',
        'show' => 'Ver',
    ],

    'column' => [
        'subject' => 'Asunto',
        'status' => 'Estado',
        'recipients' => 'Destinatarios',
        'skipped' => 'No alcanzados',
        'sent_at' => 'Enviada el',
        'customer' => 'Cliente',
        'email' => 'Correo electrónico',
    ],

    'field' => [
        'attachment' => 'Adjunto',
        'body' => 'Texto',
        'is_mandatory' => 'Comunicación obligatoria',
        'portal_notice' => 'Mostrar en el portal de clientes',
    ],

    'filter' => [
        'search' => 'Búsqueda',
        'city' => 'Ciudad',
        'zip_prefix' => 'El código postal empieza por',
        'zip_hint' => 'p. ej. 30 para la zona de Hannover',
        'with_active_projects' => 'solo clientes con un proyecto activo',
    ],

    'status' => [
        'draft' => 'Borrador',
        'sending' => 'enviando',
        'sent' => 'enviada',
    ],

    'recipient_status' => [
        'pending' => 'pendiente',
        'sent' => 'entregada',
        'skipped' => 'omitido',
        'failed' => 'fallido',
    ],

    'reason' => [
        'no_email' => 'sin dirección de correo registrada',
    ],

    // Phase 206: benannte Verteiler, Bereich und formatierter Text (Feature 119, MVP-2068).
    'list' => [
        'heading' => 'Listas de distribución',
        'field' => 'Lista de distribución',
        'none' => 'sin lista de distribución (filtros abajo)',
        'hint' => 'Una lista de distribución aporta filtros, clientes añadidos y excluidos y el área; la circular la adopta al guardarse.',
        'name' => 'Nombre',
        'included' => 'Incluir además',
        'included_hint' => 'Clientes que pertenecen a la lista independientemente de los filtros. Sin filtros forman ellos solos el círculo.',
        'excluded' => 'Excluir',
        'excluded_hint' => 'Estos clientes nunca reciben circulares a través de esta lista.',
        'count' => ':count destinatarios',
        'new' => 'Nueva lista de distribución',
        'edit' => 'Editar lista de distribución',
        'delete' => 'Eliminar lista de distribución',
        'delete_confirm' => '¿Eliminar la lista de distribución? Las circulares ya creadas conservan sus destinatarios.',
        'saved' => 'Lista de distribución guardada.',
        'deleted' => 'Lista de distribución eliminada.',
        'empty' => 'Todavía no se ha creado ninguna lista de distribución.',
        'from' => 'Lista de distribución: :name',
    ],
    'area' => [
        'field' => 'Destinatario por cliente',
        'main' => 'Contacto principal',
        'hint' => 'Con un área, el correo lo recibe la persona de contacto responsable; sin ella, el contacto principal.',
        'shown' => 'Área: :area',
    ],
    'body_html_hint' => 'Negrita, cursiva, listas y enlaces. Marcadores: :firma, :kunde, :ansprechpartner',
    'insert' => [
        'company' => 'Empresa',
        'customer' => 'Cliente',
        'contact' => 'Persona de contacto',
    ],
];
