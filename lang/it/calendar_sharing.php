<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : calendar_sharing.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'level' => [
        'availability' => 'Solo disponibilità',
        'read' => 'Leggere i dettagli',
        'edit' => 'Modificare',
    ],
    'level_hint' => [
        'availability' => 'Vede solo quando Lei è occupato — senza titolo, luogo né partecipanti.',
        'read' => 'Vede i Suoi appuntamenti con titolo, luogo e partecipanti. Gli appuntamenti privati restano «occupato».',
        'edit' => 'Può inoltre creare e modificare appuntamenti nel Suo calendario. Gli appuntamenti privati restano «occupato».',
    ],
    'busy' => 'Occupato',
    'busy_of' => 'Occupato · :name',
    'conflict' => 'Nel frattempo qualcun altro ha modificato l’appuntamento. Chiuda la finestra di dialogo e riapra l’appuntamento per vedere lo stato attuale.',
    'page' => [
        'subtitle' => 'I Suoi appuntamenti, i calendari condivisi, la reperibilità, il servizio di emergenza e le scadenze a colpo d’occhio.',
    ],
    'layer' => [
        'label' => 'Calendari',
        'own' => 'I miei appuntamenti',
        'duty' => 'Turni di servizio',
        'modules' => 'Scadenze',
    ],
    'legend' => [
        'own' => 'I miei appuntamenti',
        'shared' => 'Calendari condivisi',
    ],
    'action' => [
        'new_appointment' => 'Appuntamento',
        'shares' => 'Condividi calendario',
        'edit' => 'Modifica',
        'cancel' => 'Annulla appuntamento',
        'delete' => 'Elimina',
    ],
    'flash' => [
        'created' => 'Appuntamento creato.',
        'updated' => 'Appuntamento salvato.',
        'cancelled' => 'Appuntamento annullato.',
        'deleted' => 'Appuntamento eliminato.',
        'shared' => 'Calendario condiviso con :name.',
        'share_updated' => 'Condivisione per :name modificata.',
        'revoked' => 'Condivisione per :name revocata.',
    ],
    'error' => [
        'owner' => 'Non può inserire appuntamenti in questo calendario.',
        'grantee' => 'Questa persona non può ricevere il calendario.',
        'room' => 'Questa sala non esiste o non è prenotabile.',
        'room_private' => 'Un appuntamento privato non prenota sale: l’occupazione delle sale non mostra gli appuntamenti privati. Togliete «Privato» o lasciate vuota la sala.',
        'room_series' => 'Solo un singolo appuntamento può prenotare una sala. Per una serie con sala create un evento.',
    ],
    'field' => [
        'title' => 'Titolo',
        'description' => 'Descrizione',
        'period' => 'Periodo',
        'started_at' => 'Inizio',
        'ended_at' => 'Fine',
        'is_all_day' => 'Tutto il giorno',
        'is_all_day_hint' => 'Vale per le giornate intere dall’inizio alla fine nel fuso orario dell’appuntamento.',
        'is_private' => 'Privato',
        'is_private_hint' => 'Gli altri vedono solo «occupato» — anche gli amministratori e le persone con una condivisione. Gli appuntamenti privati non vengono inviati a nessun calendario collegato.',
        'timezone' => 'Fuso orario',
        'category_id' => 'Categoria',
        'recurrence_rule' => 'Ricorrenza (iCal RRULE)',
        'recurrence_rule_hint' => 'Facoltativo, ad es. FREQ=WEEKLY;BYDAY=MO per ogni lunedì.',
        'series_until' => 'Serie fino al',
        'owner' => 'Calendario',
        'owner_self' => 'Il mio calendario',
        'room_id' => 'Sala',
        'room_id_hint' => 'Facoltativo. Prenota la sala per la durata dell’appuntamento; se è già occupata, non viene salvato nulla.',
        'rooms_fixed' => 'Le sale di questo appuntamento si gestiscono nell’evento.',
        'cancel_reason' => 'Motivo dell’annullamento',
        'grantee' => 'Persona',
        'level' => 'Condivisione',
    ],
    'dialog' => [
        'eyebrow' => 'Calendario',
        'title_create' => 'Nuovo appuntamento',
        'title_edit' => 'Modifica appuntamento',
        'create' => 'Crea',
        'save' => 'Salva',
        'group_appointment' => 'Appuntamento',
        'group_series' => 'Serie',
        'occurrence_hint' => 'Questo appuntamento fa parte di una serie. Le modifiche valgono solo per questo singolo appuntamento.',
        'series_hint' => 'Questo è il primo appuntamento di una serie. Se modifica l’orario o la regola, tutti gli appuntamenti futuri vengono ricreati; gli appuntamenti futuri modificati singolarmente vengono scartati.',
    ],
    'badge' => [
        'private' => 'Privato',
    ],
    'show' => [
        'status' => 'Stato',
        'cancelled' => 'Annullato',
        'series' => 'Serie',
        'occurrence' => 'Appuntamento di una serie',
        'series_master' => 'Primo appuntamento della serie',
        'owner' => 'Calendario di',
        'rooms' => 'Sale',
        'participants' => 'Partecipanti',
    ],
    'confirm' => [
        'cancel' => 'Annullare l’appuntamento?',
        'cancel_series' => 'Annullare la serie? Anche tutti gli appuntamenti futuri della serie verranno annullati.',
        'delete' => 'Eliminare l’appuntamento?',
        'delete_series' => 'Eliminare la serie? Anche tutti gli appuntamenti futuri della serie verranno eliminati; quelli passati restano come appuntamenti singoli.',
    ],
    'shares' => [
        'title' => 'Condivisioni del calendario',
        'subtitle' => 'Chi può vedere o modificare il Suo calendario.',
        'back' => 'Torna al calendario',
        'hint' => 'Nessuno oltre a Lei e ai partecipanti vede gli appuntamenti privati — nemmeno con una condivisione. Una condivisione revocata ha effetto immediato.',
        'direction' => [
            'granted' => 'Condiviso da me',
            'received' => 'Condiviso con me',
        ],
        'empty' => 'Nessuna condivisione. Non ha condiviso il Suo calendario con nessuno e nessuno Le ha condiviso un calendario.',
        'column' => [
            'person' => 'Persona',
            'direction' => 'Direzione',
            'level' => 'Condivisione',
            'actions' => 'Azioni',
        ],
        'badge' => [
            'deactivated' => 'Disattivato',
            'until' => 'fino al :date',
            'expired' => 'scaduta',
        ],
        'action' => [
            'add' => 'Condividi',
            'edit' => 'Modifica la condivisione per :name',
            'revoke' => 'Revoca la condivisione per :name',
            'revoke_short' => 'Revoca',
            'open' => 'Apri il calendario di :name',
        ],
        'confirm' => [
            'revoke' => 'Revocare la condivisione per :name? I Suoi appuntamenti scompaiono subito dalla vista calendario di questa persona.',
        ],
        'dialog' => [
            'title_add' => 'Condividi calendario',
            'title_edit' => 'Modifica condivisione',
            'add' => 'Condividi',
            'save' => 'Salva',
            'no_candidates' => 'Non c’è nessun’altra persona con cui possa condividere il calendario.',
        ],
    ],
];
