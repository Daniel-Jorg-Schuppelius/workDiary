<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_templates.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'title' => 'Plantillas de correo',
    'subtitle' => 'Textos recurrentes con adjuntos para mensajes nuevos. Solo usted ve sus plantillas personales.',
    'back' => 'Borradores',
    'inactive' => 'Inactiva',
    'column' => [
        'name' => 'Nombre',
        'kind' => 'Tipo',
        'attachments' => 'Adjuntos',
        'actions' => 'Acciones',
    ],
    'kind' => [
        'personal' => 'Personal',
        'shared' => 'Compartida',
    ],
    'action' => [
        'create' => 'Nueva plantilla',
        'edit' => 'Editar :name',
        'delete' => 'Eliminar :name',
        'delete_short' => 'Eliminar',
        'remove_attachment_short' => 'Quitar',
    ],
    'confirm' => [
        'delete' => '¿Eliminar la plantilla «:name» con sus adjuntos? Los mensajes ya redactados no cambian.',
        'remove_attachment' => '¿Quitar el adjunto «:name» de la plantilla?',
    ],
    'dialog' => [
        'create_title' => 'Nueva plantilla de correo',
        'edit_title' => 'Editar plantilla de correo',
        'submit' => 'Guardar plantilla',
        'group' => 'Plantilla',
        'group_attachments' => 'Adjuntos',
        'placeholder_hint' => 'Los marcadores como {{customer_name}} se rellenan al insertar con los datos del primer destinatario, si es un cliente conocido.',
        'shared_hint' => 'Las plantillas compartidas están disponibles para toda su organización.',
        'shared_fixed' => 'Esta plantilla es compartida. Usted la gestiona porque puede administrar los bloques de texto.',
        'attachments_hint' => 'Como máximo :count archivos, de hasta :max cada uno. Al insertar, el borrador recibe una copia.',
        'attachments_add' => 'Añadir archivos',
        'remove_attachments' => 'Quitar adjuntos',
    ],
    'field' => [
        'name' => 'Nombre',
        'body' => 'Texto',
        'is_shared' => 'Compartir con toda la organización',
    ],
    'flash' => [
        'created' => 'Plantilla creada.',
        'updated' => 'Plantilla guardada.',
        'deleted' => 'Plantilla eliminada.',
        'attachment_removed' => 'Adjunto quitado.',
    ],
    'error' => [
        'attachment_missing' => 'El adjunto «:name» de la plantilla ya no existe. Quítelo de la plantilla o vuelva a subirlo.',
        'unknown' => 'Esta plantilla no existe o ya no existe.',
        'empty' => 'La plantilla necesita un texto.',
        'shared_forbidden' => 'Solo quien puede administrar los bloques de texto gestiona las plantillas compartidas.',
    ],
    'empty' => [
        'title' => 'Aún no hay plantillas de correo',
        'message' => 'Cree una plantilla personal para redactar más rápido los textos recurrentes.',
        'message_share' => 'Cree una plantilla personal o una compartida para su organización.',
    ],
];
