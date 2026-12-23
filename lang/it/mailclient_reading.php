<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_reading.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'body' => [
        'heading' => 'Messaggio',
        'show_text' => 'Solo testo',
        'show_html' => 'Mostra formattato',
        'frame_title' => 'Contenuto del messaggio, visualizzato in modo isolato',
        'html_hint' => 'Immagini esterne, script e moduli sono bloccati.',
        'html_omitted' => 'La versione formattata è troppo grande; viene mostrato il testo.',
        'text_truncated' => 'Il testo è molto lungo ed è stato accorciato.',
        'empty' => 'Questo messaggio non contiene testo.',
        'unavailable' => 'Non è stato possibile caricare il testo.',
        'gone' => 'Il messaggio non compare più nella casella di posta.',
    ],
    'failure' => [
        'account_inactive' => 'La casella di posta è in pausa, disconnessa o richiede un nuovo accesso; i nuovi contenuti verranno caricati solo dopo.',
    ],
    'attachments' => [
        'heading' => 'Allegati',
        'inline' => 'incorporato',
        'type' => 'File :type',
        'no_type' => 'File senza estensione',
        'size_unknown' => 'Dimensione sconosciuta',
        'misleading' => 'Nome ingannevole: il file è di tipo :type.',
        'unchecked' => 'Questo tipo di file non viene verificato e viene scaricato solo come .bin.',
        'too_large' => 'L’allegato supera :max e non verrà caricato.',
        'open' => 'Visualizza',
        'download' => 'Scarica',
        'preview_heading' => 'Anteprima: :name',
        'preview_close' => 'Chiudi anteprima',
    ],
    'thread' => [
        'heading' => 'Messaggi correlati',
        'hint' => 'Associati tramite i riferimenti di risposta dei messaggi, non tramite l’oggetto.',
    ],
    'flash' => [
        'download_failed' => 'Non è stato possibile caricare l’allegato: :reason',
        'attachment_gone' => 'Il provider non ha trovato l’allegato. Il messaggio viene ricaricato.',
    ],
];
