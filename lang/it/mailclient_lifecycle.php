<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_lifecycle.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'cause' => [
        'server_changed' => 'Server o utente modificato',
        'offboarding' => 'Uscita di un membro',
        'handover' => 'Passaggio di consegne dopo un’uscita',
    ],
    'offboarding' => [
        'handover' => '{1} Una casella condivisa senza altro gestore|[2,*] :count caselle condivise senza altro gestore',
    ],
    'diagnostics' => [
        'title' => 'Diagnostica',
        'title_account' => 'Diagnostica: :name',
        'overview_title' => 'Diagnostica delle caselle',
        'subtitle' => 'Stato operativo di tutte le caselle senza contenuto dei messaggi',
        'back' => 'Caselle di posta',
        'empty' => 'Nessuna casella ancora collegata',
        'no_content_note' => 'La diagnostica non mostra contenuti dei messaggi, indirizzi né credenziali.',
        'section' => [
            'sync' => 'Recupero',
            'queue' => 'Coda',
            'cache' => 'Cache',
            'network' => 'Server e rete',
            'errors' => 'Ultimi errori',
            'journal' => 'Cronologia nel periodo selezionato',
        ],
        'field' => [
            'last_synced' => 'Ultimo recupero riuscito',
            'next_run' => 'Prossimo recupero',
            'interval' => 'Cadenza',
            'last_error' => 'Ultimo errore',
            'paused_at' => 'In pausa dal',
            'disconnected_at' => 'Scollegata dal',
            'initial_sync' => 'Primo recupero',
            'sent_copy_pending' => 'Copia in «Inviati» in sospeso',
            'sent_copy_failed' => 'Copia in «Inviati» non riuscita',
            'folders' => 'Cartelle',
            'messages' => 'Messaggi',
            'removed' => 'Rimossi presso il provider',
            'bodies' => 'Testi caricati',
            'attachments' => 'Elenchi allegati',
            'drafts' => 'Bozze',
            'open_handlings' => 'Lavorazioni aperte',
            'oldest' => 'Messaggio più vecchio',
            'provider' => 'Provider',
            'certificate' => 'Verifica del certificato',
            'private_network' => 'Rete interna',
            'token_expires' => 'Accesso valido fino al',
            'grant_holder' => 'Accesso eseguito da',
        ],
        'next_run_none' => 'Nessun recupero in questo stato',
        'next_run_due' => 'Alla prossima cadenza',
        'interval' => 'Ogni :minutes minuti',
        'backoff' => '{1} Dopo un errore: tra :minutes minuti|[2,*] Dopo :count errori consecutivi: tra :minutes minuti',
        'of_limit' => ':value su :limit',
        'limits' => 'Limiti: messaggi :message_days giorni, testi caricati :body_days giorni, messaggi rimossi presso il provider :removed_days giorni, caselle scollegate :disconnected_days giorni; allegati fino a :attachment per recupero.',
        'server' => [
            'imap' => 'Posta in arrivo (IMAP)',
            'smtp' => 'Posta in uscita (SMTP)',
        ],
        'provider_managed' => 'Server e accesso sono gestiti dal provider',
        'certificate_always' => 'Sempre attiva',
        'private_network_on' => 'Consentita per questa casella',
        'private_network_off' => 'Non consentita',
        'private_network_operator_off' => 'bloccata dal gestore',
        'no_errors' => 'Nessun errore registrato.',
        'column' => [
            'at' => 'Data e ora',
            'source' => 'Operazione',
            'code' => 'Codice',
            'text' => 'Significato',
            'failures' => 'Errori',
            'queue' => 'In sospeso',
        ],
        'source' => [
            'sync' => 'Recupero',
            'test' => 'Test di connessione',
            'send' => 'Invio',
        ],
        'queue_summary' => ':dispatches invio · :copies archiviazione',
        'journal_empty' => 'Nessun evento nel periodo selezionato.',
        'cancelled_dispatches' => '{1} Un invio in attesa annullato|[2,*] :count invii in attesa annullati',
    ],
];
