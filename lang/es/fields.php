<?php
/*
 * Created on   : Thu Sep 24 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : fields.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Feldschema-Baustein (MVP-866): Validierung der Definitionen, Anzeigewerte.
return [
    'validation' => [
        'invalid_row' => 'La definición del campo en la fila :row no es válida.',
        'label_required' => 'El campo :row necesita una etiqueta (máx. 160 caracteres).',
        'unknown_type' => 'El campo :row tiene un tipo desconocido.',
        'invalid_key' => 'La clave de campo «:key» no es válida (minúsculas, dígitos, guiones bajos).',
        'duplicate_key' => 'La clave de campo «:key» está duplicada.',
        'select_needs_options' => 'El campo de selección «:label» necesita al menos una opción.',
        'fields_required' => 'Se necesita al menos un campo.',
        'too_many_fields' => 'Como máximo :max campos.',
        'range_invalid' => 'Campo «:label»: el mínimo no puede superar el máximo.',
        'condition_unknown_field' => 'La condición del campo «:label» hace referencia a un campo desconocido «:field».',
        'condition_cycle' => 'Las condiciones forman un ciclo (el campo «:field» depende indirectamente de sí mismo).',
    ],
    'value' => [
        'yes' => 'Sí',
        'no' => 'No',
        'signed' => 'Firmado',
        'attachments' => '{1} :count adjunto|[2,*] :count adjuntos',
    ],
    'action' => [
        'clear_signature' => 'Borrar firma',
    ],
    'custom' => [
        'retired' => ':label (campo que ya no se usa)',
        'listed' => 'Mostrar en la lista',
        'title' => 'Campos propios',
        'legend' => 'Campos adicionales',
        'subject' => 'Objeto',
        'fields' => 'Campos',
        'status' => 'Estado',
        'active' => 'Activo',
        'inactive' => 'Desactivado',
        'none' => 'Aún no hay campos definidos.',
        'edit' => 'Editar campos',
        'save' => 'Guardar',
        'activate' => 'Activar',
        'deactivate' => 'Desactivar',
        'values_count' => ':count registros con valores',
        'version' => 'Versión del esquema :version',
        'saved' => 'Campos propios guardados.',
        'toggled' => 'Estado cambiado.',
        'intro' => 'Una lista de campos por objeto; los campos aparecen en el formulario, en la página de detalle y en las exportaciones. Desactive en lugar de borrar cuando ya existan valores.',
        'validation' => [
            'too_many_listed' => 'Como máximo :max campos pueden aparecer en la lista.',
            'unknown_subject' => 'Este objeto no tiene campos propios.',
            'type_not_allowed' => 'Campo «:label»: aquí no son posibles campos de archivo, foto ni firma.',
        ],
    ],
    // Übersetzungen von Stammdatentexten (MVP-912).
    'translations' => [
        'title' => 'Traducciones',
        'hint' => 'Déjelo vacío donde deba aplicarse el texto alemán. Se muestra la traducción del idioma que la persona tiene configurado.',
    ],
    'collapsible' => [
        'filled' => '{1} :count dato|[2,*] :count datos',
        'has_errors' => 'Revisar',
    ],
    // Lange Formulare (Feature 203): Abschnitte, Fortschritt, Speichern je Feld, Papierlayout.
    'form' => [
        'progress' => ':answered de :total respondidas',
        'general' => 'Datos generales',
        'contents' => 'Contenido del formulario',
        'section_state' => 'respondidas:',
        'errors_title' => 'Revise estos datos:',
        'errors_count' => 'Datos por revisar: :count',
        'errors_jump' => 'Ir al primer dato',
        'talk_mode' => 'Modo conversación',
    ],
    'autosave' => [
        'hint' => 'Cada respuesta se guarda al salir del campo.',
        'saving' => 'Guardando …',
        'saved' => 'Todas las respuestas guardadas.',
        'retrying' => 'Sin conexión: se reintenta guardar …',
        'stalled' => 'No guardado: sin conexión. Vuelva a modificar un campo o envíe el formulario.',
        'conflict' => 'Este formulario se ha modificado entretanto en otro lugar. Su última entrada aún no se ha guardado.',
        'closed' => 'Este formulario ya se ha enviado y ya no se puede modificar.',
        'invalid' => 'Este dato no se ha guardado; revíselo.',
        'keep_mine' => 'Guardar mi entrada',
        'reload' => 'Cargar la versión actual',
        'attachment_on_submit' => 'Los archivos y las firmas se transfieren al enviar.',
        'unknown_field' => 'Esta pregunta no existe en este formulario o no se guarda por separado.',
        'note_not_allowed' => 'Esta pregunta no prevé un complemento.',
    ],
    'note' => [
        'label' => 'Complemento',
        'allow' => 'Permitir complemento',
    ],
    'paper' => [
        'topic' => 'Tema',
        'details' => 'Datos',
        'as_of' => 'Estado',
        'reference' => 'Referencia',
        'page' => 'Página',
        'of_pages' => 'de :pages',
    ],
];
