<?php
/*
 * Created on   : Thu Aug 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : circular.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

return [
    'title' => 'Circolari',
    'subtitle' => 'Comunicazioni commerciali a un gruppo filtrato di clienti',
    'empty' => 'Nessuna circolare creata finora.',
    'empty_recipients' => 'Nessun destinatario registrato.',
    'created' => 'Circolare creata.',
    'sent' => 'Invio avviato — viene eseguito in background; lo stato compare per destinatario nell’elenco di prova.',
    'already_sent' => 'Questa circolare è già stata inviata.',
    'no_recipients' => 'Il filtro selezionato non corrisponde ad alcun cliente.',
    'mandatory_short' => 'Comunicazione obbligatoria',
    'portal_short' => 'Visibile nel portale',
    'no_email' => 'nessun indirizzo e-mail',
    'confirm_send' => 'Inviare ora la circolare a :count destinatari?',
    'body_hint' => 'Segnaposto: :firma, :kunde, :ansprechpartner',
    'attachment_hint' => 'Facoltativo: un file allegato a ogni e-mail.',
    'template' => [
        'heading' => 'Modelli',
        'save' => 'Salva come modello',
        'saved' => 'Modello salvato.',
        'use' => 'Crea dal modello',
        'based_on' => 'Basato sul modello «:subject».',
        'attachments' => 'Ripresi dal modello: :names',
        'not_sendable' => 'Un modello non viene inviato: crei una circolare a partire da esso.',
    ],
    'mandatory_hint' => 'Le comunicazioni obbligatorie raggiungono anche i clienti che hanno rifiutato gli invii collettivi — solo per informazioni previste dalla legge.',
    'portal_hint' => 'La comunicazione compare anche nel portale clienti.',

    'audience' => [
        'heading' => 'Destinatari (:count)',
    ],

    'approved' => 'Circolare approvata.',
    'approved_by' => 'Approvata da :name',
    'approval_pending' => 'Approvazione in sospeso',

    'error' => [
        'approval_missing' => 'L’invio richiede l’approvazione di una seconda persona.',
        'approval_self' => 'Chi ha creato la circolare non può approvarla da solo.',
    ],

    'action' => [
        'approve' => 'Approva',
        'create' => 'Crea circolare',
        'save_draft' => 'Salva come bozza',
        'send' => 'Invia',
        'show' => 'Visualizza',
    ],

    'column' => [
        'subject' => 'Oggetto',
        'status' => 'Stato',
        'recipients' => 'Destinatari',
        'skipped' => 'Non raggiunti',
        'sent_at' => 'Inviata il',
        'customer' => 'Cliente',
        'email' => 'E-mail',
    ],

    'field' => [
        'attachment' => 'Allegato',
        'body' => 'Testo',
        'is_mandatory' => 'Comunicazione obbligatoria',
        'portal_notice' => 'Mostra nel portale clienti',
    ],

    'filter' => [
        'search' => 'Ricerca',
        'city' => 'Città',
        'zip_prefix' => 'Il CAP inizia con',
        'zip_hint' => 'ad es. 30 per la zona di Hannover',
        'with_active_projects' => 'solo clienti con un progetto attivo',
    ],

    'status' => [
        'draft' => 'Bozza',
        'sending' => 'invio in corso',
        'sent' => 'inviata',
    ],

    'recipient_status' => [
        'pending' => 'in sospeso',
        'sent' => 'consegnata',
        'skipped' => 'saltato',
        'failed' => 'non riuscito',
    ],

    'reason' => [
        'no_email' => 'nessun indirizzo e-mail registrato',
    ],

    // Phase 206: benannte Verteiler, Bereich und formatierter Text (Feature 119, MVP-2068).
    'list' => [
        'heading' => 'Liste di distribuzione',
        'field' => 'Lista di distribuzione',
        'none' => 'senza lista di distribuzione (filtri sotto)',
        'hint' => 'Una lista di distribuzione porta filtri, clienti aggiunti ed esclusi e l’area; la circolare la adotta al salvataggio.',
        'name' => 'Nome',
        'included' => 'Includere inoltre',
        'included_hint' => 'Clienti che appartengono alla lista indipendentemente dai filtri. Senza filtri formano da soli la cerchia.',
        'excluded' => 'Escludere',
        'excluded_hint' => 'Questi clienti non ricevono mai circolari tramite questa lista.',
        'count' => ':count destinatari',
        'new' => 'Nuova lista di distribuzione',
        'edit' => 'Modifica lista di distribuzione',
        'delete' => 'Elimina lista di distribuzione',
        'delete_confirm' => 'Eliminare la lista di distribuzione? Le circolari già create mantengono i loro destinatari.',
        'saved' => 'Lista di distribuzione salvata.',
        'deleted' => 'Lista di distribuzione eliminata.',
        'empty' => 'Nessuna lista di distribuzione creata finora.',
        'from' => 'Lista di distribuzione: :name',
    ],
    'area' => [
        'field' => 'Destinatario per cliente',
        'main' => 'Contatto principale',
        'hint' => 'Con un’area riceve l’e-mail il referente competente; senza, il contatto principale.',
        'shown' => 'Area: :area',
    ],
    'body_html_hint' => 'Grassetto, corsivo, elenchi e link. Segnaposto: :firma, :kunde, :ansprechpartner',
    'insert' => [
        'company' => 'Azienda',
        'customer' => 'Cliente',
        'contact' => 'Referente',
    ],
];
