<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : party_notice.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Hinweise an Kunde und Lieferant (Feature 213, MVP-2054).
return [
    'title' => 'Avisos',
    'aria' => 'Avisos sobre :party',
    'action' => [
        'create' => 'Añadir aviso',
        'edit' => 'Editar aviso',
        'delete' => 'Eliminar',
        'acknowledge' => 'Entendido',
        'expired' => 'Caducados (:count)',
    ],
    'confirm' => [
        'delete' => '¿Desea eliminar realmente el aviso? También se eliminarán sus confirmaciones.',
    ],
    'field' => [
        'level' => 'Nivel',
        'level_hint' => '«Alto» pide a cada persona confirmar «Entendido» una vez al día; no se bloquea nada.',
        'body' => 'Aviso',
        'body_hint' => 'Breve y objetivo, por ejemplo «Solo por escrito». Aparece en la parte y en sus operaciones, nunca en el portal de clientes.',
        'valid_until' => 'Válido hasta',
        'valid_until_hint' => 'Vacío significa sin fecha de fin. A partir del día siguiente el aviso ya no aparece.',
    ],
    'valid_until' => 'válido hasta el :date',
    'version' => 'Versión :version',
    'acknowledged_by_you' => 'Confirmado por usted hoy a las :time',
    'needs_acknowledgement' => 'Confirme este aviso con «Entendido».',
    'acknowledgements' => [
        'title' => 'Confirmaciones',
        'empty' => 'Todavía no hay confirmaciones.',
        'row' => ':name · :at · versión :version',
    ],
    'flash' => [
        'created' => 'Aviso añadido.',
        'updated' => 'Aviso guardado.',
        'deleted' => 'Aviso eliminado.',
        'acknowledged' => 'Aviso confirmado.',
    ],
    'briefing' => [
        'title' => 'A tener en cuenta: :party',
        'eyebrow' => 'Avisos y novedades',
        'notices' => 'Avisos',
    ],
    'expired' => [
        'title' => 'Avisos caducados',
        'hint' => 'Los avisos caducados ya no aparecen en ningún sitio. Amplíe la fecha de fin o elimine el aviso.',
        'empty' => 'No hay avisos caducados.',
    ],
    'demo' => [
        'stop' => 'Ningún trabajo antes de saldar la factura pendiente (demo).',
        'warning' => 'Contactar solo por escrito, por favor (demo).',
    ],
    // Auskunft nach Art. 15 DSGVO (Phase 206).
    'privacy' => [
        'title' => 'Avisos y visitas',
        'family' => [
            'notices' => 'Avisos',
            'acknowledgements' => 'Avisos confirmados',
            'visits' => 'Clientes, proveedores y órdenes abiertos recientemente',
        ],
        'column' => [
            'level' => 'Nivel',
            'body' => 'Aviso',
            'valid_until' => 'Válido hasta',
            'version' => 'Versión',
            'created_at' => 'Creado el',
            'updated_at' => 'Modificado el',
            'acknowledged_at' => 'Confirmado el',
            'party' => 'Cliente o proveedor',
            'subject' => 'Registro',
            'visited_at' => 'Abierto por última vez el',
            'previous_visited_at' => 'Abierto anteriormente el',
        ],
    ],
];
