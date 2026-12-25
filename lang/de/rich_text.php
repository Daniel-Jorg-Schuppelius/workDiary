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
    'toolbar' => 'Formatierung',
    'command' => [
        'bold' => 'Fett',
        'italic' => 'Kursiv',
        'underline' => 'Unterstrichen',
        'bulletList' => 'Aufzählung',
        'orderedList' => 'Nummerierte Liste',
        'link' => 'Link setzen',
        'unlink' => 'Link entfernen',
        'undo' => 'Rückgängig',
        'redo' => 'Wiederholen',
    ],
    'insert' => 'Platzhalter einfügen …',
    'link' => [
        'label' => 'Linkziel: https-Adresse oder E-Mail-Adresse',
        'apply' => 'Übernehmen',
        'cancel' => 'Abbrechen',
        'invalid' => 'Erlaubt sind nur https-Adressen und E-Mail-Adressen.',
    ],
    'error' => [
        'too_complex' => 'Der Text enthält zu viele oder zu tief verschachtelte Formatierungen. Bitte fügen Sie ihn ohne Formatierung ein.',
    ],
    'loading' => 'Editor wird geladen …',
];
