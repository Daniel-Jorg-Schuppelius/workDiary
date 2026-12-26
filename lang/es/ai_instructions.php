<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ai_instructions.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Anweisungsbibliothek und Kurzfassungen (Feature 025, MVP-2076).
return [
    'title' => 'Instrucciones',
    'subtitle' => 'Instrucciones aprobadas para borradores de respuesta, resúmenes y traducciones',
    'notice' => 'Una instrucción aprobada sustituye el tono y la extensión de la instrucción integrada. Las reglas fijas sobre contenido, marcadores y protección de datos se mantienen siempre. Solo se usa una versión aprobada; nunca la aprueba quien la escribió o modificó.',
    'empty' => 'Aún no hay instrucciones: en todas partes se aplica la instrucción integrada.',
    'version_label' => ':purpose · versión :version',
    'version_no' => 'Versión :version',
    'approved_by' => 'aprobada el :date por :name',
    'written_by' => 'modificada por última vez por :name',
    'none_approved' => 'ninguna: instrucción integrada',
    'default' => 'Predeterminada',
    'choose' => 'Elegir instrucción',
    'used' => 'Instrucción: :label',
    'builtin' => 'Instrucción integrada',
    'field' => [
        'capability' => 'Función',
        'purpose' => 'Finalidad',
        'body' => 'Instrucción',
        'in_use' => 'En uso',
        'draft' => 'Borrador',
        'author' => 'Redactada por',
        'editor' => 'Modificada por última vez por',
        'approved' => 'Aprobada',
        'withdrawn' => 'Retirada',
    ],
    'help' => [
        'purpose' => 'Para qué sirve la instrucción, p. ej. «Breve, plazos primero». Aparece en la selección y en el resultado.',
        'body' => 'Tono, extensión y estructura del resultado. No incluya nombres de clientes ni credenciales; el texto se envía al servicio de IA.',
        'four_eyes' => 'Se guarda un borrador. Otra persona con el permiso «Aprobar instrucciones de IA» lo aprueba; hasta entonces sigue en uso la versión anterior.',
    ],
    'action' => [
        'new' => 'Nueva instrucción',
        'edit_draft' => 'Editar borrador',
        'new_version' => 'Nueva versión',
        'save_draft' => 'Guardar como borrador',
        'versions' => 'Versiones',
        'approve' => 'Aprobar',
        'discard' => 'Descartar borrador',
        'withdraw' => 'Retirar',
        'make_default' => 'Usar como predeterminada',
    ],
    'confirm' => [
        'approve' => '¿Aprobar esta versión? Sustituye de inmediato a la versión aprobada hasta ahora.',
        'discard' => '¿Descartar este borrador?',
        'withdraw' => '¿Retirar la versión aprobada? Después se aplica la instrucción predeterminada o la integrada.',
    ],
    'flash' => [
        'saved' => 'Instrucción creada. El borrador espera su aprobación.',
        'draft_saved' => 'Borrador guardado. Espera su aprobación.',
        'approved' => 'Versión aprobada.',
        'discarded' => 'Borrador descartado.',
        'withdrawn' => 'Instrucción retirada.',
        'default_set' => 'La instrucción es ahora la predeterminada para esta función.',
    ],
    'error' => [
        'not_draft' => 'Solo se puede aprobar o descartar un borrador.',
        'own_version' => 'Una versión que usted escribió o modificó debe aprobarla otra persona.',
        'not_approved' => 'Esta instrucción no está aprobada.',
    ],
    'summary' => [
        'title' => 'Resumen',
        'hint' => 'Resume la versión actual con IA; el resumen anterior se sustituye.',
        'create' => 'Crear resumen',
        'regenerate' => 'Volver a crear',
        'empty' => 'Aún no hay resumen.',
        'meta' => 'Creado el :date por :name',
        'stale' => [
            'version' => 'Desde el resumen existe una nueva versión del documento.',
            'instruction' => 'La instrucción ha cambiado desde el resumen.',
        ],
        'error' => [
            'failed' => 'No se pudo crear el resumen.',
        ],
        'flash' => [
            'created' => 'Resumen creado.',
        ],
    ],
    'since_visit' => [
        'action' => 'Resumen',
        'hint' => 'Resume lo nuevo con IA; no se guarda nada.',
        'busy' => 'Creando resumen …',
        'error' => [
            'empty' => 'Desde el punto de referencia no hay nada nuevo que resumir.',
        ],
    ],
];
