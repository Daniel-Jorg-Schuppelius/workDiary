<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_sync.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'provider_imap' => 'IMAP/SMTP',
    'error' => [
        'smtp_sender_identity' => 'Il mittente non corrisponde a questa casella di posta.',
        'smtp_invalid_message' => 'Il messaggio contiene un indirizzo o un identificativo non valido.',
        'smtp_host_rejected' => 'Il server di posta in uscita si trova in una rete bloccata o non è cifrato.',
        'smtp_connect' => 'Il server di posta in uscita non è raggiungibile o il suo certificato non è valido.',
        'smtp_auth' => 'Il server di posta in uscita ha rifiutato l\'accesso. Verifichi nome utente e password.',
        'smtp_sender' => 'Il server di posta in uscita ha rifiutato il mittente.',
        'smtp_recipient' => 'Il server di posta in uscita ha rifiutato un destinatario.',
        'smtp_data' => 'Il server di posta in uscita ha rifiutato la consegna del messaggio.',
        'smtp_message' => 'Il server di posta in uscita ha rifiutato il messaggio.',
        'smtp_unknown' => 'La connessione si è interrotta dopo la consegna. Verifichi nella cartella «Posta inviata» se il messaggio è arrivato prima di inviarlo di nuovo.',
    ],
];
