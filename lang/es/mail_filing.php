<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mail_filing.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Archivado automático de correos y «Repartir adjuntos» (Feature 215).
return [
    'title' => 'Archivado automáticamente',
    'subtitle' => 'Nivel: :mode · umbral :threshold',
    'empty_title' => 'Sin archivados automáticos',
    'empty_message' => 'La entrada de correo no ha archivado nada en el periodo seleccionado.',
    'score' => 'Valor :score',
    'trust_missing' => 'Sin veredicto',
    'filter' => ['all' => 'Todos'],
    'column' => [
        'filed_at' => 'Hora',
        'subject' => 'Asunto',
        'customer' => 'Cliente',
        'order' => 'Pedido',
        'recipient' => 'Para',
        'reason' => 'Motivo',
        'checks' => 'Autenticidad y tono',
        'status' => 'Estado',
        'actions' => 'Acciones',
    ],
    'action' => [
        'acknowledge' => 'Visto',
        'undo' => 'Deshacer',
        'list' => 'Archivado automáticamente',
    ],
    'settings' => [
        'title' => 'Archivado automático',
        'organization' => 'Organización',
        'description' => 'La entrada de correo archiva por sí misma las coincidencias seguras en el pedido. Observe primero en simulación.',
        'mode' => 'Nivel',
        'threshold' => 'Umbral',
        'threshold_hint' => 'Referencia 100, remitente con un pedido abierto 90, con un pedido en espera 85.',
        'mailboxes' => 'Buzones',
        'mailboxes_hint' => 'Un buzón puede diferir de la organización. «Desactivado» para la organización se aplica a todos.',
        'inherit' => 'Como la organización',
    ],
    'undo' => [
        'title' => 'Deshacer el archivado',
        'intro' => 'El correo está archivado en el pedido «:order» (:customer) con :documents documento(s) y :positions posición(es) recibida(s). Deshacer elimina la nota y los documentos y vuelve a abrir las posiciones y el caso en la entrada.',
        'correction' => 'Cliente correcto',
        'correction_hint' => 'Opcional: registrar el correo directamente como nota en el cliente correcto.',
        'customer' => 'Cliente',
        'no_customer' => 'Solo deshacer',
        'candidate' => 'Propuesta de la entrada',
        'remember_sender' => 'Asignar en adelante el remitente a este cliente',
        'submit' => 'Deshacer',
        'note_reason' => 'Archivado automático deshecho',
        // Phase 209: verkürzte Wiedervorlage und seither Ergänztes (MVP-2107)
        'park_hint' => 'Si la recepción hizo vencer un seguimiento, vuelve a valer la fecha anterior.',
        'kept_intro' => 'Completado desde entonces, por eso se mantiene:',
        'kept_note' => 'la nota «:subject» (adjuntos añadidos a mano o modificada después)',
        'kept_document' => 'el documento «:title» (nueva versión)',
    ],
    'flash' => [
        'undone' => 'El archivado se ha deshecho. El caso vuelve a estar en la entrada.',
        'undone_corrected' => 'El archivado se ha deshecho y el correo se ha registrado en el cliente correcto.',
        'acknowledged' => 'Marcado como visto.',
        'settings_saved' => 'Se han guardado los ajustes del archivado automático.',
    ],
    'error' => [
        'not_undoable' => 'Este archivado ya no se puede deshacer.',
        'document_in_use' => 'El documento «:title» ya se está utilizando y no se puede eliminar.',
        'case_not_reopenable' => 'El caso de la entrada no se puede volver a abrir.',
        'not_acknowledgeable' => 'Este archivado ya se ha visto o deshecho.',
        'customer_unknown' => 'Este cliente no existe o no tiene permiso para verlo.',
    ],
    'work_queue' => [
        'source' => 'Correos archivados automáticamente',
        'item' => 'Correo archivado: :subject (pedido :order)',
    ],
    'distribute' => [
        'action' => 'Repartir adjuntos',
        'title' => 'Repartir adjuntos',
        'intro' => 'Elija para cada adjunto un destino y el tipo de documento. Los adjuntos sin destino quedan sin archivar.',
        'submit' => 'Archivar',
        'empty_title' => 'Sin adjuntos',
        'empty_message' => 'Este correo no tiene adjuntos guardados.',
        'no_targets' => 'No hay ningún destino en el que pueda archivar.',
        'column' => ['file' => 'Archivo', 'target' => 'Destino', 'type' => 'Tipo de documento'],
        'type_auto' => 'Detectar automáticamente',
        'in_archive' => 'de :archive',
        'blocked' => 'Bloqueado hasta su liberación',
        'refusal' => [
            'nested_archive' => 'Archivo comprimido dentro de otro, no extraído',
            'dangerous' => 'Ejecutable o camuflado, bloqueado',
            'mime' => 'Tipo de archivo no permitido',
            'size' => 'Demasiado grande',
            'archive_limit' => 'Archivo por encima del límite (100 ficheros, 50 MB)',
            'archive_unsafe' => 'Ruta insegura en el archivo',
            'archive_unreadable' => 'Archivo ilegible',
            'missing' => 'Falta el archivo',
        ],
        'skip' => 'No archivar',
        'not_distributable' => 'No se puede archivar',
        'group' => ['customers' => 'Cliente', 'orders' => 'Pedido', 'positions' => 'Posición de una solicitud'],
        'flash' => [
            'filed' => '{0} No se ha archivado nada.|{1} Se ha archivado un adjunto.|[2,*] Se han archivado :count adjuntos.',
            'existing' => 'Ya archivados: :names.',
            'denied' => 'Sin permiso en el destino: :names.',
            'refused' => 'No archivables: :names.',
        ],
        'origin' => 'Repartido desde el correo: :subject (Message-ID :message_id)',
        'origin_archive' => 'Repartido desde el correo: :subject (Message-ID :message_id), archivo :archive, ruta :path',
    ],
    'privacy' => [
        'title' => 'Archivado automático de correos',
        'family' => [
            'filings' => 'Correos archivados automáticamente',
            'steps' => 'Pasos en el registro de archivado',
            'rules' => 'Reglas de remitente',
        ],
        'column' => [
            'filed_at' => 'Hora',
            'subject' => 'Asunto',
            'status' => 'Estado',
            'reason' => 'Motivo',
            'trust' => 'Autenticidad',
            'tone' => 'Tono',
            'occurred_at' => 'Hora',
            'event' => 'Paso',
            'sender' => 'Remitente',
            'created_at' => 'Creado',
        ],
    ],
];
