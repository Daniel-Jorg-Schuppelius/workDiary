<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : handover.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

// Fiche de passation et « Pendant votre absence » (Feature 202, MVP-2056).
return [
    'title' => 'Fiche de passation',
    'subtitle' => ':represented à :deputy · :period',
    'open_end' => 'sans fin (aperçu jusqu’au :date)',
    'intro' => 'État actuel : dossiers ouverts de la personne remplacée. Vous ne voyez que ce que vous pouvez ouvrir vous-même ; le remplacement n’accorde aucun droit supplémentaire.',
    'pdf' => 'En PDF',
    'empty_section' => 'Rien en cours.',
    'hidden' => '{1} :count autre entrée ne vous est pas visible.|[2,*] :count autres entrées ne vous sont pas visibles.',
    'section' => [
        'open_orders' => 'Commandes ouvertes',
        'waiting_for_customer' => 'En attente du client',
        'customer_deadlines' => 'Échéances clients sur la période',
        'callbacks' => 'Demandes de rappel ouvertes',
        'questions' => 'Questions ouvertes',
    ],
    'column' => [
        'subject' => 'Dossier',
        'status' => 'Statut',
        'context' => 'Référence',
        'due' => 'Échéance',
    ],
    'note' => [
        'add' => 'Ajouter une note de passation',
        'edit' => 'Modifier la note de passation',
        'dialog_title' => 'Note de passation',
        'label' => 'Note de passation',
        'hint' => 'Ce que le remplaçant doit savoir sur ce dossier. Enregistrer un texte vide supprime la note.',
        'by' => ':name, :date',
        'submit' => 'Enregistrer la note',
    ],
    'waiting' => [
        'answered' => 'Le client a répondu',
        'days' => '{0} depuis aujourd’hui|{1} depuis 1 jour|[2,*] depuis :count jours',
        'missing' => 'Manque encore : :items',
    ],
    'questions' => [
        'from' => 'de :name',
    ],
    'flash' => [
        'note_saved' => 'La note de passation a été enregistrée.',
        'note_removed' => 'La note de passation a été supprimée.',
    ],
    'action' => [
        'sheet' => 'Fiche de passation',
    ],
    'return' => [
        'title' => 'Pendant votre absence',
        'subtitle' => 'Remplacé(e) par :deputy depuis le :date',
        'intro' => 'Ce qui s’est passé sur vos commandes depuis le début du remplacement, par dossier. Vos propres actions sont masquées.',
        'empty' => 'Rien ne s’est passé sur vos commandes entre-temps.',
        'banner' => 'Bon retour. :name vous a remplacé(e).',
        'banner_open' => 'Pendant votre absence',
        'dismiss' => 'Masquer',
    ],
];
