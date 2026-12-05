<?php
/*
 * Created on   : Tue Nov 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : time-correction.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    // Auftrag einer Zeitbuchung im Korrekturantrag (MVP-1552).
    'order' => [
        'none' => '— senza ordine —',
        'current' => 'attuale',
    ],
    // Feldnamen der Ansicht, wo der allgemeine Feldname etwas anderes sagt.
    'field' => [
        'activity_type' => 'Tipo di attività',
        'diary_entry_id' => 'Ordine',
        'source' => 'Origine',
    ],
    // Änderungen des Antrags als Formularfelder (MVP-1973).
    'items' => [
        'title' => 'Modifiche',
        'count' => 'Modifiche (:n)',
        'add' => 'Aggiungi modifica',
        'remove' => 'Rimuovi modifica',
        'intro' => 'Scelga che cosa va corretto. Quando modifica una voce, i campi mostrano già i valori attuali; viene salvato solo ciò che Lei cambia.',
        'kind' => 'Tipo di voce',
        'no_targets' => 'In questo giorno non c’è alcuna voce.',
        'end_date' => 'Termina il',
        'duration' => 'Durata in minuti (senza orari)',
        'no_project' => '— senza progetto —',
        'billable_default' => 'Valore predefinito del progetto',
        'zone_note' => 'Orari nell’ora locale di :name (:zone).',
    ],
    'locked_days' => 'Mese bloccato: :days. La richiesta può essere applicata solo dopo la riapertura del mese.',
    'error' => [
        'no_items' => 'Una richiesta di correzione richiede almeno una modifica.',
        'no_change' => 'Non ha modificato nulla.',
        'target_required' => 'Scelga la voce.',
        'target_missing' => 'Questa voce non esiste per la persona scelta.',
        'times_or_duration' => 'Indichi un inizio e una fine oppure una durata.',
        'no_such_time' => 'Questo orario non esiste in quel giorno (cambio dell’ora).',
        'not_available' => 'Questa scelta non è possibile per «:field».',
        'foreign_owner' => 'Le correzioni valgono solo per la persona interessata.',
        'foreign_reference' => '«:field» fa riferimento a un record sconosciuto.',
        'field_not_allowed' => 'Il campo «:field» non può essere modificato con una correzione.',
        'field_missing' => 'Manca il campo «:field».',
        'invalid_action' => 'Azione «:action» non valida.',
    ],
    // Eigene Stempelung korrigieren, auch offline (MVP-1595).
    'attendance' => [
        'title' => 'Correggere la timbratura',
        'action' => 'Correggere la timbratura',
        'submit' => 'Invia correzione',
        'intro' => 'La correzione segue l’iter di approvazione come richiesta; se la Sua organizzazione consente l’autocorrezione, vale subito. Senza connessione viene salvata sul dispositivo e trasmessa al contatto successivo.',
        'span' => 'Inizio e fine',
        'reason' => 'Motivazione',
        'reason_placeholder' => 'Almeno :min caratteri, ad es. «dimenticato di timbrare l’uscita»',
        'changed' => 'La timbratura è stata modificata nel frattempo: riapra la finestra di dialogo.',
        'applied' => 'Timbratura corretta.',
        'submitted' => 'Correzione inviata per l’approvazione.',
    ],
];
