<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_reading.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'body' => [
        'heading' => 'Mensaje',
        'show_text' => 'Solo texto',
        'show_html' => 'Mostrar con formato',
        'frame_title' => 'Contenido del mensaje, mostrado de forma aislada',
        'html_hint' => 'Las imágenes externas, los scripts y los formularios están bloqueados.',
        'html_omitted' => 'La versión con formato es demasiado grande; se muestra el texto.',
        'text_truncated' => 'El texto es muy largo y se ha acortado.',
        'empty' => 'Este mensaje no contiene texto.',
        'unavailable' => 'No se pudo cargar el texto.',
        'gone' => 'El mensaje ya no aparece en el buzón.',
    ],
    'failure' => [
        'account_inactive' => 'El buzón está en pausa, desconectado o requiere un nuevo inicio de sesión; el contenido nuevo se cargará solo después.',
    ],
    'attachments' => [
        'heading' => 'Adjuntos',
        'inline' => 'incrustado',
        'type' => 'Archivo :type',
        'no_type' => 'Archivo sin extensión',
        'size_unknown' => 'Tamaño desconocido',
        'misleading' => 'Nombre engañoso: el archivo es de tipo :type.',
        'unchecked' => 'Este tipo de archivo no se comprueba y solo se descarga como .bin.',
        'too_large' => 'El adjunto supera :max y no se cargará.',
        'open' => 'Ver',
        'download' => 'Descargar',
        'preview_heading' => 'Vista previa: :name',
        'preview_close' => 'Cerrar vista previa',
    ],
    'thread' => [
        'heading' => 'Mensajes relacionados',
        'hint' => 'Asociados por las referencias de respuesta de los mensajes, no por el asunto.',
    ],
    'flash' => [
        'download_failed' => 'No se pudo cargar el adjunto: :reason',
        'attachment_gone' => 'El proveedor no encontró el adjunto. El mensaje se vuelve a cargar.',
    ],
];
