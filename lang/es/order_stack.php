<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : order_stack.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Pila «Por asignar» (Feature 212, MVP-2052/2053).

return [
    'title' => 'Por asignar',
    'subtitle' => 'Pedidos abiertos sin responsable, ordenados por plazo, disponibilidad y recepción del último documento',
    'take' => 'Tomar el siguiente',
    'untitled' => 'Pedido sin título',

    'kpi' => [
        'total' => 'Por asignar',
        'ready' => 'Listos para empezar',
    ],

    'filter' => [
        'all_teams' => 'Todos los equipos',
        'all_types' => 'Todos los tipos de entrada',
        'team' => 'Equipo',
        'entry_type' => 'Tipo de entrada',
    ],

    'columns' => [
        'order' => 'Pedido',
        'deadline' => 'Plazo',
        'readiness' => 'Listo para empezar',
        'created' => 'Creado',
    ],

    'readiness_none' => 'Sin documentos',
    'empty_title' => 'Nada por asignar',
    'empty_message' => 'Todos los pedidos abiertos que usted puede tomar tienen un responsable.',

    'flash' => [
        'empty' => 'En la pila no hay ahora ningún pedido que usted pueda tomar.',
        'taken' => 'Ahora es usted responsable de «:title».',
        'given_back' => 'El pedido vuelve a estar en la pila.',
        'give_back_failed' => 'Este pedido no puede volver a la pila.',
    ],

    'give_back' => [
        'action' => 'Devolver a la pila',
        'title' => 'Devolver a la pila',
        'reason' => 'Motivo',
        'reason_hint' => 'El motivo aparece en el historial del pedido.',
        'submit' => 'Devolver',
    ],

    'settings' => [
        'title' => 'Pila «Por asignar»',
        'enabled' => 'Activar la pila',
        'enabled_hint' => 'Los pedidos abiertos sin responsable van a la pila; con «Tomar el siguiente» una persona asume el siguiente. Desactivada, la distribución sigue como está.',
        'teams' => 'Equipos por tipo de entrada',
        'teams_hint' => 'Sin equipo puede tomar cualquier persona con el permiso; con equipos, solo sus miembros.',
        'no_teams' => 'Todavía no hay equipos: puede tomar cualquier persona con el permiso.',
        'saved' => 'Configuración de la pila guardada.',
        'open' => 'Configurar la pila',
    ],

    'work_queue' => [
        'label' => 'Por asignar',
        'title' => '{1} :count pedido por asignar|[2,*] :count pedidos por asignar',
        'detail' => '{0} ninguno listo para empezar|{1} :count listo para empezar|[2,*] :count listos para empezar',
    ],

    'widget' => [
        'title' => 'Por asignar',
        'description' => 'Pedidos abiertos sin responsable en la pila y cuántos están listos para empezar.',
        'open' => 'Ir a la pila',
    ],
];
