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
    'label' => 'Feu de tonalité',
    'badge' => 'Tonalité : :level',
    'source' => [
        'ai' => 'Évaluation de l’IA',
        'keywords' => 'Détecté par mots-clés',
    ],
    'reason' => [
        'cancellation' => 'L’e-mail parle d’une résiliation ou d’une rétractation.',
        'legal' => 'L’e-mail mentionne un avocat, un tribunal ou des poursuites.',
        'authority' => 'L’e-mail mentionne une exécution forcée, une saisie ou un délai fixé par une autorité.',
        'complaint' => 'L’e-mail contient une réclamation.',
        'urgency' => 'L’e-mail insiste sur l’urgence.',
        'waiting' => 'L’e-mail relance ou rappelle une réponse attendue.',
    ],
    'notification' => [
        'red_title' => 'Feu de tonalité rouge dans l’entrée e-mail',
        'red' => 'Un e-mail est arrivé dans la boîte « :mailbox » qui laisse supposer du mécontentement, une résiliation ou un délai.',
    ],
    'digest' => [
        'title' => 'E-mails avec un feu de tonalité jaune',
        'more' => '… et :count de plus',
    ],
    'settings' => [
        'action' => 'Feu de tonalité',
        'title' => 'Feu de tonalité des e-mails entrants',
        'legend' => 'Évaluation',
        'enabled' => 'Évaluer la tonalité des e-mails entrants',
        'description' => 'Chaque nouvel e-mail de l’entrée reçoit un feu : vert pour la routine, jaune pour une relance ou de l’impatience, rouge pour du mécontentement, une résiliation, un avocat ou le délai d’une autorité. Le feu ne vaut que pour l’e-mail concerné, jamais pour le client.',
        'hint' => 'L’évaluation utilise la capacité d’IA « Réception des e-mails : feu de tonalité » et l’aiguillage selon le contenu. Sans connexion d’IA adaptée, avec un budget épuisé ou en cas de panne, les mots-clés décident ; sans correspondance, l’e-mail reste sans feu. Le rouge est signalé immédiatement par la règle de notification, le jaune figure dans le résumé quotidien. Le texte de l’e-mail n’est pas enregistré à cet effet.',
    ],
    'flash' => [
        'saved' => 'Le réglage du feu de tonalité a été enregistré.',
    ],
];
