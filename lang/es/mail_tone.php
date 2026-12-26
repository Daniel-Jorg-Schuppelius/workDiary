<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mail_tone.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Ton-Ampel eingehender Mails (Feature 216, MVP-2065).
return [
    'label' => 'Semáforo de tono',
    'badge' => 'Tono: :level',
    'source' => [
        'ai' => 'Valoración de la IA',
        'keywords' => 'Detectado por palabras clave',
    ],
    'reason' => [
        'cancellation' => 'El correo habla de una rescisión o revocación.',
        'legal' => 'El correo menciona un abogado, un tribunal o acciones legales.',
        'authority' => 'El correo menciona una ejecución, un embargo o un plazo de una autoridad.',
        'complaint' => 'El correo contiene una queja.',
        'urgency' => 'El correo insiste en la urgencia.',
        'waiting' => 'El correo pregunta de nuevo o recuerda una respuesta pendiente.',
    ],
    'notification' => [
        'red_title' => 'Semáforo de tono en rojo en la entrada de correo',
        'red' => 'En el buzón «:mailbox» ha llegado un correo que sugiere enfado, una rescisión o un plazo.',
    ],
    'digest' => [
        'title' => 'Correos con semáforo de tono en amarillo',
        'more' => '… y :count más',
    ],
    'settings' => [
        'action' => 'Semáforo de tono',
        'title' => 'Semáforo de tono de los correos entrantes',
        'legend' => 'Valoración',
        'enabled' => 'Valorar el tono de los correos entrantes',
        'description' => 'Cada correo nuevo en la entrada recibe un semáforo: verde para la rutina, amarillo para consultas repetidas o impaciencia, rojo para enfado, rescisión, abogado o el plazo de una autoridad. El semáforo se aplica solo al correo individual, nunca al cliente.',
        'hint' => 'La valoración utiliza la capacidad de IA «Entrada de correo: semáforo de tono» y el desvío según el contenido. Sin una conexión de IA adecuada, con el presupuesto agotado o ante un fallo, deciden las palabras clave; sin coincidencia, el correo queda sin semáforo. El rojo lo notifica de inmediato la regla de notificación, el amarillo aparece en el resumen diario. El texto del correo no se guarda para ello.',
    ],
    'flash' => [
        'saved' => 'Se ha guardado la configuración del semáforo de tono.',
    ],
];
