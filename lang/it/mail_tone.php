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
    'label' => 'Semaforo del tono',
    'badge' => 'Tono: :level',
    'source' => [
        'ai' => 'Valutazione dell’IA',
        'keywords' => 'Rilevato tramite parole chiave',
    ],
    'reason' => [
        'cancellation' => 'L’e-mail parla di disdetta o recesso.',
        'legal' => 'L’e-mail menziona un avvocato, un tribunale o azioni legali.',
        'authority' => 'L’e-mail menziona un’esecuzione, un pignoramento o un termine di un’autorità.',
        'complaint' => 'L’e-mail contiene un reclamo.',
        'urgency' => 'L’e-mail sollecita urgenza.',
        'waiting' => 'L’e-mail sollecita o ricorda una risposta in sospeso.',
    ],
    'notification' => [
        'red_title' => 'Semaforo del tono rosso nella posta in arrivo',
        'red' => 'Nella casella «:mailbox» è arrivata un’e-mail che fa pensare a irritazione, una disdetta o una scadenza.',
    ],
    'digest' => [
        'title' => 'E-mail con semaforo del tono giallo',
        'more' => '… e altre :count',
    ],
    'settings' => [
        'action' => 'Semaforo del tono',
        'title' => 'Semaforo del tono delle e-mail in arrivo',
        'legend' => 'Valutazione',
        'enabled' => 'Valutare il tono delle e-mail in arrivo',
        'description' => 'Ogni nuova e-mail in arrivo riceve un semaforo: verde per la routine, giallo per solleciti o impazienza, rosso per irritazione, disdetta, avvocato o la scadenza di un’autorità. Il semaforo vale solo per la singola e-mail, mai per il cliente.',
        'hint' => 'La valutazione utilizza la funzionalità IA «Posta in arrivo: semaforo del tono» e l’instradamento in base al contenuto. Senza una connessione IA adatta, con il budget esaurito o in caso di guasto decidono le parole chiave; senza corrispondenza l’e-mail resta senza semaforo. Il rosso viene segnalato subito dalla regola di notifica, il giallo compare nel riepilogo giornaliero. Il testo dell’e-mail non viene salvato a tale scopo.',
    ],
    'flash' => [
        'saved' => 'L’impostazione del semaforo del tono è stata salvata.',
    ],
];
