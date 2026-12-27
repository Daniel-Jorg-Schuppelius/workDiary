<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_invitations.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'untitled' => 'Reunión',

    'response' => [
        'accepted' => 'Aceptada',
        'tentative' => 'Aceptada provisionalmente',
        'declined' => 'Rechazada',
    ],

    'state' => [
        'new' => 'Aún no ha respondido a esta invitación.',
        'current' => 'Ha respondido a esta invitación. Puede cambiar su respuesta.',
        'update' => 'El organizador ha modificado la reunión. Con su respuesta traslada la nueva versión a su calendario.',
        'stale' => 'Esta invitación está desactualizada: su calendario ya contiene una versión más reciente. No modifica nada.',
        'cancel' => 'El organizador ha cancelado la reunión.',
        'cancelled' => 'La cancelación se ha aplicado, o la reunión no figura en su calendario.',
        'cancel_unknown' => 'Cancelación de una reunión a la que no ha respondido aquí. En su calendario no cambia nada.',
        'cancel_stale' => 'Esta cancelación es anterior a la versión de su calendario. No modifica nada.',
        'unverified' => 'El remitente no es el organizador cuya invitación respondió. Este correo no modifica su cita.',
        'reply' => 'Respuesta a una invitación.',
        'unsupported' => 'El correo contiene datos de calendario a los que no se puede responder aquí.',
    ],

    'partstat' => [
        'needs_action' => 'pendiente',
        'accepted' => 'aceptada',
        'tentative' => 'provisional',
        'declined' => 'rechazada',
        'delegated' => 'delegada',
    ],

    'panel' => [
        'title' => 'Invitación',
        'method' => [
            'request' => 'Invitación',
            'cancel' => 'Cancelación',
            'reply' => 'Respuesta',
            'other' => 'Datos de calendario',
        ],
        'when' => 'Hora',
        'all_day' => 'todo el día',
        'series' => 'Serie',
        'instance' => 'Cita individual de la serie del :date',
        'unreadable_rule' => 'El calendario no puede representar la repetición de esta invitación y solo incorpora la primera cita.',
        'additional_dates' => 'La invitación indica además estas fechas. El calendario no las incorpora; introdúzcalas manualmente:',
        'organizer' => 'Organizador',
        'sender_mismatch' => 'El remitente :sender no es el organizador indicado. El dato no está verificado.',
        'location' => 'Lugar',
        'online' => 'Reunión en línea',
        'join' => 'Unirse',
        'provider' => [
            'teams' => 'Microsoft Teams',
            'zoom' => 'Zoom',
            'google_meet' => 'Google Meet',
            'webex' => 'Webex',
            'jitsi' => 'Jitsi',
            'goto' => 'GoTo Meeting',
        ],
        'required' => 'Participantes',
        'optional' => 'Opcionales',
        'more' => 'y :count más',
        'rooms' => 'Salas',
        'room_busy' => '{1} ocupada por otra cita|[2,*] ocupada por :count citas más',
        'room_free' => 'libre',
        'room_external' => 'no gestionada en workDiary',
        'own_conflicts' => 'Se solapa con sus citas',
        'answered' => 'Su respuesta: :response',
        'open_event' => 'Abrir en el calendario',
        'availability' => 'Disponibilidad de los invitados de su organización',
        'reply_from' => 'Respuesta de :name',
        'block' => [
            'led_elsewhere' => 'Su calendario se gestiona en otro sistema. La respuesta se envía; el sistema de referencia registra la cita.',
            'no_permission' => 'No tiene permiso para crear citas propias. La respuesta se envía; su calendario no cambia.',
        ],
    ],

    'action' => [
        'accepted' => 'Aceptar',
        'tentative' => 'Provisional',
        'declined' => 'Rechazar',
        'cancel' => 'Aplicar cancelación',
    ],

    'confirm' => [
        'cancel' => '¿Marcar la cita de su calendario como cancelada?',
    ],

    'dialog' => [
        'title' => [
            'accepted' => 'Aceptar invitación',
            'tentative' => 'Aceptar provisionalmente',
            'declined' => 'Rechazar invitación',
        ],
        'submit' => [
            'accepted' => 'Aceptar',
            'tentative' => 'Aceptar provisionalmente',
            'declined' => 'Rechazar',
        ],
        'effect' => [
            'create' => 'La reunión se añade a su calendario como cita privada.',
            'update' => 'Su cita se actualiza a la nueva versión del organizador.',
            'answer' => 'Su cita se mantiene; solo cambia su respuesta.',
            'remove' => 'La cita se elimina de su calendario.',
            'none' => 'En su calendario no cambia nada.',
            'instance' => 'Solo afecta a esta cita individual de la serie.',
        ],
        'reply' => 'Respuesta al organizador',
        'reply_hint' => 'La respuesta se envía a :address y lleva su aceptación o rechazo como respuesta de calendario.',
        'no_accounts' => 'No tiene permiso para enviar desde ningún buzón. No se envía ninguna respuesta.',
        'own_conflicts' => 'Su calendario ya tiene citas a la misma hora.',
    ],

    'field' => [
        'send_reply' => 'Enviar respuesta',
        'reply_account' => 'Enviar desde',
    ],

    'hint' => [
        'reply_account' => 'Solo buzones desde los que puede enviar y crear borradores.',
        'send_reply' => 'Sin respuesta, el organizador no se entera de su decisión.',
    ],

    'error' => [
        'reply_account' => 'No puede responder desde este buzón.',
    ],

    'flash' => [
        'accepted' => 'La invitación se ha aceptado.',
        'tentative' => 'La invitación se ha aceptado provisionalmente.',
        'declined' => 'La invitación se ha rechazado.',
        'cancelled' => 'La cancelación se ha trasladado a su calendario.',
        'not_applicable' => 'No aplicado: :reason',
    ],

    'notice' => [
        'series_head' => 'La primera cita de una serie representa toda la serie. Se mantiene sin cambios; compruébela en el calendario.',
    ],

    'reply' => [
        'subject' => [
            'accepted' => 'Aceptada: :title',
            'tentative' => 'Aceptada provisionalmente: :title',
            'declined' => 'Rechazada: :title',
        ],
        'body' => [
            'accepted' => ':name ha aceptado la invitación «:title».',
            'tentative' => ':name ha aceptado provisionalmente la invitación «:title».',
            'declined' => ':name ha rechazado la invitación «:title».',
        ],
        'sent' => 'La respuesta al organizador se ha enviado.',
        'queued' => 'La respuesta al organizador se está enviando; la bandeja de salida muestra su estado.',
        'failed' => 'La respuesta al organizador no se ha enviado: :reason El borrador está en Borradores.',
    ],
];
