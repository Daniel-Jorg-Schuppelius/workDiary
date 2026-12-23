<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : address_book.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'title' => 'Libreta de direcciones',
    'intro' => 'Sus contactos personales y la libreta de direcciones común. Los contactos personales solo los ve quien los creó.',
    'empty' => 'No se encontraron contactos',
    'confirm_delete' => '¿Eliminar este contacto?',
    'conflict' => 'El contacto se ha modificado mientras tanto. Ábralo de nuevo y compruebe la versión actual.',
    'action' => [
        'create' => 'Nuevo contacto',
        'edit' => 'Editar contacto',
        'delete' => 'Eliminar',
        'save' => 'Guardar',
        'share' => 'Compartir con todos',
        'import' => 'Importar',
        'export' => 'Exportar',
        'external' => 'Participantes externos',
    ],
    'export' => [
        'vcf' => 'Como vCard',
        'csv' => 'Como CSV (Outlook)',
    ],
    'filter' => [
        'search' => 'Búsqueda',
        'search_placeholder' => 'Nombre, empresa, dirección o teléfono …',
        'book' => 'Libreta de direcciones',
    ],
    'book' => [
        'all' => 'Todos los contactos',
        'personal' => 'Personal',
        'shared' => 'Común',
    ],
    'field' => [
        'name' => 'Nombre',
        'company' => 'Empresa',
        'job_title' => 'Cargo',
        'email' => 'Correo electrónico',
        'phone' => 'Teléfono',
        'mobile' => 'Móvil',
        'note' => 'Nota',
        'book' => 'Libreta de direcciones',
        'shared_by' => 'Compartido por',
    ],
    'group' => [
        'contact' => 'Contacto',
        'address' => 'Dirección postal',
    ],
    'flash' => [
        'created' => 'Contacto añadido a su libreta de direcciones personal.',
        'updated' => 'Contacto guardado.',
        'deleted' => 'Contacto eliminado.',
        'shared' => 'El contacto está ahora en la libreta de direcciones común.',
    ],
    'validation' => [
        'identity_required' => 'Indique al menos un nombre, una empresa o una dirección de correo electrónico.',
    ],
    'share' => [
        'title' => 'Compartir con todos',
        'intro' => 'El contacto pasa a la libreta de direcciones común. Toda su organización lo verá y podrá elegirlo como destinatario; deja de ser personal.',
        'submit' => 'Compartir',
        'duplicates' => 'La libreta de direcciones común ya tiene entradas para esta persona (:count). Decida cómo continuar.',
        'decision' => '¿Cómo desea continuar?',
        'separate' => 'Compartir como entrada separada',
        'merge' => 'Completar «:name»: tomar los campos vacíos, mi contacto personal se elimina',
        'merge_target_invalid' => 'La entrada elegida ya no está en la libreta de direcciones común.',
        'duplicate_decision_required' => 'Esta persona ya está en la libreta de direcciones común. Elija si comparte una entrada separada o completa la existente.',
    ],
    'import' => [
        'title' => 'Importar contactos',
        'hint' => 'vCard (.vcf) o CSV de Outlook o Google, como máximo :max contactos. Los contactos van a su libreta de direcciones personal; antes de guardar verá una vista previa con los duplicados.',
        'file' => 'Archivo',
        'preview' => 'Vista previa',
        'preview_title' => 'Revisar importación',
        'preview_intro' => 'Revise el resultado y decida sobre los duplicados. No se guarda nada hasta pulsar «Aplicar».',
        'confirm' => 'Aplicar',
        'rows_title' => 'Contactos del archivo',
        'line' => 'Fila',
        'finding' => 'Resultado',
        'decision' => 'Decisión',
        'unreadable' => 'El archivo no se puede leer como vCard o CSV.',
        'empty' => 'El archivo no contiene contactos.',
        'too_many' => 'El archivo contiene más de :max contactos. Divídalo, por favor.',
        'done' => 'Importación terminada: :created nuevos, :updated actualizados, :skipped omitidos, :changed modificados desde la vista previa, :invalid no válidos.',
        'status' => [
            'new' => 'Nuevo',
            'duplicate_personal' => 'Ya en su libreta de direcciones',
            'duplicate_shared' => 'Ya en la libreta de direcciones común',
            'duplicate_file' => 'Duplicado en el archivo',
            'invalid' => 'No válido',
        ],
        'decisions' => [
            'skip' => 'Omitir',
            'update' => 'Actualizar existente',
            'create' => 'Crear nuevo',
        ],
    ],
    'recipients' => [
        'label' => 'Destinatarios sugeridos',
    ],
    'source' => [
        'personal' => 'Personal',
        'shared' => 'Común',
        'customer' => 'Cliente',
        'supplier' => 'Proveedor',
        'external' => 'Externo',
        'mail' => 'Interlocutor',
    ],
    'privacy' => [
        'title' => 'Libretas de direcciones',
        'personal' => 'Libretas de direcciones personales (con su dirección de correo electrónico)',
        'shared' => 'Libreta de direcciones común de la organización',
    ],
];
