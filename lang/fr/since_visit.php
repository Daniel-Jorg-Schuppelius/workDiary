<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : since_visit.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// „Neu seit letztem Öffnen“ (Feature 213, MVP-2055).
return [
    'title' => 'Nouveau depuis votre dernière visite',
    'basis' => [
        'visit' => 'Nouveau depuis votre dernière visite le :date',
        'order' => 'Nouveau depuis la clôture de la dernière commande le :date',
        'default' => 'Nouveau au cours des :days derniers jours',
        'days' => 'Nouveau au cours des :days derniers jours',
    ],
    'choice' => [
        'label' => 'Période',
        'visit' => 'Depuis la dernière visite',
        'days' => ':days jours',
    ],
    'empty' => 'Rien de nouveau depuis.',
    'more' => 'et :count de plus',
    'own_hidden' => 'Vos propres entrées sont masquées.',
    'group' => [
        'orders' => 'Commandes',
        'mails' => 'E-mails attribués',
        'notes' => 'Notes de communication',
        'documents' => 'Documents',
        'portal' => 'Portail client',
        'activity' => 'Modifications',
    ],
    'order' => [
        'created' => 'Nouvelle commande : :order',
        'completed' => 'Clôturée : :order',
    ],
    'portal_reply' => 'Réponse dans le portail client à :intake',
];
