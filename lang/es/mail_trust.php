<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mail_trust.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Echtheitsprüfung eingehender Mails (Feature 214, MVP-2059/2060).
return [
    'label' => 'Autenticidad',
    'level' => 'Autenticidad: :level',
    'unknown_reason' => 'Motivo desconocido',
    'attachment_unknown' => 'Adjunto',
    'attachment_blocked' => 'Bloqueado',
    'attachment_released' => 'Liberado',
    'release_action' => 'Liberar',
    'release_confirm' => '¿Liberar este adjunto a pesar de la advertencia? Después podrá incorporarse y descargarse.',
    'iban_tail' => 'IBAN …:last4',
    'iban_state' => [
        'first' => 'Mencionado por primera vez',
        'changed' => 'Nuevo de un remitente conocido',
        'own_domain' => 'Del dominio propio',
        'known' => 'Conocido',
    ],
    'verify_action' => 'Comprobado por teléfono',
    'verify_confirm' => '¿Ha confirmado los datos bancarios con el remitente a través de un número de teléfono conocido? Después se considerarán conocidos para este remitente.',
    'flash' => [
        'released' => 'El adjunto se ha liberado.',
        'closed' => 'El caso ya está cerrado; ya no se pueden liberar adjuntos.',
        'not_blocked' => 'Este adjunto no está bloqueado.',
        'verified' => 'Los datos bancarios se han marcado como comprobados por teléfono.',
        'not_verifiable' => 'Estos datos bancarios no se pueden marcar aquí como comprobados.',
    ],
    'group' => 'Comprobación de autenticidad',
    'field' => [
        'authserv_ids' => 'Identificador del propio servicio de verificación (authserv-id)',
        'authserv_ids_hint' => 'Nombre con el que su servidor de entrada empieza su encabezado Authentication-Results, p. ej. mx.example.test; separe varios con comas. Sin indicación, ningún correo se considera confirmado. El servidor debe añadir esta línea él mismo a cada correo entrante.',
        'topmost' => 'Aceptar la línea de verificación superior sin identificador (Microsoft 365)',
        'topmost_hint' => 'Solo para buzones de Microsoft 365: allí la línea de verificación no lleva identificador. Solo se aplica a la línea superior.',
    ],
    'privacy' => [
        'title' => 'Comprobación de autenticidad de correos',
        'family' => [
            'fingerprints' => 'Datos bancarios mencionados en correos',
            'events' => 'Liberaciones y comprobaciones',
        ],
        'column' => [
            'sender' => 'Remitente',
            'iban_last4' => 'IBAN (últimos cuatro dígitos)',
            'first_seen_at' => 'Visto por primera vez',
            'is_change' => 'Cambio',
            'verified_at' => 'Comprobado por teléfono el',
            'occurred_at' => 'Momento',
            'event' => 'Acción',
            'sender_domain' => 'Dominio del remitente',
        ],
    ],
    // Phase 206: Weitere eigene Domains (Feature 214, MVP-2082)
    'own_domains' => [
        'action' => 'Dominios propios',
        'title' => 'Otros dominios propios',
        'legend' => 'Dominios de su organización',
        'description' => 'Si su organización también escribe desde una segunda terminación (por ejemplo, «empresa.com» junto a «empresa.es»), introdúzcala aquí. Los correos de allí ya no se consideran una imitación de su dominio. Si llegan desde un servidor ajeno o mencionan datos bancarios, la comprobación sigue avisando.',
        'field' => 'Dominios',
        'hint' => 'Un dominio por línea, por ejemplo empresa.com. No se admiten proveedores de correo gratuito ni dominios de clientes o proveedores.',
        'detected' => 'Ya reconocidos como propios (buzones de entrada, cuentas de correo compartidas, dirección de contacto para facturas electrónicas): :domains',
        // Phase 209: A — abgeleitete Domains, die auch eine Partei nutzt (MVP-2103)
        'conflicts' => 'No se consideran propios porque también los usa un cliente o proveedor: :domains. Si el dominio es suyo, la dirección del cliente o proveedor probablemente es errónea; corríjala allí.',
        'saved' => 'Los dominios propios se han guardado.',
        'error' => [
            'invalid' => '«:domain» no es un dominio válido.',
            'freemail' => '«:domain» pertenece a un proveedor de correo gratuito y no puede ser un dominio propio.',
            'party' => '«:domain» es el dominio de un cliente o proveedor y no puede ser un dominio propio.',
            'too_many' => 'Como máximo :max dominios.',
        ],
    ],
    // Phase 206: Echtheitsurteil an der Eingangsrechnung (Feature 214, MVP-2096)
    'invoice' => [
        'title' => 'Autenticidad del correo de origen',
        'new_party_untrusted' => 'El correo con el que llegó esta factura está valorado en rojo: no se rellenan el correo ni el IBAN del remitente. Introdúzcalos solo tras consultar por una vía conocida.',
        'checked_at' => 'Comprobado el',
        'released_at' => 'Liberada para el pago',
        'held' => 'El correo con el que llegó esta factura está valorado en rojo. La remesa de pagos solo incluye la factura cuando dos personas con el permiso de liberar pagos la han liberado — una sola si no hay una segunda. Preferiblemente consulte antes al remitente por una vía conocida.',
        'yellow_hint' => 'El correo con el que llegó esta factura está valorado en amarillo. Es un aviso; el pago no está bloqueado.',
        'released_hint' => 'Valorada en rojo y liberada para el pago. Un nuevo veredicto rojo la vuelve a bloquear.',
        'note' => 'Motivo de la liberación',
        'note_hint' => 'Por ejemplo: llamada al proveedor al número conocido, remitente y datos bancarios confirmados.',
        'release_action' => 'Liberar para el pago',
        'release_confirm' => '¿Liberar la factura para el pago aunque el correo esté valorado en rojo? La liberación queda registrada en el diario con su nombre y el motivo.',
        'badge_released' => 'Autenticidad: rojo, liberada',
        'open' => 'Comprobar autenticidad',
        // Phase 209: A — vier Augen (MVP-2098), Prüfung der Bankverbindung (MVP-2099), Urteil über den Datei-Hash (MVP-2100)
        'first_released_at' => 'Primera liberación',
        'awaiting_second' => ':name ha liberado esta versión. El pago sigue bloqueado hasta que una segunda persona con el permiso de liberar pagos también la libere.',
        'awaiting_second_self' => 'Usted ha liberado esta versión. La segunda liberación debe darla otra persona con el permiso de liberar pagos.',
        'release_action_second' => 'Dar la segunda liberación',
        'sole_hint' => 'Liberada por una sola persona: en la organización no hay una segunda persona con el permiso de liberar pagos.',
        'iban_verified_hint' => 'Liberada mediante la comprobación telefónica de los datos bancarios con el remitente.',
        'verify_hint' => 'La factura está en rojo solo por sus datos bancarios (IBAN …:last4). Si los ha confirmado con el remitente a través de un número de teléfono conocido, la anotación levanta el bloqueo; entonces no hace falta una segunda liberación.',
        'verify_action' => 'Datos bancarios comprobados por teléfono',
        'verify_confirm' => '¿Ha confirmado los datos bancarios con el remitente a través de un número de teléfono conocido? A partir de entonces se consideran conocidos para este remitente y la factura queda liberada para el pago.',
        'inherited_hint' => 'Este archivo ya llegó con un correo comprobado. El veredicto también se aplica a esta entrada; una liberación anterior no vale aquí.',
        'flash' => [
            'released' => 'La factura está liberada para el pago.',
            'stale' => 'El veredicto ha cambiado entretanto. Compruébelo de nuevo.',
            'not_held' => 'Esta factura no está bloqueada por su autenticidad.',
            'first_released' => 'Su liberación ha quedado registrada. El pago sigue bloqueado hasta que una segunda persona con el permiso de liberar pagos la libere.',
            'same_person' => 'Usted ya ha liberado esta versión. La segunda liberación debe darla otra persona.',
            'iban_verified' => 'Los datos bancarios constan como comprobados por teléfono y la factura está liberada para el pago.',
            'not_verifiable' => 'El bloqueo no se debe solo a los datos bancarios; la comprobación no lo levanta aquí.',
            'inherited' => 'Este archivo ya llegó el :date con un correo (autenticidad: :level). La entrada adopta este veredicto; si es rojo, el pago necesita una nueva liberación.',
            'inherited_count' => ':count de ellos ya llegaron con un correo y adoptan su veredicto de autenticidad.',
        ],
    ],
    // Phase 209: A — Urteil in der Einzelansicht des Mailclients (Feature 214, MVP-2102)
    'mailclient' => [
        'title' => 'Autenticidad según la entrada de correo',
        'hint' => 'El veredicto procede de la entrada de correo de la organización, que comprobó el mismo correo. El cliente de correo no comprueba por sí mismo.',
        'open' => 'Ir al expediente',
    ],
];
