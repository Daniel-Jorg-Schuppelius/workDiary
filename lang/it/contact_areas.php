<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : contact_areas.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Ansprechpartner je Bereich und Geburtstage (Feature 217, MVP-2066/2067).
return [
    'title' => 'Referenti per area',
    'subtitle' => 'Aree per la scelta dei destinatari e opzione dei compleanni',
    'notice' => 'Chi è competente per un’area presso un cliente riceve le relative e-mail. Senza persona competente, l’e-mail va al contatto principale.',
    'empty' => 'Ancora nessuna area',
    'empty_hint' => 'Crei aree come contabilità o fatture oppure installi un profilo di settore.',
    'main_contact' => 'Contatto principale (senza area)',
    'field' => [
        'label' => 'Denominazione',
        'key' => 'Chiave',
        'sort_order' => 'Ordine',
        'is_active' => 'Attiva',
        'areas' => 'Aree',
        'area' => 'Area',
        'birth_date' => 'Data di nascita',
    ],
    'help' => [
        'key' => 'Lettere minuscole, cifre e trattino basso; non modificabile dopo la creazione.',
        'birth_date' => 'Solo per curare il rapporto con il cliente. Riquadro e calendario mostrano il giorno senza l’anno.',
        'area' => 'Il destinatario è il referente di quest’area oppure, se nessuno è competente, il contatto principale.',
    ],
    'action' => [
        'new' => 'Nuova area',
        'edit' => 'Modifica area',
        'submit' => 'Salva',
        'activate' => 'Attiva',
        'deactivate' => 'Disattiva',
    ],
    'flash' => [
        'saved' => 'Area salvata.',
        'activated' => 'Area attivata.',
        'deactivated' => 'Area disattivata.',
        'birthdays_on' => 'Compleanni attivati.',
        'birthdays_off' => 'Compleanni disattivati; date di nascita eliminate per :count clienti e fornitori.',
    ],
    'birthdays' => [
        'title' => 'Compleanni',
        'on' => 'attivata',
        'off' => 'disattivata',
        'purpose' => 'Data di nascita sui referenti e sui clienti come persona, con riquadro e calendario. La disattivazione elimina tutte le date di nascita salvate.',
        'switch_on' => 'Attiva',
        'switch_off' => 'Disattiva',
        'confirm_off' => 'Disattivare i compleanni? Tutte le date di nascita salvate dell’organizzazione verranno eliminate.',
        'event' => 'Compleanno: :name (:party)',
        'event_self' => 'Compleanno: :name',
        'day_format' => 'ddd D MMMM',
        'widget' => [
            'title' => 'Compleanni di questa settimana',
            'description' => 'Compleanni dei referenti e dei clienti di questa settimana, senza l’anno.',
            'count' => 'Compleanni',
            'empty' => 'Questa settimana nessuno compie gli anni.',
        ],
    ],
    'cockpit' => [
        'title' => 'Referenti per area',
        'none' => 'Nessuna persona raggiungibile',
        'fallback' => 'Contatto principale',
    ],
    'export' => [
        'column' => 'Referenti per area',
    ],
];
