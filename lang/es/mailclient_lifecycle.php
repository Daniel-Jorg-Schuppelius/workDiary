<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_lifecycle.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'cause' => [
        'server_changed' => 'Servidor o usuario modificado',
        'offboarding' => 'Salida de un miembro',
        'handover' => 'Traspaso tras una salida',
    ],
    'offboarding' => [
        'handover' => '{1} Un buzón compartido sin otro gestor|[2,*] :count buzones compartidos sin otro gestor',
    ],
    'diagnostics' => [
        'title' => 'Diagnóstico',
        'title_account' => 'Diagnóstico: :name',
        'overview_title' => 'Diagnóstico de los buzones',
        'subtitle' => 'Estado de funcionamiento de todos los buzones sin contenido de correo',
        'back' => 'Buzones',
        'empty' => 'Todavía no hay ningún buzón conectado',
        'no_content_note' => 'El diagnóstico no muestra contenido de correo, direcciones ni credenciales.',
        'section' => [
            'sync' => 'Recuperación',
            'queue' => 'Cola',
            'cache' => 'Caché',
            'network' => 'Servidor y red',
            'errors' => 'Últimos errores',
            'journal' => 'Historial en el periodo seleccionado',
        ],
        'field' => [
            'last_synced' => 'Última recuperación correcta',
            'next_run' => 'Próxima recuperación',
            'interval' => 'Frecuencia',
            'last_error' => 'Último error',
            'paused_at' => 'En pausa desde',
            'disconnected_at' => 'Desconectado desde',
            'initial_sync' => 'Primera recuperación',
            'sent_copy_pending' => 'Copia en «Enviados» pendiente',
            'sent_copy_failed' => 'Copia en «Enviados» fallida',
            'folders' => 'Carpetas',
            'messages' => 'Mensajes',
            'removed' => 'Eliminados en el proveedor',
            'bodies' => 'Textos cargados',
            'attachments' => 'Listas de adjuntos',
            'drafts' => 'Borradores',
            'open_handlings' => 'Gestiones abiertas',
            'oldest' => 'Mensaje más antiguo',
            'provider' => 'Proveedor',
            'certificate' => 'Comprobación del certificado',
            'private_network' => 'Red propia',
            'token_expires' => 'Inicio de sesión válido hasta',
            'grant_holder' => 'Sesión iniciada por',
        ],
        'next_run_none' => 'Sin recuperación en este estado',
        'next_run_due' => 'En la próxima ronda',
        'interval' => 'Cada :minutes minutos',
        'backoff' => '{1} Tras un fallo: en :minutes minutos|[2,*] Tras :count fallos seguidos: en :minutes minutos',
        'of_limit' => ':value de :limit',
        'limits' => 'Límites: mensajes :message_days días, textos cargados :body_days días, mensajes eliminados en el proveedor :removed_days días, buzones desconectados :disconnected_days días; adjuntos hasta :attachment por recuperación.',
        'server' => [
            'imap' => 'Entrada (IMAP)',
            'smtp' => 'Salida (SMTP)',
        ],
        'provider_managed' => 'El proveedor gestiona el servidor y el inicio de sesión',
        'certificate_always' => 'Siempre activa',
        'private_network_on' => 'Permitida para este buzón',
        'private_network_off' => 'No permitida',
        'private_network_operator_off' => 'bloqueada por el operador',
        'no_errors' => 'No hay errores registrados.',
        'column' => [
            'at' => 'Fecha y hora',
            'source' => 'Operación',
            'code' => 'Código',
            'text' => 'Significado',
            'failures' => 'Fallos',
            'queue' => 'Pendiente',
        ],
        'source' => [
            'sync' => 'Recuperación',
            'test' => 'Prueba de conexión',
            'send' => 'Envío',
        ],
        'queue_summary' => ':dispatches envío · :copies archivo',
        'journal_empty' => 'No hay eventos en el periodo seleccionado.',
        'cancelled_dispatches' => '{1} Un envío en espera cancelado|[2,*] :count envíos en espera cancelados',
    ],
];
