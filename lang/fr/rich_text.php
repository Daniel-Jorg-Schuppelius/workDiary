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
    'toolbar' => 'Mise en forme',
    'command' => [
        'bold' => 'Gras',
        'italic' => 'Italique',
        'underline' => 'Souligné',
        'bulletList' => 'Liste à puces',
        'orderedList' => 'Liste numérotée',
        'link' => 'Insérer un lien',
        'unlink' => 'Supprimer le lien',
        'undo' => 'Annuler',
        'redo' => 'Rétablir',
    ],
    'insert' => 'Insérer un champ …',
    'link' => [
        'label' => 'Cible du lien : adresse https ou adresse e-mail',
        'apply' => 'Appliquer',
        'cancel' => 'Annuler',
        'invalid' => 'Seules les adresses https et les adresses e-mail sont autorisées.',
    ],
    'error' => [
        'too_complex' => 'Le texte contient trop de mises en forme ou des mises en forme trop imbriquées. Veuillez le coller sans mise en forme.',
    ],
    'loading' => 'Chargement de l’éditeur …',
];
