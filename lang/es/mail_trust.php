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
        'held' => 'El correo con el que llegó esta factura está valorado en rojo. La remesa de pagos solo incluye la factura cuando alguien con el permiso de liberar pagos la libera, preferiblemente tras consultar al remitente por una vía conocida.',
        'yellow_hint' => 'El correo con el que llegó esta factura está valorado en amarillo. Es un aviso; el pago no está bloqueado.',
        'released_hint' => 'Valorada en rojo y liberada para el pago. Un nuevo veredicto rojo la vuelve a bloquear.',
        'note' => 'Motivo de la liberación',
        'note_hint' => 'Por ejemplo: llamada al proveedor al número conocido, remitente y datos bancarios confirmados.',
        'release_action' => 'Liberar para el pago',
        'release_confirm' => '¿Liberar la factura para el pago aunque el correo esté valorado en rojo? La liberación queda registrada en el diario con su nombre y el motivo.',
        'badge_released' => 'Autenticidad: rojo, liberada',
        'open' => 'Comprobar autenticidad',
        'flash' => [
            'released' => 'La factura está liberada para el pago.',
            'stale' => 'El veredicto ha cambiado entretanto. Compruébelo de nuevo.',
            'not_held' => 'Esta factura no está bloqueada por su autenticidad.',
        ],
    ],
];
