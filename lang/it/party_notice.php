<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : party_notice.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Hinweise an Kunde und Lieferant (Feature 213, MVP-2054).
return [
    'title' => 'Avvisi',
    'aria' => 'Avvisi su :party',
    'action' => [
        'create' => 'Aggiungi avviso',
        'edit' => 'Modifica avviso',
        'delete' => 'Elimina',
        'acknowledge' => 'Ho capito',
        'expired' => 'Scaduti (:count)',
    ],
    'confirm' => [
        'delete' => 'Eliminare davvero l\'avviso? Verranno eliminate anche le conferme.',
    ],
    'field' => [
        'level' => 'Livello',
        'level_hint' => '«Stop» chiede a ogni persona di confermare «Ho capito» una volta al giorno; non viene bloccato nulla.',
        'body' => 'Avviso',
        'body_hint' => 'Breve e oggettivo, ad esempio «Solo per iscritto». Compare sulla controparte e sulle sue pratiche, mai nel portale clienti.',
        'valid_until' => 'Valido fino al',
        'valid_until_hint' => 'Vuoto significa senza scadenza. Dal giorno successivo l\'avviso non compare più.',
    ],
    'valid_until' => 'valido fino al :date',
    'version' => 'Versione :version',
    'acknowledged_by_you' => 'Confermato da Lei oggi alle :time',
    'needs_acknowledgement' => 'La preghiamo di confermare questo avviso con «Ho capito».',
    'acknowledgements' => [
        'title' => 'Conferme',
        'empty' => 'Ancora nessuna conferma.',
        'row' => ':name · :at · versione :version',
    ],
    'flash' => [
        'created' => 'Avviso aggiunto.',
        'updated' => 'Avviso salvato.',
        'deleted' => 'Avviso eliminato.',
        'acknowledged' => 'Avviso confermato.',
    ],
    'briefing' => [
        'title' => 'Da tenere presente: :party',
        'eyebrow' => 'Avvisi e novità',
        'notices' => 'Avvisi',
    ],
    'expired' => [
        'title' => 'Avvisi scaduti',
        'hint' => 'Gli avvisi scaduti non compaiono più da nessuna parte. Prolunghi la scadenza o elimini l\'avviso.',
        'empty' => 'Nessun avviso scaduto.',
    ],
    'demo' => [
        'stop' => 'Nessun lavoro prima del saldo della fattura aperta (demo).',
        'warning' => 'Contattare solo per iscritto, per favore (demo).',
    ],
    // Auskunft nach Art. 15 DSGVO (Phase 206).
    'privacy' => [
        'title' => 'Avvisi e visite',
        'family' => [
            'notices' => 'Avvisi',
            'acknowledgements' => 'Avvisi confermati',
            'visits' => 'Clienti, fornitori e ordini aperti di recente',
        ],
        'column' => [
            'level' => 'Livello',
            'body' => 'Avviso',
            'valid_until' => 'Valido fino al',
            'version' => 'Versione',
            'created_at' => 'Creato il',
            'updated_at' => 'Modificato il',
            'acknowledged_at' => 'Confermato il',
            'party' => 'Cliente o fornitore',
            'subject' => 'Record',
            'visited_at' => 'Ultima apertura il',
            'previous_visited_at' => 'Apertura precedente il',
        ],
    ],
];
