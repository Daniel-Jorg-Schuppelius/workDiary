<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'provider_label' => 'Microsoft 365 (Graph)',
    'attachment_unnamed' => 'Adjunto sin nombre',
    'flash' => [
        'connected' => 'El buzón «:name» está conectado con Microsoft 365.',
        'state_invalid' => 'El inicio de sesión ha caducado o pertenece a otra sesión. Por favor, inícielo de nuevo.',
        'consent_denied' => 'El inicio de sesión en Microsoft se canceló o se denegó el consentimiento.',
        'token_failed' => 'Microsoft no ha confirmado el inicio de sesión. Por favor, inténtelo de nuevo.',
        'scope_missing' => 'Microsoft no ha concedido todos los permisos necesarios. Por favor, acepte todos los permisos al iniciar sesión.',
        'not_configured' => 'La integración con Microsoft aún no está configurada para su organización.',
        'provider_unavailable' => 'El plugin de Microsoft no está activado para su organización.',
        'forbidden' => 'Usted no tiene permiso para gestionar este buzón.',
        'access_denied' => 'Su cuenta de Microsoft no tiene acceso a este buzón. Solicite acceso total y el permiso «Enviar como» en Exchange.',
        'identity_missing' => 'Microsoft no ha indicado ninguna dirección de buzón.',
        'mailbox_mismatch' => 'Ha iniciado sesión con una cuenta de Microsoft distinta de la anterior. Inicie sesión con la cuenta anterior o añada un buzón nuevo.',
        'unavailable' => 'Microsoft no está disponible en este momento. Por favor, inténtelo más tarde.',
        'shared_address_missing' => 'Falta la dirección del buzón compartido.',
        'mailbox_settings_personal_only' => 'Las respuestas automáticas, las reglas del servidor y los colores de Outlook solo están disponibles para buzones personales de Microsoft.',
        'mailbox_settings_denied' => 'Microsoft no ha concedido el permiso para la configuración del buzón. El buzón sigue funcionando como antes.',
        'mailbox_settings_granted' => 'Para «:name» ya están habilitados las respuestas automáticas, las reglas del servidor y los colores de Outlook.',
    ],
];
