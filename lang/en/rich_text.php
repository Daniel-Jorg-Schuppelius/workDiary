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
    'toolbar' => 'Formatting',
    'command' => [
        'bold' => 'Bold',
        'italic' => 'Italic',
        'underline' => 'Underline',
        'bulletList' => 'Bulleted list',
        'orderedList' => 'Numbered list',
        'link' => 'Add link',
        'unlink' => 'Remove link',
        'undo' => 'Undo',
        'redo' => 'Redo',
    ],
    'insert' => 'Insert placeholder …',
    'link' => [
        'label' => 'Link target: https address or email address',
        'apply' => 'Apply',
        'cancel' => 'Cancel',
        'invalid' => 'Only https addresses and email addresses are allowed.',
    ],
    'error' => [
        'too_complex' => 'The text contains too many or too deeply nested formatting elements. Please paste it without formatting.',
    ],
    'loading' => 'Loading editor …',
];
