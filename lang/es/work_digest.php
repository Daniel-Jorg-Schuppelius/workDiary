<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : work_digest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Tageskurzfassung des Arbeitsvorrats per Mail (Feature 179, MVP-2057).
return [
    'mail' => [
        'subject' => 'Su cola de trabajo del :date: :count abiertos',
        'title' => 'Su cola de trabajo del :date',
        'greeting' => 'Buenos días, :name:',
        'intro' => '{0} ahora mismo no le espera ningún asunto en la cola de trabajo.|{1} le espera un asunto en la cola de trabajo.|[2,*] le esperan :count asuntos en la cola de trabajo.',
        'sources' => 'Por fuente',
        'source' => 'Fuente',
        'count' => 'Cantidad',
        'urgent' => 'Lo más urgente',
        'due' => 'vence el :date',
        'on_behalf_of' => 'en sustitución de :name',
        'action' => 'Abrir la cola de trabajo',
        'footer' => 'Recibe este resumen porque lo activó en su perfil. Puede desactivarlo allí, en «Notificaciones».',
    ],
    'settings' => [
        'enabled' => 'Resumen diario de la cola de trabajo por correo',
        'enabled_hint' => 'Una vez al día: cantidad por fuente y los asuntos más urgentes, solo lo que usted ve en la cola de trabajo.',
        'at' => 'Hora de envío del resumen diario',
        'at_hint' => 'En su hora local. Sin indicación, a las 07:30.',
    ],
];
