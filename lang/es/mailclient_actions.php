<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_actions.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'action' => [
        'read' => 'Marcar como leído',
        'unread' => 'Marcar como no leído',
        'flag' => 'Marcar',
        'unflag' => 'Quitar marca',
        'archive' => 'Archivar',
        'trash' => 'Mover a la papelera',
        'move' => 'Mover …',
    ],
    'bulk' => [
        'selected' => ':n mensajes seleccionados',
    ],
    'done' => [
        'read' => '{1} El mensaje está marcado como leído.|[2,*] :count mensajes están marcados como leídos.',
        'unread' => '{1} El mensaje está marcado como no leído.|[2,*] :count mensajes están marcados como no leídos.',
        'flag' => '{1} El mensaje está marcado.|[2,*] :count mensajes están marcados.',
        'unflag' => '{1} La marca está quitada.|[2,*] La marca está quitada de :count mensajes.',
        'archive' => '{1} El mensaje está archivado.|[2,*] :count mensajes están archivados.',
        'trash' => '{1} El mensaje está en la papelera.|[2,*] :count mensajes están en la papelera.',
        'move' => '{1} El mensaje está movido.|[2,*] :count mensajes están movidos.',
    ],
    'awaiting_sync' => '{1} Aparecerá en la carpeta de destino tras la próxima recepción; la recepción está iniciada.|[2,*] :count de ellos aparecerán en la carpeta de destino tras la próxima recepción; la recepción está iniciada.',
    'stale' => '{1} Un mensaje se ha movido o eliminado entretanto. La vista no estaba actualizada; no se ha cambiado nada en este mensaje.|[2,*] :count mensajes se han movido o eliminado entretanto. La vista no estaba actualizada; no se ha cambiado nada en estos mensajes.',
    'gone' => '{1} Un mensaje ya no existe en el proveedor; se ha quitado de la lista.|[2,*] :count mensajes ya no existen en el proveedor; se han quitado de la lista.',
    'not_applied' => '{1} El cambio aún no está aplicado: :reason|[2,*] Para :count mensajes el cambio aún no está aplicado: :reason',
    'reason' => [
        'unsupported_move' => 'El servidor de correo no puede mover mensajes de forma segura (falta MOVE o UIDPLUS). No se ha movido ni eliminado nada.',
        'unsupported_flags' => 'El servidor de correo no conserva esta marca de forma permanente.',
        'unsupported' => 'El servidor de correo no admite esta acción.',
        'no_folder_archive' => 'No se conoce ninguna carpeta de archivo para este buzón.',
        'no_folder_trash' => 'No se conoce ninguna papelera para este buzón.',
        'no_folder_target' => 'La carpeta de destino ya no existe en este buzón.',
        'inactive' => 'El buzón no está activo. Revíselo en la gestión de buzones.',
        'provider_unavailable' => 'El proveedor de este buzón no está activado para su organización.',
        'forbidden' => 'Sus derechos sobre este buzón ya no son suficientes para ello.',
        'unknown' => 'El servidor de correo no ha ejecutado la acción.',
    ],
    'notice' => [
        'inactive' => 'Las acciones volverán a ser posibles cuando el buzón esté activo.',
        'provider_unavailable' => 'Las acciones no son posibles porque el proveedor de este buzón no está activado para su organización.',
        'move_unsupported' => 'Mover, archivar y la papelera no son posibles porque el servidor de correo no ha confirmado un movimiento seguro.',
    ],
    'dialog' => [
        'title' => '{1} Mover mensaje|[2,*] Mover :count mensajes',
        'target' => 'Carpeta de destino',
        'hint' => 'El mensaje se mueve en el proveedor. Se conserva y puede volver a moverse.',
        'submit' => 'Mover',
        'no_targets' => 'En este buzón no hay ninguna otra carpeta.',
    ],
    'error' => [
        'target' => 'Elija una carpeta de este buzón.',
    ],
];
