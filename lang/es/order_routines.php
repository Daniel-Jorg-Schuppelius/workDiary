<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : order_routines.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Rutinas: pedidos recurrentes sin proyecto (Feature 210, MVP-2048).

return [
    'title' => 'Rutinas',
    'subtitle' => 'Pedidos recurrentes sin proyecto: para un cliente fijo o para cada cliente de una selección',
    'new' => 'Nueva rutina',
    'edit' => 'Editar rutina',
    'save' => 'Guardar rutina',
    'empty' => 'Todavía no hay rutinas.',
    'empty_hint' => 'Una rutina crea pedidos en cada ciclo: para un cliente fijo o exactamente uno para cada cliente de una selección.',

    'columns' => [
        'name' => 'Rutina',
        'customers' => 'Clientes',
        'rhythm' => 'Ciclo',
        'next' => 'Próxima fecha',
        'assignee' => 'Responsable',
        'procedure' => 'Procedimiento',
        'status' => 'Estado',
    ],

    'status' => [
        'active' => 'Activa',
        'inactive' => 'Inactiva',
        'suggestion' => 'Sugerencia del perfil sectorial',
    ],

    'fixed_customer' => 'Cliente fijo: :name',
    'no_customer' => 'Sin cliente',
    'assignee_responsibility' => 'Responsable del cliente; si no, :name',
    'assignee_responsibility_stack' => 'Responsable del cliente; si no, pila',
    'assignee_stack' => 'Pila «Por asignar»',

    'actions' => [
        'preview' => '¿A quién afecta?',
        'run' => 'Generar ahora',
        'delete' => 'Eliminar rutina',
        'delete_confirm' => '¿Eliminar la rutina? Los pedidos ya creados se conservan.',
        'settings' => 'Configurar la pila',
    ],

    'flash' => [
        'created' => 'Rutina creada.',
        'updated' => 'Rutina guardada.',
        'deleted' => 'Rutina eliminada.',
        'run' => '{0} Ningún pedido nuevo.|{1} :count pedido creado.|[2,*] :count pedidos creados.',
    ],

    'form' => [
        'description' => 'Descripción',
        'defaults' => 'Pedido',
        'title_hint' => 'Marcadores: {date}, {iso_date}, {year}, {month}, {week}, {customer}',
        'title_placeholder' => 'Declaración de IVA {month}/{year} – {customer}',
        'assignee' => 'Responsable donde no haya responsable del cliente',
        'assignee_hint' => 'Con selección de clientes es competente el responsable del cliente. Si no hay ninguno, el pedido va a la pila «Por asignar».',
        'procedure' => 'Procedimiento a partir de plantilla',
        'procedure_hint' => 'Inicia un procedimiento en el pedido al crearlo.',
    ],

    'selection' => [
        'legend' => 'Clientes',
        'kind' => 'Selección de clientes',
        'kind_none' => 'Sin selección (cliente fijo o sin cliente)',
        'kind_hint' => 'Con selección de clientes se crea exactamente un pedido por cliente y periodo. Los clientes archivados nunca cuentan.',
        'customer' => 'Cliente fijo (sin selección)',
        'filter' => 'Filtro de clientes guardado',
        'filter_all' => 'Todos los clientes activos',
        'filter_hint' => 'El filtro se copia al guardar; los cambios posteriores en su filtro no tienen efecto.',
        'trait' => 'Característica',
        'trait_none' => 'No hay ningún conjunto de reglas con características seleccionables activado.',
        'service' => 'Servicio',
        'service_none' => 'Todavía no hay servicios en el plan de servicios.',
        'yes' => 'sí',
        'invalid' => 'Esta selección no está disponible.',
        'none' => 'Sin selección de clientes',
        'describe' => [
            'filter' => 'Filtro de clientes «:name»',
            'trait' => 'Característica: :label',
            'service' => 'Servicio: :label',
        ],
    ],

    'preview' => [
        'title' => '¿A quién afecta?',
        'next' => 'Fecha :date, periodo :period',
        'none' => 'Ninguna fecha en los próximos :days días.',
        'empty' => 'La selección no coincide actualmente con ningún cliente.',
        'single' => 'Sin selección de clientes se crea un pedido por fecha.',
        'customer' => 'Cliente',
        'assignee' => 'Responsable',
        'state' => 'Estado',
        'exists' => 'El pedido existe',
        'new' => 'Se creará',
        'count' => '{1} :count cliente afectado|[2,*] :count clientes afectados',
        'inactive' => 'La rutina está inactiva; los pedidos solo se crean tras activarla.',
    ],

    'calendar' => [
        'title' => 'Rutina: :name',
    ],
];
