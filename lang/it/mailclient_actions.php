<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_actions.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'action' => [
        'read' => 'Segna come letto',
        'unread' => 'Segna come non letto',
        'flag' => 'Contrassegna',
        'unflag' => 'Rimuovi contrassegno',
        'archive' => 'Archivia',
        'trash' => 'Sposta nel cestino',
        'move' => 'Sposta …',
    ],
    'bulk' => [
        'selected' => ':n messaggi selezionati',
    ],
    'done' => [
        'read' => '{1} Il messaggio è segnato come letto.|[2,*] :count messaggi sono segnati come letti.',
        'unread' => '{1} Il messaggio è segnato come non letto.|[2,*] :count messaggi sono segnati come non letti.',
        'flag' => '{1} Il messaggio è contrassegnato.|[2,*] :count messaggi sono contrassegnati.',
        'unflag' => '{1} Il contrassegno è rimosso.|[2,*] Il contrassegno è rimosso da :count messaggi.',
        'archive' => '{1} Il messaggio è archiviato.|[2,*] :count messaggi sono archiviati.',
        'trash' => '{1} Il messaggio è nel cestino.|[2,*] :count messaggi sono nel cestino.',
        'move' => '{1} Il messaggio è spostato.|[2,*] :count messaggi sono spostati.',
    ],
    'awaiting_sync' => '{1} Compare nella cartella di destinazione dopo il prossimo recupero; il recupero è avviato.|[2,*] :count di essi compaiono nella cartella di destinazione dopo il prossimo recupero; il recupero è avviato.',
    'stale' => '{1} Un messaggio è stato spostato o rimosso nel frattempo. La vista non era aggiornata; su questo messaggio non è stato modificato nulla.|[2,*] :count messaggi sono stati spostati o rimossi nel frattempo. La vista non era aggiornata; su questi messaggi non è stato modificato nulla.',
    'gone' => '{1} Un messaggio non esiste più presso il fornitore; è stato rimosso dall’elenco.|[2,*] :count messaggi non esistono più presso il fornitore; sono stati rimossi dall’elenco.',
    'not_applied' => '{1} La modifica non è ancora applicata: :reason|[2,*] Per :count messaggi la modifica non è ancora applicata: :reason',
    'reason' => [
        'unsupported_move' => 'Il server di posta non può spostare i messaggi in modo sicuro (manca MOVE o UIDPLUS). Non è stato spostato né eliminato nulla.',
        'unsupported_flags' => 'Il server di posta non mantiene questo contrassegno in modo permanente.',
        'unsupported' => 'Il server di posta non supporta questa azione.',
        'no_folder_archive' => 'Per questa casella di posta non è nota alcuna cartella di archivio.',
        'no_folder_trash' => 'Per questa casella di posta non è noto alcun cestino.',
        'no_folder_target' => 'La cartella di destinazione non esiste più in questa casella di posta.',
        'inactive' => 'La casella di posta non è attiva. La verifichi nella gestione delle caselle di posta.',
        'provider_unavailable' => 'Il fornitore di questa casella di posta non è attivato per la Sua organizzazione.',
        'forbidden' => 'I Suoi diritti su questa casella di posta non sono più sufficienti per questo.',
        'unknown' => 'Il server di posta non ha eseguito l’azione.',
    ],
    'notice' => [
        'inactive' => 'Le azioni saranno di nuovo possibili quando la casella di posta sarà attiva.',
        'provider_unavailable' => 'Le azioni non sono possibili perché il fornitore di questa casella di posta non è attivato per la Sua organizzazione.',
        'move_unsupported' => 'Spostare, archiviare e cestinare non è possibile perché il server di posta non ha confermato uno spostamento sicuro.',
    ],
    'dialog' => [
        'title' => '{1} Sposta messaggio|[2,*] Sposta :count messaggi',
        'target' => 'Cartella di destinazione',
        'hint' => 'Lo spostamento avviene presso il fornitore. Il messaggio resta conservato e può essere spostato di nuovo.',
        'submit' => 'Sposta',
        'no_targets' => 'In questa casella di posta non c’è nessun’altra cartella.',
    ],
    'error' => [
        'target' => 'Scelga una cartella di questa casella di posta.',
    ],
];
