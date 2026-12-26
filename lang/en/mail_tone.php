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
    'label' => 'Tone light',
    'badge' => 'Tone: :level',
    'source' => [
        'ai' => 'Assessed by AI',
        'keywords' => 'Detected by keywords',
    ],
    'reason' => [
        'cancellation' => 'The e-mail mentions a cancellation or withdrawal.',
        'legal' => 'The e-mail mentions a lawyer, a court or legal action.',
        'authority' => 'The e-mail mentions enforcement, seizure or a deadline set by an authority.',
        'complaint' => 'The e-mail contains a complaint.',
        'urgency' => 'The e-mail presses for urgency.',
        'waiting' => 'The e-mail follows up on or reminds of a pending reply.',
    ],
    'notification' => [
        'red_title' => 'Red tone light in the mail inbox',
        'red' => 'An e-mail has arrived in mailbox “:mailbox” that suggests anger, a cancellation or a deadline.',
    ],
    'digest' => [
        'title' => 'E-mails with a yellow tone light',
        'more' => '… and :count more',
    ],
    'settings' => [
        'action' => 'Tone light',
        'title' => 'Tone light for incoming e-mails',
        'legend' => 'Assessment',
        'enabled' => 'Assess the tone of incoming e-mails',
        'description' => 'Every new e-mail in the inbox receives a light: green for routine, yellow for follow-ups or impatience, red for anger, cancellation, a lawyer or a deadline set by an authority. The light applies only to the individual e-mail, never to the customer.',
        'hint' => 'The assessment uses the AI capability “Mail intake: tone light” and the AI routing by content. Without a suitable AI connection, with an exhausted budget or during an outage, keywords decide; without a match the e-mail gets no light. Red is reported immediately by the notification rule, yellow appears in the daily digest. The e-mail text is not stored for this.',
    ],
    'flash' => [
        'saved' => 'The tone light setting has been saved.',
    ],
];
