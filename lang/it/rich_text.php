<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : rich_text.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'toolbar' => 'Formattazione',
    'command' => [
        'bold' => 'Grassetto',
        'italic' => 'Corsivo',
        'underline' => 'Sottolineato',
        'bulletList' => 'Elenco puntato',
        'orderedList' => 'Elenco numerato',
        'link' => 'Inserisci link',
        'unlink' => 'Rimuovi link',
        'undo' => 'Annulla',
        'redo' => 'Ripeti',
    ],
    'insert' => 'Inserisci segnaposto …',
    'link' => [
        'label' => 'Destinazione del link: indirizzo https o indirizzo e-mail',
        'apply' => 'Applica',
        'cancel' => 'Annulla',
        'invalid' => 'Sono ammessi solo indirizzi https e indirizzi e-mail.',
    ],
    'error' => [
        'too_complex' => 'Il testo contiene troppe formattazioni o formattazioni troppo annidate. Incollarlo senza formattazione.',
    ],
    'loading' => 'Caricamento dell’editor …',
];
