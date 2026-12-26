<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : handover.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

// Hoja de traspaso y «Mientras estaba fuera» (Feature 202, MVP-2056).
return [
    'title' => 'Hoja de traspaso',
    'subtitle' => ':represented a :deputy · :period',
    'open_end' => 'sin fin (vista previa hasta el :date)',
    'intro' => 'Estado actual: asuntos abiertos de la persona sustituida. Usted solo ve lo que puede abrir por sí mismo; la sustitución no otorga derechos adicionales.',
    'pdf' => 'Como PDF',
    'empty_section' => 'Nada pendiente.',
    'hidden' => '{1} :count entrada más no es visible para usted.|[2,*] :count entradas más no son visibles para usted.',
    'section' => [
        'open_orders' => 'Pedidos abiertos',
        'waiting_for_customer' => 'Esperando al cliente',
        'customer_deadlines' => 'Plazos de clientes en el periodo',
        'callbacks' => 'Solicitudes de devolución de llamada abiertas',
        'questions' => 'Preguntas abiertas',
    ],
    'column' => [
        'subject' => 'Asunto',
        'status' => 'Estado',
        'context' => 'Referencia',
        'due' => 'Vence',
    ],
    'note' => [
        'add' => 'Añadir nota de traspaso',
        'edit' => 'Editar nota de traspaso',
        'dialog_title' => 'Nota de traspaso',
        'label' => 'Nota de traspaso',
        'hint' => 'Lo que la sustitución debe saber sobre este asunto. Guardar vacío elimina la nota.',
        'by' => ':name, :date',
        'submit' => 'Guardar nota',
    ],
    'waiting' => [
        'answered' => 'El cliente ha respondido',
        'days' => '{0} desde hoy|{1} desde hace 1 día|[2,*] desde hace :count días',
        'missing' => 'Falta todavía: :items',
    ],
    'questions' => [
        'from' => 'de :name',
    ],
    'flash' => [
        'note_saved' => 'La nota de traspaso se ha guardado.',
        'note_removed' => 'La nota de traspaso se ha eliminado.',
    ],
    'action' => [
        'sheet' => 'Hoja de traspaso',
    ],
    'return' => [
        'title' => 'Mientras estaba fuera',
        'subtitle' => 'Sustituido por :deputy desde el :date',
        'intro' => 'Lo que ha ocurrido en sus pedidos desde el inicio de la sustitución, por asunto. Sus propios pasos están ocultos.',
        'empty' => 'En sus pedidos no ha ocurrido nada entretanto.',
        'banner' => 'Bienvenido de nuevo. :name le ha sustituido.',
        'banner_open' => 'Mientras estaba fuera',
        'dismiss' => 'Ocultar',
    ],
];
