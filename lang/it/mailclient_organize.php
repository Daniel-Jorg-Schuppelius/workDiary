<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_organize.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'kind' => [
        'local' => 'Solo qui',
        'provider' => 'Presso il provider',
    ],

    'field' => [
        'name' => 'Nome',
        'color' => 'Colore',
        'kind' => 'Tipo',
        'categories' => 'Categorie',
    ],

    'action' => [
        'categories' => 'Categorie',
        'manage' => 'Gestisci categorie',
        'favorite_folder' => 'Aggiungi cartella ai preferiti',
        'unfavorite_folder' => 'Rimuovi cartella dai preferiti',
        'favorite_account' => 'Aggiungi casella ai preferiti',
        'unfavorite_account' => 'Rimuovi casella dai preferiti',
        'save_search' => 'Salva come cartella di ricerca',
        'search_everywhere' => 'Cerca in tutti i contenuti',
    ],

    'scope' => [
        'all_accounts' => 'Tutte le caselle',
        'all_folders' => 'Tutte le cartelle',
    ],

    'filter' => [
        'category' => 'Categoria',
        'any_category' => 'Tutte le categorie',
    ],

    'shortcuts' => [
        'label' => 'Preferiti e cartelle di ricerca',
        'unread' => ':count non letti',
        'manage' => 'Gestisci cartelle di ricerca',
    ],

    'linked' => [
        'more' => '+:count altri',
    ],

    'panel' => [
        'title' => 'Categorie',
        'change' => 'Modifica',
    ],

    'assign' => [
        'title' => 'Assegna categorie',
        'submit' => 'Salva',
        'group' => 'Categorie di questa casella',
        'hint' => 'Le categorie «Presso il provider» vengono impostate anche nella casella del provider e valgono solo dopo la sua conferma.',
        'empty' => 'Questa casella non ha ancora categorie.',
    ],

    'categories' => [
        'title' => 'Categorie',
        'back' => 'Torna alla casella',
        'hint' => [
            'local' => 'Le categorie valgono solo per questa casella e sono visibili a tutte le persone che la leggono. Il provider di questa casella non gestisce categorie; restano qui.',
            'provider' => 'Le categorie valgono solo per questa casella e sono visibili a tutte le persone che la leggono. Le categorie «Presso il provider» sono allineate con il provider e compaiono anche in altri programmi; il loro nome non si può modificare qui.',
        ],
        'column' => [
            'name' => 'Categoria',
            'kind' => 'Tipo',
            'usage' => 'Messaggi',
            'actions' => 'Azioni',
        ],
        'action' => [
            'add' => 'Aggiungi categoria',
            'edit' => 'Modifica categoria :name',
            'delete' => 'Elimina categoria :name',
            'delete_short' => 'Elimina',
        ],
        'confirm' => [
            'delete' => 'Eliminare la categoria «:name»? Verrà rimossa da tutti i messaggi.',
        ],
        'empty' => [
            'title' => 'Ancora nessuna categoria',
            'text' => 'Aggiunga categorie per ordinare i messaggi di questa casella.',
        ],
    ],

    'category' => [
        'create_title' => 'Aggiungi categoria',
        'edit_title' => 'Modifica categoria',
        'submit' => 'Salva',
        'group' => 'Categoria',
        'provider_name_hint' => 'Il nome proviene dal provider e si può modificare solo lì.',
        'kind_hint' => '«Presso il provider» compare anche negli altri programmi che leggono questa casella.',
    ],

    'error' => [
        'name' => 'Indichi un nome.',
        'duplicate' => 'In questa casella esiste già una categoria con questo nome.',
        'limit' => 'Questa casella ha raggiunto il numero massimo di categorie.',
        'provider_rename' => 'Le categorie del provider si possono rinominare solo presso il provider.',
        'provider_unsupported' => 'Il provider di questa casella non gestisce categorie.',
        'in_use' => 'La categoria è ancora assegnata a messaggi presso il provider. La rimuova prima lì.',
        'inactive' => 'La casella è in pausa o scollegata; al momento le categorie del provider non si possono modificare.',
        'provider_unavailable' => 'Il provider di questa casella al momento non è raggiungibile.',
        'gone' => 'Il messaggio non è più disponibile oppure Lei non può più modificarlo.',
        'provider' => 'Il provider ha rifiutato la modifica: :error',
    ],

    'flash' => [
        'created' => 'Categoria aggiunta.',
        'updated' => 'Categoria salvata.',
        'deleted' => 'Categoria eliminata.',
        'assigned' => 'Categorie salvate.',
        'favorite_added' => 'Aggiunto ai preferiti.',
        'favorite_removed' => 'Rimosso dai preferiti.',
    ],

    'search' => [
        'label' => 'E-mail',
    ],
];
