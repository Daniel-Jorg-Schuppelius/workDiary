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
        'subject' => 'La Sua coda di lavoro del :date: :count aperti',
        'title' => 'La Sua coda di lavoro del :date',
        'greeting' => 'Buongiorno :name,',
        'intro' => '{0} al momento nessuna pratica La attende nella coda di lavoro.|{1} una pratica La attende nella coda di lavoro.|[2,*] :count pratiche La attendono nella coda di lavoro.',
        'sources' => 'Per fonte',
        'source' => 'Fonte',
        'count' => 'Numero',
        'urgent' => 'Le più urgenti',
        'due' => 'scadenza :date',
        'on_behalf_of' => 'in sostituzione di :name',
        'action' => 'Aprire la coda di lavoro',
        'footer' => 'Riceve questo riepilogo perché lo ha attivato nel Suo profilo. Può disattivarlo lì, alla voce «Notifiche».',
    ],
    'settings' => [
        'enabled' => 'Riepilogo giornaliero della coda di lavoro via e-mail',
        'enabled_hint' => 'Una volta al giorno: numero per fonte e le pratiche più urgenti — solo ciò che Lei vede nella coda di lavoro.',
        'at' => 'Orario di invio del riepilogo giornaliero',
        'at_hint' => 'Nella Sua ora locale. Senza indicazione alle 07:30.',
    ],
];
