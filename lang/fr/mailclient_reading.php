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
        'heading' => 'Message',
        'show_text' => 'Texte seul',
        'show_html' => 'Afficher la mise en forme',
        'frame_title' => 'Contenu du message, affiché de façon isolée',
        'html_hint' => 'Les images externes, les scripts et les formulaires sont bloqués.',
        'html_omitted' => 'La version mise en forme est trop volumineuse ; le texte est affiché à la place.',
        'text_truncated' => 'Le texte est très long et a été raccourci.',
        'empty' => 'Ce message ne contient aucun texte.',
        'unavailable' => 'Le texte n’a pas pu être chargé.',
        'gone' => 'Le message n’apparaît plus dans la boîte aux lettres.',
    ],
    'failure' => [
        'account_inactive' => 'La boîte aux lettres est en pause, déconnectée ou nécessite une nouvelle connexion ; les nouveaux contenus ne seront chargés qu’ensuite.',
    ],
    'attachments' => [
        'heading' => 'Pièces jointes',
        'inline' => 'intégrée',
        'type' => 'Fichier :type',
        'no_type' => 'Fichier sans extension',
        'size_unknown' => 'Taille inconnue',
        'misleading' => 'Nom trompeur : le fichier est de type :type.',
        'unchecked' => 'Ce type de fichier n’est pas vérifié et n’est téléchargé qu’au format .bin.',
        'too_large' => 'La pièce jointe dépasse :max et ne sera pas chargée.',
        'open' => 'Afficher',
        'download' => 'Télécharger',
        'preview_heading' => 'Aperçu : :name',
        'preview_close' => 'Fermer l’aperçu',
    ],
    'thread' => [
        'heading' => 'Messages liés',
        'hint' => 'Associés par les références de réponse des messages, et non par l’objet.',
    ],
    'flash' => [
        'download_failed' => 'La pièce jointe n’a pas pu être chargée : :reason',
        'attachment_gone' => 'Le fournisseur n’a pas trouvé la pièce jointe. Le message est rechargé.',
    ],
];
