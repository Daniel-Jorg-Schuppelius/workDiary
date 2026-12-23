<?php
/*
 * Created on   : Wed Jun 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : communication.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'title' => [
        'index' => 'Comunicación',
        'followups' => 'Acciones de seguimiento abiertas',
        'notes' => 'Notas',
        'note' => 'Nota',
    ],

    'field' => [

        'tags' => 'Etiquetas',
        'type' => 'Tipo',
        'direction' => 'Dirección',
        'occurred_at' => 'Fecha y hora',
        'subject' => 'Asunto',
        'body' => 'Contenido / desarrollo',
        'result' => 'Resultado / acuerdo',
        'next_action' => 'Acción de seguimiento',
        'next_action_due_at' => 'Fecha límite',
        'next_action_user' => 'Responsable',
        'visibility' => 'Visibilidad',
        'confidential' => 'Confidencial',
        'customer_visible' => 'Visible para el cliente',
        'participants' => 'Participantes',
        'participant_name' => 'Nombre',
        'participant_role' => 'Rol',
        'participant_party' => 'Parte',
        'creator' => 'Registrado por',
        'storage' => 'Ubicación',
        'customer' => 'Cliente',
        'actions' => 'Acciones',
        'direction_choose' => 'Seleccione',
        'private' => 'Solo para mí (privada)',
    ],

    'action' => [
        'create' => 'Registrar nota',
        'edit' => 'Editar',
        'save' => 'Guardar',
        'delete' => 'Eliminar',
        'publish' => 'Publicar para el cliente',
        'mark_confidential' => 'Marcar como confidencial',
        'unmark_confidential' => 'Quitar confidencialidad',
        'complete_followup' => 'Seguimiento completado',
        'add_participant' => 'Añadir participante',
        'remove_participant' => 'Quitar participante',
        'show' => 'Ver',
    ],

    'flash' => [
        'created' => 'La nota de comunicación se ha registrado.',
        'updated' => 'La nota de comunicación se ha actualizado.',
        'deleted' => 'La nota de comunicación se ha eliminado.',
        'published' => 'La nota se ha publicado para el cliente.',
        'confidential_set' => 'La nota se ha marcado como confidencial.',
        'confidential_unset' => 'Se ha quitado la confidencialidad.',
        'followup_completed' => 'La acción de seguimiento se ha marcado como completada.',
    ],

    'error' => [
        'internal_type_requires_internal_direction' => 'Las consultas internas deben usar la dirección «Interna».',
        'internal_direction_requires_internal_visibility' => 'La comunicación interna no puede ser visible para los clientes.',
        'confidential_requires_internal_visibility' => 'Las notas confidenciales deben permanecer internas.',
        'private_not_publishable' => 'Las notas privadas quedan con quien las escribió y no pueden publicarse.',
        'occurred_at_in_future' => 'La fecha no puede estar en el futuro.',
        'due_before_occurrence' => 'La fecha límite del seguimiento debe ser posterior a la fecha de la comunicación.',
        'unknown_type' => 'Tipo de comunicación desconocido.',
        'unknown_direction' => 'Dirección desconocida.',
        'confidential_not_publishable' => 'Las notas confidenciales no se pueden publicar para los clientes.',
        'internal_not_publishable' => 'La comunicación interna no se puede publicar para los clientes.',
        'no_followup' => 'Esta nota no tiene acción de seguimiento.',
        'organization_note_not_publishable' => 'Las notas internas de la organización no se pueden compartir con clientes.',
        'call_requires_external_direction' => 'En una llamada, indique si fue entrante o saliente.',
        'direction_required' => 'Elija una dirección.',
        'private_locked' => 'Una nota privada sigue siendo privada y una nota compartida no puede volverse privada después.',
        'private_confidential' => 'Una nota privada no puede marcarse como confidencial; de todos modos solo usted puede verla.',
        'private_assignee' => 'La acción de seguimiento de una nota privada solo puede asignarse a usted.',
    ],

    'badge' => [
        'confidential' => 'Confidencial',
        'followup_done' => 'Completado',
    ],

    'subtitle' => [
        'notes' => 'Tome notas rápidamente y encuéntrelas después, internas o de un cliente.',
    ],

    'storage' => [
        'all' => 'Todas las ubicaciones',
        'internal' => 'Interna',
        'customer' => 'Cliente',
    ],

    'filter' => [

        'all_tags' => 'Todas las etiquetas',
        'search' => 'Buscar',
        'search_placeholder' => 'Asunto o contenido …',
        'all_customers' => 'Todos los clientes',
        'all_types' => 'Todos los tipos',
        'open_followups' => 'Seguimientos abiertos',
    ],

    'hint' => [

        'tags' => 'Separe varias con comas, p. ej. mantenimiento, calefacción.',
        'customer_not_published' => 'La nota aparece en la ficha del cliente, pero no en el portal de clientes.',
        'private' => 'Nadie más ve la nota, ni siquiera la administración. Nunca se comparte.',
        'private_note' => 'Nota privada: visible solo para usted. Sigue siendo privada.',
    ],

    'section' => [
        'more' => 'Más detalles',
    ],

    'empty' => 'Aún no hay notas de comunicación.',
    'empty_filtered' => 'No se encontraron notas.',
    'confirm_delete' => '¿Eliminar realmente esta nota de comunicación?',
    'confirm_publish' => '¿Hacer realmente visible esta nota para el cliente?',
    'convert' => [
        'action' => 'Convertir en artículo de conocimiento',
        'error' => [
            'confidential' => 'Las notas confidenciales no se pueden convertir en artículo de conocimiento.',
        ],
        'flash' => [
            'created' => 'Artículo de conocimiento creado como borrador; remite a la nota.',
            'existing' => 'Esta nota ya se convirtió.',
        ],
    ],

    'mail' => [
        'section' => 'Correo electrónico',
        'from' => 'Remitente',
        'to' => 'Destinatarios',
        'cc' => 'CC',
        'received_at' => 'Recibido',
        'sent_at' => 'Enviado',
        'mailbox' => 'Buzón',
        'reply_to' => 'Dirección de respuesta',
        'inquiry' => 'Consulta sobre factura',
        'inquiry_number' => 'Consulta sobre la factura :number',
        'notification_title' => 'Correo de :sender sobre :customer',
        'notification_message' => ':subject — consulta sobre la factura :number',
    ],

    'reply' => [
        'title' => 'Responder al correo',
        'action' => 'Responder',
        'action_send' => 'Enviar',
        'recipients_legend' => 'Destinatarios',
        'recipients' => 'Para',
        'recipients_hint' => 'Separe varias direcciones con comas.',
        'cc' => 'CC',
        'body_legend' => 'Respuesta',
        'body' => 'Texto',
        'subject_prefix' => 'RE: ',
        'quote_header' => 'El :date, :sender escribió:',
        'quote_hint' => 'El mensaje original se cita debajo de su respuesta.',
        'reply_to_hint' => 'Las respuestas van a :address y vuelven a aparecer en la bandeja de correo.',
        'signature_legend' => 'Firma y pie',
        'signature_hint' => 'Se añade bajo su respuesta. La firma la gestiona en su perfil, el pie lo gestiona la organización en los ajustes.',
        'error' => [
            'recipients' => 'Indique al menos una dirección de correo válida.',
            'invalid_address' => 'Dirección de correo no válida: :address',
        ],
        'flash' => [
            'sent' => 'La respuesta se envió y se archivó como nota.',
            'failed' => 'No se pudo enviar la respuesta. Consulte el registro para más detalles.',
        ],
    ],

    'work_queue' => [
        'source' => 'Seguimientos de notas',
        'private' => 'Nota privada',
    ],

    'privacy' => [
        'authored' => 'Notas de comunicación propias (también privadas)',
        'involved' => 'Notas de otras personas en las que usted es responsable o participa',
        'private_mentions' => 'Notas privadas de otras personas en las que usted figura como participante',
    ],
];
