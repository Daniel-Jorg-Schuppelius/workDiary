<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ai_instructions.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

// Anweisungsbibliothek und Kurzfassungen (Feature 025, MVP-2076).
return [
    'title' => 'Instructions',
    'subtitle' => 'Instructions validées pour les brouillons de réponse, résumés et traductions',
    'notice' => 'Une instruction validée remplace le style et la longueur de l\'instruction intégrée. Les règles fixes sur le contenu, les espaces réservés et la protection des données s\'appliquent toujours. Seule une version validée est utilisée ; personne ne valide une version qu\'il a rédigée ou modifiée.',
    'empty' => 'Pas encore d\'instructions — l\'instruction intégrée s\'applique partout.',
    'version_label' => ':purpose · version :version',
    'version_no' => 'Version :version',
    'approved_by' => 'validée le :date par :name',
    'written_by' => 'modifiée en dernier par :name',
    'none_approved' => 'aucune — instruction intégrée',
    'default' => 'Par défaut',
    'choose' => 'Choisir l\'instruction',
    'used' => 'Instruction : :label',
    'builtin' => 'Instruction intégrée',
    'field' => [
        'capability' => 'Fonction',
        'purpose' => 'Objet',
        'body' => 'Instruction',
        'in_use' => 'En usage',
        'draft' => 'Brouillon',
        'author' => 'Rédigée par',
        'editor' => 'Modifiée en dernier par',
        'approved' => 'Validée',
        'withdrawn' => 'Retirée',
    ],
    'help' => [
        'purpose' => 'À quoi sert l\'instruction, p. ex. « Court, échéances d\'abord ». Affiché dans la sélection et sur le résultat.',
        'body' => 'Ton, longueur et structure du résultat. N\'indiquez ni noms de clients ni identifiants ; le texte est envoyé au service d\'IA.',
        'four_eyes' => 'Un brouillon est enregistré. Une autre personne disposant du droit « Valider les instructions d\'IA » le valide ; d\'ici là, la version précédente reste en usage.',
    ],
    'action' => [
        'new' => 'Nouvelle instruction',
        'edit_draft' => 'Modifier le brouillon',
        'new_version' => 'Nouvelle version',
        'save_draft' => 'Enregistrer comme brouillon',
        'versions' => 'Versions',
        'approve' => 'Valider',
        'discard' => 'Abandonner le brouillon',
        'withdraw' => 'Retirer',
        'make_default' => 'Utiliser par défaut',
    ],
    'confirm' => [
        'approve' => 'Valider cette version ? Elle remplace immédiatement la version validée jusqu\'ici.',
        'discard' => 'Abandonner ce brouillon ?',
        'withdraw' => 'Retirer la version validée ? Ensuite, l\'instruction par défaut ou l\'instruction intégrée s\'applique.',
    ],
    'flash' => [
        'saved' => 'Instruction créée. Le brouillon attend sa validation.',
        'draft_saved' => 'Brouillon enregistré. Il attend sa validation.',
        'approved' => 'Version validée.',
        'discarded' => 'Brouillon abandonné.',
        'withdrawn' => 'Instruction retirée.',
        'default_set' => 'L\'instruction est désormais celle par défaut pour cette fonction.',
    ],
    'error' => [
        'not_draft' => 'Seul un brouillon peut être validé ou abandonné.',
        'own_version' => 'Une version que vous avez rédigée ou modifiée doit être validée par une autre personne.',
        'not_approved' => 'Cette instruction n\'est pas validée.',
    ],
    'summary' => [
        'title' => 'Résumé',
        'hint' => 'Résume la version actuelle avec l\'IA ; le résumé précédent est remplacé.',
        'create' => 'Créer un résumé',
        'regenerate' => 'Recréer',
        'empty' => 'Pas encore de résumé.',
        'meta' => 'Créé le :date par :name',
        'stale' => [
            'version' => 'Une nouvelle version du document existe depuis le résumé.',
            'instruction' => 'L\'instruction a changé depuis le résumé.',
        ],
        'error' => [
            'failed' => 'Le résumé n\'a pas pu être créé.',
        ],
        'flash' => [
            'created' => 'Résumé créé.',
        ],
    ],
    'since_visit' => [
        'action' => 'Résumé',
        'hint' => 'Résume les nouveautés avec l\'IA ; rien n\'est enregistré.',
        'busy' => 'Création du résumé …',
        'error' => [
            'empty' => 'Rien de nouveau à résumer depuis le point de référence.',
        ],
    ],
];
