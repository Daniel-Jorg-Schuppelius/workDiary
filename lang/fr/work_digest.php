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
        'subject' => 'Votre file de travail du :date : :count en cours',
        'title' => 'Votre file de travail du :date',
        'greeting' => 'Bonjour :name,',
        'intro' => '{0} aucun dossier ne vous attend actuellement dans la file de travail.|{1} un dossier vous attend dans la file de travail.|[2,*] :count dossiers vous attendent dans la file de travail.',
        'sources' => 'Par source',
        'source' => 'Source',
        'count' => 'Nombre',
        'urgent' => 'Les plus urgents',
        'due' => 'échéance :date',
        'on_behalf_of' => 'en remplacement de :name',
        'action' => 'Ouvrir la file de travail',
        'footer' => 'Vous recevez ce résumé parce que vous l’avez activé dans votre profil. Vous pouvez le désactiver sous « Notifications ».',
    ],
    'settings' => [
        'enabled' => 'Résumé quotidien de la file de travail par e-mail',
        'enabled_hint' => 'Une fois par jour : nombre par source et les dossiers les plus urgents — uniquement ce que vous voyez dans la file de travail.',
        'at' => 'Heure d’envoi du résumé quotidien',
        'at_hint' => 'Dans votre heure locale. Sans indication à 07:30.',
    ],
];
