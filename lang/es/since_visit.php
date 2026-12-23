<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : since_visit.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// „Neu seit letztem Öffnen“ (Feature 213, MVP-2055).
return [
    'title' => 'Novedades desde su última visita',
    'basis' => [
        'visit' => 'Novedades desde su última visita el :date',
        'order' => 'Novedades desde la finalización del último pedido el :date',
        'default' => 'Novedades de los últimos :days días',
        'days' => 'Novedades de los últimos :days días',
    ],
    'choice' => [
        'label' => 'Período',
        'visit' => 'Desde la última visita',
        'days' => ':days días',
    ],
    'empty' => 'No hay novedades desde entonces.',
    'more' => 'y :count más',
    'own_hidden' => 'Sus propias entradas están ocultas.',
    'group' => [
        'orders' => 'Pedidos',
        'mails' => 'Correos asignados',
        'notes' => 'Notas de comunicación',
        'documents' => 'Documentos',
        'portal' => 'Portal de clientes',
        'activity' => 'Cambios',
    ],
    'order' => [
        'created' => 'Nuevo pedido: :order',
        'completed' => 'Finalizado: :order',
    ],
    'portal_reply' => 'Respuesta en el portal de clientes a :intake',
];
