<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mail_trust.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Echtheitsprüfung eingehender Mails (Feature 214, MVP-2059/2060).
return [
    'label' => 'Autenticità',
    'level' => 'Autenticità: :level',
    'unknown_reason' => 'Motivo sconosciuto',
    'attachment_unknown' => 'Allegato',
    'attachment_blocked' => 'Bloccato',
    'attachment_released' => 'Sbloccato',
    'release_action' => 'Sbloccare',
    'release_confirm' => 'Sbloccare questo allegato nonostante l’avviso? In seguito potrà essere acquisito e scaricato.',
    'iban_tail' => 'IBAN …:last4',
    'iban_state' => [
        'first' => 'Indicate per la prima volta',
        'changed' => 'Nuove da un mittente noto',
        'own_domain' => 'Dal proprio dominio',
        'known' => 'Note',
    ],
    'verify_action' => 'Verificate per telefono',
    'verify_confirm' => 'Ha confermato le coordinate bancarie con il mittente tramite un numero di telefono noto? In seguito saranno considerate note per questo mittente.',
    'flash' => [
        'released' => 'L’allegato è stato sbloccato.',
        'closed' => 'Il caso è già chiuso; gli allegati non possono più essere sbloccati.',
        'not_blocked' => 'Questo allegato non è bloccato.',
        'verified' => 'Le coordinate bancarie sono state contrassegnate come verificate per telefono.',
        'not_verifiable' => 'Queste coordinate bancarie non possono essere contrassegnate qui come verificate.',
    ],
    'group' => 'Verifica di autenticità',
    'field' => [
        'authserv_ids' => 'Identificativo del proprio servizio di verifica (authserv-id)',
        'authserv_ids_hint' => 'Nome con cui il suo server in entrata inizia l’intestazione Authentication-Results, ad es. mx.example.test; separare più nomi con virgole. Senza indicazione nessuna e-mail è considerata confermata. Il server deve aggiungere esso stesso questa riga a ogni e-mail in entrata.',
        'topmost' => 'Accettare la riga di verifica più in alto senza identificativo (Microsoft 365)',
        'topmost_hint' => 'Solo per caselle Microsoft 365: lì la riga di verifica non ha un identificativo. Vale solo per la riga più in alto.',
    ],
    'privacy' => [
        'title' => 'Verifica di autenticità delle e-mail',
        'family' => [
            'fingerprints' => 'Coordinate bancarie indicate nelle e-mail',
            'events' => 'Sblocchi e verifiche',
        ],
        'column' => [
            'sender' => 'Mittente',
            'iban_last4' => 'IBAN (ultime quattro cifre)',
            'first_seen_at' => 'Visto per la prima volta',
            'is_change' => 'Cambio',
            'verified_at' => 'Verificato per telefono il',
            'occurred_at' => 'Momento',
            'event' => 'Azione',
            'sender_domain' => 'Dominio del mittente',
        ],
    ],
    // Phase 206: Weitere eigene Domains (Feature 214, MVP-2082)
    'own_domains' => [
        'action' => 'Domini propri',
        'title' => 'Altri domini propri',
        'legend' => 'Domini della Sua organizzazione',
        'description' => 'Se la Sua organizzazione scrive anche da una seconda estensione (ad esempio «azienda.com» accanto ad «azienda.it»), la inserisca qui. Le e-mail provenienti da lì non vengono più considerate un’imitazione del Suo dominio. Se arrivano da un server esterno o indicano coordinate bancarie, il controllo continua ad avvisare.',
        'field' => 'Domini',
        'hint' => 'Un dominio per riga, ad esempio azienda.com. Non sono ammessi provider di posta gratuita né domini di clienti o fornitori.',
        'detected' => 'Già riconosciuti come propri (caselle in entrata, account di posta condivisi, indirizzo di contatto per le fatture elettroniche): :domains',
        // Phase 209: A — abgeleitete Domains, die auch eine Partei nutzt (MVP-2103)
        'conflicts' => 'Non considerati propri perché li usa anche un cliente o un fornitore: :domains. Se il dominio è Suo, l’indirizzo presso il cliente o il fornitore è probabilmente errato; lo corregga lì.',
        'saved' => 'I domini propri sono stati salvati.',
        'error' => [
            'invalid' => '«:domain» non è un dominio valido.',
            'freemail' => '«:domain» appartiene a un provider di posta gratuita e non può essere un dominio proprio.',
            'party' => '«:domain» è il dominio di un cliente o fornitore e non può essere un dominio proprio.',
            'too_many' => 'Al massimo :max domini.',
        ],
    ],
    // Phase 206: Echtheitsurteil an der Eingangsrechnung (Feature 214, MVP-2096)
    'invoice' => [
        'title' => 'Autenticità dell’e-mail di origine',
        'new_party_untrusted' => 'L\'e-mail con cui è arrivata questa fattura è valutata rossa: indirizzo e IBAN del mittente non vengono precompilati. Inseriteli solo dopo una verifica tramite un canale noto.',
        'checked_at' => 'Verificato il',
        'released_at' => 'Sbloccata per il pagamento',
        'held' => 'L’e-mail con cui è arrivata questa fattura è valutata rossa. Il ciclo di pagamento include la fattura solo quando due persone autorizzate a sbloccare i pagamenti l’hanno sbloccata — una sola se non ce n’è una seconda. Preferibilmente verifichi prima presso il mittente tramite un canale noto.',
        'yellow_hint' => 'L’e-mail con cui è arrivata questa fattura è valutata gialla. È un’indicazione; il pagamento non è bloccato.',
        'released_hint' => 'Valutata rossa e sbloccata per il pagamento. Un nuovo esito rosso la blocca di nuovo.',
        'note' => 'Motivo dello sblocco',
        'note_hint' => 'Ad esempio: richiamato il fornitore al numero noto, mittente e coordinate bancarie confermati.',
        'release_action' => 'Sblocca per il pagamento',
        'release_confirm' => 'Sbloccare la fattura per il pagamento nonostante l’e-mail valutata rossa? Lo sblocco viene registrato nel diario con il Suo nome e il motivo.',
        'badge_released' => 'Autenticità: rossa, sbloccata',
        'open' => 'Verifica autenticità',
        // Phase 209: A — vier Augen (MVP-2098), Prüfung der Bankverbindung (MVP-2099), Urteil über den Datei-Hash (MVP-2100)
        'first_released_at' => 'Primo sblocco',
        'awaiting_second' => ':name ha sbloccato questa versione. Il pagamento resta bloccato finché una seconda persona autorizzata a sbloccare i pagamenti non la sblocca a sua volta.',
        'awaiting_second_self' => 'Lei ha sbloccato questa versione. Il secondo sblocco deve darlo un’altra persona autorizzata a sbloccare i pagamenti.',
        'release_action_second' => 'Dare il secondo sblocco',
        'sole_hint' => 'Sbloccata da una sola persona: nell’organizzazione non c’è una seconda persona autorizzata a sbloccare i pagamenti.',
        'iban_verified_hint' => 'Sbloccata tramite la verifica telefonica delle coordinate bancarie presso il mittente.',
        'verify_hint' => 'La fattura è rossa solo per le coordinate bancarie (IBAN …:last4). Se le ha confermate presso il mittente tramite un numero di telefono noto, l’annotazione toglie il blocco; un secondo sblocco non è allora necessario.',
        'verify_action' => 'Coordinate bancarie verificate per telefono',
        'verify_confirm' => 'Ha confermato le coordinate bancarie presso il mittente tramite un numero di telefono noto? Da quel momento valgono come note per questo mittente e la fattura è sbloccata per il pagamento.',
        'inherited_hint' => 'Questo file è già arrivato con un’e-mail verificata. L’esito vale anche per questa registrazione; uno sblocco precedente qui non vale.',
        'flash' => [
            'released' => 'La fattura è sbloccata per il pagamento.',
            'stale' => 'L’esito è cambiato nel frattempo. La preghiamo di verificarlo di nuovo.',
            'not_held' => 'Questa fattura non è bloccata per la sua autenticità.',
            'first_released' => 'Il Suo sblocco è registrato. Il pagamento resta bloccato finché una seconda persona autorizzata a sbloccare i pagamenti non la sblocca.',
            'same_person' => 'Lei ha già sbloccato questa versione. Il secondo sblocco deve darlo un’altra persona.',
            'iban_verified' => 'Le coordinate bancarie sono registrate come verificate per telefono e la fattura è sbloccata per il pagamento.',
            'not_verifiable' => 'Il blocco non dipende solo dalle coordinate bancarie; la verifica qui non lo toglie.',
            'inherited' => 'Questo file è già arrivato il :date con un’e-mail (autenticità: :level). La registrazione riprende questo esito; se è rosso, il pagamento richiede un nuovo sblocco.',
            'inherited_count' => ':count di essi sono già arrivati con un’e-mail e ne riprendono l’esito di autenticità.',
        ],
    ],
    // Phase 209: A — Urteil in der Einzelansicht des Mailclients (Feature 214, MVP-2102)
    'mailclient' => [
        'title' => 'Autenticità secondo la ricezione e-mail',
        'hint' => 'L’esito proviene dalla ricezione e-mail dell’organizzazione, che ha verificato la stessa e-mail. Il client di posta non verifica da sé.',
        'open' => 'Apri la pratica',
    ],
];
