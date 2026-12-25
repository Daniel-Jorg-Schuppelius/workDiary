<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : rich_text.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'toolbar' => 'Formato',
    'command' => [
        'bold' => 'Negrita',
        'italic' => 'Cursiva',
        'underline' => 'Subrayado',
        'bulletList' => 'Lista con viñetas',
        'orderedList' => 'Lista numerada',
        'link' => 'Insertar enlace',
        'unlink' => 'Quitar enlace',
        'undo' => 'Deshacer',
        'redo' => 'Rehacer',
    ],
    'insert' => 'Insertar marcador …',
    'link' => [
        'label' => 'Destino del enlace: dirección https o dirección de correo',
        'apply' => 'Aplicar',
        'cancel' => 'Cancelar',
        'invalid' => 'Solo se permiten direcciones https y direcciones de correo.',
    ],
    'error' => [
        'too_complex' => 'El texto contiene demasiados formatos o formatos anidados en exceso. Péguelo sin formato.',
    ],
    'loading' => 'Cargando el editor …',
];
