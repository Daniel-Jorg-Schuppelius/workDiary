<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : contact_areas.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Ansprechpartner je Bereich und Geburtstage (Feature 217, MVP-2066/2067).
return [
    'title' => 'Personas de contacto por área',
    'subtitle' => 'Áreas para elegir destinatarios y la opción de cumpleaños',
    'notice' => 'Quien sea responsable de un área en un cliente recibe los correos correspondientes. Sin persona responsable, el correo se envía al contacto principal.',
    'empty' => 'Todavía no hay áreas',
    'empty_hint' => 'Cree áreas como contabilidad o facturas, o instale un perfil sectorial.',
    'main_contact' => 'Contacto principal (sin área)',
    'field' => [
        'label' => 'Denominación',
        'key' => 'Clave',
        'sort_order' => 'Orden',
        'is_active' => 'Activa',
        'areas' => 'Áreas',
        'area' => 'Área',
        'birth_date' => 'Fecha de nacimiento',
    ],
    'help' => [
        'key' => 'Minúsculas, cifras y guion bajo; no se puede cambiar después de crearla.',
        'birth_date' => 'Solo para cuidar la relación con el cliente. El mosaico y el calendario muestran el día sin el año.',
        'area' => 'El destinatario es la persona de contacto de esta área o, si no hay nadie responsable, el contacto principal.',
    ],
    'action' => [
        'new' => 'Nueva área',
        'edit' => 'Editar área',
        'submit' => 'Guardar',
        'activate' => 'Activar',
        'deactivate' => 'Desactivar',
    ],
    'flash' => [
        'saved' => 'Área guardada.',
        'activated' => 'Área activada.',
        'deactivated' => 'Área desactivada.',
        'birthdays_on' => 'Cumpleaños activados.',
        'birthdays_off' => 'Cumpleaños desactivados; fechas de nacimiento eliminadas en :count clientes y proveedores.',
    ],
    'birthdays' => [
        'title' => 'Cumpleaños',
        'on' => 'activada',
        'off' => 'desactivada',
        'purpose' => 'Fecha de nacimiento en las personas de contacto y en los clientes como persona, además del mosaico y el calendario. Al desactivarla se eliminan todas las fechas de nacimiento guardadas.',
        'switch_on' => 'Activar',
        'switch_off' => 'Desactivar',
        'confirm_off' => '¿Desactivar los cumpleaños? Se eliminarán todas las fechas de nacimiento guardadas de la organización.',
        'event' => 'Cumpleaños: :name (:party)',
        'event_self' => 'Cumpleaños: :name',
        'day_format' => 'ddd, D [de] MMMM',
        'widget' => [
            'title' => 'Cumpleaños de esta semana',
            'description' => 'Cumpleaños de las personas de contacto y de los clientes de esta semana, sin el año.',
            'count' => 'Cumpleaños',
            'empty' => 'Esta semana nadie cumple años.',
        ],
    ],
    'cockpit' => [
        'title' => 'Personas de contacto por área',
        'none' => 'Ninguna persona localizable',
        'fallback' => 'Contacto principal',
    ],
    'export' => [
        'column' => 'Personas de contacto por área',
    ],
];
