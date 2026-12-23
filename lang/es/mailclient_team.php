<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_team.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'someone' => 'Alguien',
    'nobody' => 'Nadie',

    'members' => [
        'title' => 'Miembros',
        'back' => 'Volver a los buzones',
        'hint' => 'Los derechos solo valen para este buzón. Editar y enviar requieren lectura; gestionar permite administrar los miembros y la conexión. Un derecho retirado surte efecto de inmediato, también en los borradores abiertos.',
        'column' => [
            'person' => 'Persona',
            'actions' => 'Acciones',
        ],
        'granted' => 'concedido',
        'not_granted' => 'no concedido',
        'badge' => [
            'you' => 'Usted',
            'deactivated' => 'Desactivado',
            'without_module' => 'Sin cliente de correo',
            'without_module_hint' => 'Esta persona no tiene el derecho de usar el cliente de correo. Verá el buzón en cuanto su rol se lo conceda.',
            'grant_holder' => 'Mantiene el inicio de sesión',
            'grant_holder_hint' => 'workDiary consulta este buzón mediante el inicio de sesión de esta persona. Si se la retira, alguien debe volver a conectar el buzón.',
            'delegate_until' => 'Suplencia hasta el :date',
            'delegate_expired' => 'Suplencia vencida',
        ],
        'action' => [
            'add' => 'Añadir miembro',
            'open' => 'Miembros',
            'edit' => 'Cambiar los derechos de :name',
            'remove' => 'Retirar a :name',
            'remove_short' => 'Retirar',
        ],
        'confirm' => [
            'remove' => '¿Retirar a :name de este buzón? La lectura, el envío y los borradores abiertos terminan de inmediato; las asignaciones se liberan.',
            'remove_grant_holder' => '¿Retirar a :name de este buzón? El buzón está conectado mediante esta persona: la consulta se detiene hasta que alguien lo vuelva a conectar. Las asignaciones se liberan.',
        ],
    ],

    'dialog' => [
        'title_add' => 'Añadir miembro',
        'title_edit' => 'Cambiar derechos',
        'add' => 'Añadir',
        'save' => 'Guardar',
        'no_candidates' => 'Todas las personas activas de su organización ya son miembros.',
        'group_person' => 'Persona',
        'group_rights' => 'Derechos',
        'rights_hint' => 'Al menos un derecho. Editar y enviar solo junto con lectura.',
    ],

    'field' => [
        'user' => 'Persona',
        'assignee' => 'Responsable',
    ],

    'list' => [
        'column' => 'Responsable',
    ],

    'panel' => [
        'title' => 'Gestión en equipo',
        'assignee' => 'Responsable',
        'assigned_by' => 'asignado por :name el :at',
        'status' => 'Estado',
        'done_by' => 'resuelto por :name el :at',
        'last_reply' => 'Última respuesta',
        'last_reply_value' => ':name el :at',
        'action' => [
            'take' => 'Hacerse cargo',
            'assign' => 'Asignar',
            'done' => 'Resuelto',
            'reopen' => 'Reabrir',
        ],
    ],

    'assign' => [
        'title' => 'Asignar correo',
        'group' => 'Responsabilidad',
        'hint' => 'Se ofrecen los miembros con derecho de lectura. «Nadie» libera la asignación.',
        'submit' => 'Asignar',
    ],

    'flash' => [
        'added' => 'Se ha añadido a :name.',
        'updated' => 'Se han cambiado los derechos de :name.',
        'removed' => 'Se ha retirado a :name.',
        'assigned' => 'El correo está ahora asignado a :name.',
        'unassigned' => 'Se ha liberado la asignación.',
        'status_done' => 'El correo está marcado como resuelto.',
        'status_open' => 'El correo vuelve a estar abierto.',
        'message_gone' => 'El correo ya no está en el buzón. Se ha movido o eliminado.',
    ],

    'error' => [
        'user' => 'Seleccione una persona activa de su organización.',
        'already_member' => ':name ya es miembro.',
        'personal' => 'Un buzón personal solo tiene a su titular.',
        'no_rights' => 'Seleccione al menos un derecho.',
        'read_required' => 'Editar y enviar requieren el derecho de lectura.',
        'last_manager' => 'El buzón necesita al menos una persona que lo gestione.',
        'delegate_manage' => 'Una suplencia nunca gestiona. Finalice la suplencia y añada a la persona sin límite de tiempo.',
        'manage_forbidden' => 'Solo quien gestiona el buzón puede administrar sus miembros.',
        'edit_forbidden' => 'No tiene derecho a editar este correo.',
        'assignee' => 'Un correo solo puede asignarse a miembros con derecho de lectura.',
        'stale_assignee' => 'Mientras tanto, el responsable es :name. Compruebe la asignación e inténtelo de nuevo.',
        'invalid_transition' => 'Este cambio de estado no es posible.',
    ],

    'conflict' => [
        'replied' => [
            'label' => 'Respuesta del equipo',
            'text' => ':name ya respondió el :at.',
        ],
        'replied_elsewhere' => [
            'label' => 'Respuesta desde otro programa',
            'text' => '{1} El :at se respondió desde el buzón, por ejemplo con otro programa de correo.|[2,*] Desde el buzón se respondió :count veces, la última el :at.',
        ],
        'new_message' => [
            'label' => 'Mensaje nuevo en la conversación',
            'text' => '{1} El :at llegó un mensaje nuevo a la conversación.|[2,*] Llegaron :count mensajes nuevos a la conversación, el último el :at.',
        ],
        'reassigned' => [
            'label' => 'Nueva asignación',
            'text' => 'El :at el correo se asignó a :name.',
        ],
        'completed' => [
            'label' => 'Resuelto',
            'text' => ':name marcó el correo como resuelto el :at.',
        ],
    ],

    'send_notice' => [
        'title' => 'Algo ha cambiado desde que abrió el correo:',
        'confirm' => 'He visto los cambios y quiero enviar de todos modos.',
    ],

    'notification' => [
        'assigned_title' => 'Correo asignado',
        'assigned' => 'Se le ha asignado un correo en el buzón :account (por :name).',
    ],

    'work_queue' => [
        'label' => 'Correos asignados a mí',
        'item' => 'Correo asignado en :account',
        'assigned_by' => 'asignado por :name',
    ],
];
