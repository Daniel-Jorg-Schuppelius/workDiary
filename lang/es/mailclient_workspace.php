<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_workspace.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'title' => 'Espacio de trabajo',
    'back' => 'Volver al correo',

    'area' => [
        'mail' => 'Correo',
        'today' => 'Hoy',
        'calendar' => 'Calendario',
        'contacts' => 'Contactos',
        'tasks' => 'Cola de trabajo',
        'notes' => 'Notas',
    ],

    'action' => [
        'open' => 'Cita, tarea, nota …',
    ],

    'dialog' => [
        'title' => 'Seguir trabajando con este correo',
        'intro' => 'Cree una cita, una tarea, una nota o un contacto en las áreas existentes. Usted permanece en este correo. Del correo solo se copia lo que usted elija expresamente; lo que introduzca lo ven las personas que ven esa área.',
        'empty' => 'Le faltan permisos o módulos para citas, tareas, notas y contactos.',
        'open' => 'Abrir :area',
        'close' => 'Cerrar',
    ],

    'section' => [
        'event' => [
            'title' => 'Cita',
            'hint' => 'Las citas son eventos de la organización: los responsables y los participantes las ven, y la lista de eventos las muestra a todos. Las citas privadas aún no están disponibles.',
        ],
        'task' => [
            'title' => 'Tarea',
            'hint' => 'La tarea pertenece a un proyecto: quien ve el proyecto ve la tarea, pero no el correo. Aparece con su fecha de vencimiento en la lista de trabajo de la persona responsable.',
        ],
        'note' => [
            'title' => 'Nota',
            'hint' => 'El seguimiento es una nota privada: solo usted la ve, ni siquiera la administración, y la lista de trabajo se lo recuerda. Una nota para otras personas la crea de forma interna o en un cliente.',
        ],
        'contact' => [
            'title' => 'Contacto',
            'hint' => 'Los contactos son contactos comerciales de la organización. Aún no hay una libreta de direcciones personal.',
        ],
    ],

    'create' => [
        'appointment' => 'Crear una cita',
        'address_book_contact' => 'Guardar el remitente en la libreta de direcciones',
        'event' => 'Crear evento',
        'mail_task' => 'Crear tarea para este correo',
        'mail_note' => 'Crear seguimiento privado',
        'note' => 'Crear nota',
        'external_contact' => 'Crear contacto externo',
        'customer' => 'Crear cliente',
    ],
];
