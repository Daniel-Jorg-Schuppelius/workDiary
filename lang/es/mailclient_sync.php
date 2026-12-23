<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_sync.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'provider_imap' => 'IMAP/SMTP',
    'error' => [
        'smtp_sender_identity' => 'El remitente no coincide con este buzón.',
        'smtp_invalid_message' => 'El mensaje contiene una dirección o un identificador no válidos.',
        'smtp_host_rejected' => 'El servidor de correo saliente está en una red bloqueada o no está cifrado.',
        'smtp_connect' => 'No se puede acceder al servidor de correo saliente o su certificado no es válido.',
        'smtp_auth' => 'El servidor de correo saliente rechazó el inicio de sesión. Compruebe su nombre de usuario y su contraseña.',
        'smtp_sender' => 'El servidor de correo saliente rechazó el remitente.',
        'smtp_recipient' => 'El servidor de correo saliente rechazó un destinatario.',
        'smtp_data' => 'El servidor de correo saliente rechazó la entrega del mensaje.',
        'smtp_message' => 'El servidor de correo saliente rechazó el mensaje.',
        'smtp_unknown' => 'La conexión se interrumpió tras la entrega. Compruebe en la carpeta «Enviados» si el mensaje llegó antes de volver a enviarlo.',
    ],
];
