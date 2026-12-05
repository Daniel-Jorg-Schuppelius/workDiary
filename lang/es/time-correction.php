<?php
/*
 * Created on   : Tue Nov 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : time-correction.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    // Auftrag einer Zeitbuchung im Korrekturantrag (MVP-1552).
    'order' => [
        'none' => '— sin orden —',
        'current' => 'actual',
    ],
    // Feldnamen der Ansicht, wo der allgemeine Feldname etwas anderes sagt.
    'field' => [
        'activity_type' => 'Tipo de actividad',
        'diary_entry_id' => 'Orden',
        'source' => 'Origen',
    ],
    // Änderungen des Antrags als Formularfelder (MVP-1973).
    'items' => [
        'title' => 'Cambios',
        'count' => 'Cambios (:n)',
        'add' => 'Añadir cambio',
        'remove' => 'Quitar cambio',
        'intro' => 'Elija qué hay que corregir. Al modificar una entrada, los campos ya muestran sus valores actuales; solo se guarda lo que usted cambie.',
        'kind' => 'Tipo de entrada',
        'no_targets' => 'No hay ninguna entrada ese día.',
        'end_date' => 'Termina el',
        'duration' => 'Duración en minutos (sin horas)',
        'no_project' => '— sin proyecto —',
        'billable_default' => 'Valor predeterminado del proyecto',
        'zone_note' => 'Horas en la hora local de :name (:zone).',
    ],
    'locked_days' => 'Mes bloqueado: :days. La solicitud solo se puede aplicar cuando el mes se haya reabierto.',
    'error' => [
        'no_items' => 'Una solicitud de corrección necesita al menos un cambio.',
        'no_change' => 'No ha cambiado nada.',
        'target_required' => 'Elija la entrada.',
        'target_missing' => 'Esta entrada no existe para la persona elegida.',
        'times_or_duration' => 'Indique un inicio y un fin, o una duración.',
        'no_such_time' => 'Esa hora no existe ese día (cambio de hora).',
        'not_available' => 'Esta opción no es posible en «:field».',
        'foreign_owner' => 'Las correcciones solo se aplican a la persona afectada.',
        'foreign_reference' => '«:field» remite a un registro desconocido.',
        'field_not_allowed' => 'El campo «:field» no se puede cambiar con una corrección.',
        'field_missing' => 'Falta el campo «:field».',
        'invalid_action' => 'Acción «:action» no válida.',
    ],
    // Eigene Stempelung korrigieren, auch offline (MVP-1595).
    'attendance' => [
        'title' => 'Corregir fichaje',
        'action' => 'Corregir fichaje',
        'submit' => 'Enviar corrección',
        'intro' => 'La corrección se tramita como solicitud de aprobación; si su organización permite la autocorrección, se aplica de inmediato. Sin conexión, se guarda en el dispositivo y se transmite en el siguiente contacto.',
        'span' => 'Inicio y fin',
        'reason' => 'Motivo',
        'reason_placeholder' => 'Al menos :min caracteres, p. ej. «olvidé fichar la salida»',
        'changed' => 'El fichaje se ha modificado entretanto: vuelva a abrir el diálogo.',
        'applied' => 'Fichaje corregido.',
        'submitted' => 'Corrección enviada para su aprobación.',
    ],
];
