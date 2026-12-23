<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_compose.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'title' => 'Borradores',
    'subtitle' => 'Mensajes empezados. Solo usted ve sus borradores.',
    'back' => 'Correo',
    'no_subject' => '(sin asunto)',
    'no_recipients' => 'Todavía sin destinatario',
    'prefix' => [
        'reply' => 'RE: ',
        'forward' => 'RV: ',
    ],
    'quote' => [
        'reply_header' => 'El :date, :sender escribió:',
        'forward_header' => '-------- Mensaje reenviado --------',
        'subject' => 'Asunto',
        'date' => 'Fecha',
        'from' => 'De',
        'to' => 'Para',
        'cc' => 'CC',
    ],
    'action' => [
        'compose' => 'Mensaje nuevo',
        'drafts' => 'Borradores',
        'all_drafts' => 'Todos los borradores',
        'reply' => 'Responder',
        'reply_all' => 'Responder a todos',
        'forward' => 'Reenviar',
        'edit' => 'Editar',
        'delete' => 'Eliminar',
    ],
    'dialog' => [
        'group_options' => 'Opciones de envío',
        'priority' => 'Prioridad',
        'scheduled_at' => 'Enviar más tarde',
        'scheduled_hint' => 'Déjelo vacío para enviar enseguida. Hasta la entrega puede cancelar el envío en la bandeja de salida.',
        'read_receipt' => 'Solicitar confirmación de lectura',
        'read_receipt_hint' => 'El destinatario decide si envía la confirmación; no todos los programas la admiten.',
        'template' => 'Plantilla',
        'template_none' => 'Elija una plantilla …',
        'template_apply' => 'Insertar',
        'template_manage' => 'Gestionar plantillas',
        'title_new' => 'Mensaje nuevo',
        'title_reply' => 'Responder',
        'title_reply_all' => 'Responder a todos',
        'title_forward' => 'Reenviar',
        'title_edit' => 'Editar borrador',
        'group_recipients' => 'Remitente y destinatarios',
        'group_message' => 'Mensaje',
        'group_attachments' => 'Adjuntos',
        'account' => 'Buzón',
        'from' => 'De',
        'to' => 'Para',
        'cc' => 'CC',
        'bcc' => 'CCO',
        'subject' => 'Asunto',
        'body' => 'Texto',
        'addresses_hint' => 'Separe varias direcciones con comas.',
        'bcc_hint' => 'Los destinatarios en CCO no ven a los demás destinatarios y nunca se incluyen en las respuestas.',
        'attachments_add' => 'Adjuntar archivos',
        'attachments_hint' => 'Hasta :max por archivo, :total en total.',
        'source_attachments' => 'Incluir los adjuntos del mensaje',
        'from_source' => 'del mensaje',
        'remove_attachment' => 'Quitar :name',
        'appendix' => 'Se añade debajo de su texto al enviar',
        'appendix_hint' => 'La firma, el pie de página de la organización y la cita se añaden al enviar.',
        'private_hint' => 'Solo usted ve este borrador, también en un buzón compartido.',
        'save' => 'Guardar borrador',
        'delete' => 'Eliminar borrador',
    ],
    'status' => [
        'template_applied' => 'Plantilla insertada.',
        'idle' => 'Se guarda automáticamente mientras escribe.',
        'saving' => 'Guardando …',
        'saved' => 'Guardado a las :time.',
        'failed' => 'No se pudo guardar. Sus datos permanecen en el diálogo; se conserva la última versión guardada.',
        'invalid' => 'No guardado: :error',
    ],
    'conflict' => [
        'message' => 'Este borrador se ha guardado en otro lugar entretanto, por ejemplo en una segunda pestaña. Sus cambios aquí no se han guardado.',
        'reload' => 'Cargar la versión más reciente',
    ],
    'error' => [
        'address_invalid' => '«:address» no es una dirección de correo válida.',
        'header_injection' => 'Aquí no se permiten saltos de línea ni caracteres de control.',
        'too_many_recipients' => 'Un mensaje puede tener como máximo :max destinatarios.',
        'attachment_too_large' => 'Un adjunto puede ocupar como máximo :size.',
        'attachments_total' => 'Todos los adjuntos juntos pueden ocupar como máximo :size.',
        'too_many_attachments' => 'Un mensaje puede tener como máximo :max adjuntos.',
        'account_invalid' => 'No puede redactar mensajes en este buzón.',
    ],
    'confirm' => [
        'delete' => '¿Eliminar este borrador con todos los adjuntos subidos?',
    ],
    'flash' => [
        'saved' => 'Borrador guardado.',
        'deleted' => 'Borrador eliminado.',
        'attachment_removed' => 'Adjunto quitado.',
    ],
    'open' => [
        'title' => 'Borradores abiertos',
        'saved' => 'guardado :time',
    ],
    'column' => [
        'subject' => 'Asunto',
        'recipients' => 'Para',
        'account' => 'Buzón',
        'mode' => 'Tipo',
        'saved' => 'Guardado',
        'attachments' => 'Adjuntos',
    ],
    'empty' => [
        'title' => 'Sin borradores',
        'message' => 'Los mensajes empezados aparecen aquí en cuanto se guardan.',
    ],
];
