<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_followup.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'dialog' => [
        'title' => [
            'task' => 'Tarea para este correo',
            'note' => 'Seguimiento privado',
        ],
        'submit' => [
            'task' => 'Crear tarea',
            'note' => 'Crear seguimiento',
        ],
        'intro' => [
            'task' => 'La tarea se crea en el proyecto elegido y aparece con su fecha de vencimiento en la lista de trabajo de la persona responsable. Quien ve el proyecto ve la tarea, pero no el correo.',
            'note' => 'El seguimiento es una nota privada: solo usted la ve, ni siquiera la administración. La lista de trabajo se lo recuerda en el momento elegido.',
        ],
        'existing' => '{1} Este correo ya tiene un seguimiento vinculado.|[2,*] Este correo ya tiene :count seguimientos vinculados.',
        'what' => '¿Qué hay que hacer?',
        'release' => 'Copiar del correo',
        'release_hint' => [
            'task' => 'Sin marcar, el correo se queda en el buzón. Si marca la casilla, el asunto o el texto pasan a la tarea y los ve cualquiera que vea el proyecto.',
            'note' => 'Sin marcar, el correo se queda en el buzón. Si marca la casilla, el asunto o el texto pasan a su nota privada.',
        ],
    ],

    'field' => [
        'title' => [
            'task' => 'Título de la tarea',
            'note' => 'Seguimiento',
        ],
        'project' => 'Proyecto',
        'due_date' => 'Vence el',
        'priority' => 'Prioridad',
        'assignee' => 'Responsable',
        'next_action_due_at' => 'Recordarme el',
        'note' => 'Nota propia',
        'take_subject' => 'Usar el asunto del correo como título',
        'take_text' => 'Copiar el texto del correo',
        'flag' => 'Marcar el correo en el buzón',
    ],

    'hint' => [
        'title' => 'Formúlelo usted o use el asunto más abajo.',
        'project' => 'Solo proyectos que usted puede ver.',
        'assignee' => 'La persona debe estar asignada al proyecto; sin asignaciones, cualquier persona de la organización.',
        'note' => 'Visible solo para usted.',
        'take_text' => [
            'task' => 'El texto aparece después en la descripción de la tarea.',
            'note' => 'El texto aparece después en su nota.',
        ],
        'flag' => 'También marca el correo en el proveedor. Una marca por sí sola no crea ninguna tarea.',
    ],

    'error' => [
        'assignee' => 'La persona responsable no está asignada al proyecto.',
        'title_required' => 'Indique un título o use el asunto.',
        'text_unavailable' => 'El texto del correo no está disponible: :reason',
        'text_empty' => 'El correo no contiene texto.',
    ],

    'flash' => [
        'task_created' => 'La tarea se creó y se vinculó con el correo.',
        'note_created' => 'El seguimiento privado se creó y se vinculó con el correo.',
        'flag_failed' => 'No se pudo marcar el correo en el proveedor.',
    ],

    'panel' => [
        'title' => 'Seguimiento',
        'flagged_without' => 'El correo está marcado, pero aún no está vinculado a ninguna tarea ni seguimiento.',
        'due' => 'vence :date',
        'open_project' => 'Abrir proyecto',
        'open' => 'Abrir',
        'complete' => 'Hecho',
    ],
];
