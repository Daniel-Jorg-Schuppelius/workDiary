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
    'label' => 'Authenticité',
    'level' => 'Authenticité : :level',
    'unknown_reason' => 'Motif inconnu',
    'attachment_unknown' => 'Pièce jointe',
    'attachment_blocked' => 'Bloquée',
    'attachment_released' => 'Débloquée',
    'release_action' => 'Débloquer',
    'release_confirm' => 'Débloquer cette pièce jointe malgré l’avertissement ? Elle pourra ensuite être reprise et téléchargée.',
    'iban_tail' => 'IBAN …:last4',
    'iban_state' => [
        'first' => 'Mentionnées pour la première fois',
        'changed' => 'Nouvelles chez un expéditeur connu',
        'own_domain' => 'De votre propre domaine',
        'known' => 'Connues',
    ],
    'verify_action' => 'Vérifiées par téléphone',
    'verify_confirm' => 'Avez-vous confirmé les coordonnées bancaires auprès de l’expéditeur via un numéro de téléphone connu ? Elles seront ensuite considérées comme connues pour cet expéditeur.',
    'flash' => [
        'released' => 'La pièce jointe a été débloquée.',
        'closed' => 'Le dossier est déjà clos ; les pièces jointes ne peuvent plus être débloquées.',
        'not_blocked' => 'Cette pièce jointe n’est pas bloquée.',
        'verified' => 'Les coordonnées bancaires ont été marquées comme vérifiées par téléphone.',
        'not_verifiable' => 'Ces coordonnées bancaires ne peuvent pas être marquées ici comme vérifiées.',
    ],
    'group' => 'Contrôle d’authenticité',
    'field' => [
        'authserv_ids' => 'Identifiant de votre propre service de contrôle (authserv-id)',
        'authserv_ids_hint' => 'Nom par lequel votre serveur entrant commence son en-tête Authentication-Results, par ex. mx.example.test ; séparez-en plusieurs par des virgules. Sans indication, aucun e-mail n’est considéré comme confirmé. Le serveur doit ajouter lui-même cette ligne à chaque e-mail entrant.',
        'topmost' => 'Accepter la ligne de contrôle supérieure sans identifiant (Microsoft 365)',
        'topmost_hint' => 'Uniquement pour les boîtes Microsoft 365 : la ligne de contrôle n’y porte pas d’identifiant. S’applique uniquement à la ligne supérieure.',
    ],
    'privacy' => [
        'title' => 'Contrôle d’authenticité des e-mails',
        'family' => [
            'fingerprints' => 'Coordonnées bancaires mentionnées dans des e-mails',
            'events' => 'Déblocages et vérifications',
        ],
        'column' => [
            'sender' => 'Expéditeur',
            'iban_last4' => 'IBAN (quatre derniers chiffres)',
            'first_seen_at' => 'Vu pour la première fois',
            'is_change' => 'Changement',
            'verified_at' => 'Vérifié par téléphone le',
            'occurred_at' => 'Moment',
            'event' => 'Action',
            'sender_domain' => 'Domaine de l’expéditeur',
        ],
    ],
    // Phase 206: Weitere eigene Domains (Feature 214, MVP-2082)
    'own_domains' => [
        'action' => 'Domaines propres',
        'title' => 'Autres domaines propres',
        'legend' => 'Domaines de votre organisation',
        'description' => 'Si votre organisation écrit aussi sous une deuxième terminaison (par exemple « entreprise.com » à côté de « entreprise.fr »), saisissez-la ici. Les e-mails venant de là ne sont alors plus considérés comme une imitation de votre domaine. S’ils proviennent d’un serveur tiers ou mentionnent des coordonnées bancaires, la vérification continue d’avertir.',
        'field' => 'Domaines',
        'hint' => 'Un domaine par ligne, par exemple entreprise.com. Les fournisseurs de messagerie gratuite et les domaines de clients ou de fournisseurs ne sont pas admis.',
        'detected' => 'Déjà reconnus comme propres (boîtes de réception, comptes de messagerie partagés, adresse de contact pour les factures électroniques) : :domains',
        // Phase 209: A — abgeleitete Domains, die auch eine Partei nutzt (MVP-2103)
        'conflicts' => 'Non comptés comme propres, car un client ou un fournisseur les utilise aussi : :domains. Si le domaine est le vôtre, l’adresse chez le client ou le fournisseur est probablement erronée ; corrigez-la là-bas.',
        'saved' => 'Les domaines propres ont été enregistrés.',
        'error' => [
            'invalid' => '« :domain » n’est pas un domaine valide.',
            'freemail' => '« :domain » appartient à un fournisseur de messagerie gratuite et ne peut pas être un domaine propre.',
            'party' => '« :domain » est le domaine d’un client ou d’un fournisseur et ne peut pas être un domaine propre.',
            'too_many' => 'Au maximum :max domaines.',
        ],
    ],
    // Phase 206: Echtheitsurteil an der Eingangsrechnung (Feature 214, MVP-2096)
    'invoice' => [
        'title' => 'Authenticité de l’e-mail d’origine',
        'new_party_untrusted' => 'Le courriel avec lequel cette facture est arrivée est évalué en rouge : l\'adresse et l\'IBAN de l\'expéditeur ne sont pas préremplis. Ne les saisissez qu\'après une vérification par un canal connu.',
        'checked_at' => 'Vérifié le',
        'released_at' => 'Libérée pour le paiement',
        'held' => 'L’e-mail avec lequel cette facture est arrivée est évalué en rouge. Le lot de paiements n’inclut la facture que lorsque deux personnes habilitées à libérer les paiements l’ont libérée — une seule s’il n’y en a pas de deuxième. Vérifiez de préférence d’abord auprès de l’expéditeur par un canal connu.',
        'yellow_hint' => 'L’e-mail avec lequel cette facture est arrivée est évalué en jaune. C’est une indication ; le paiement n’est pas bloqué.',
        'released_hint' => 'Évaluée en rouge et libérée pour le paiement. Un nouveau verdict rouge la bloque à nouveau.',
        'note' => 'Motif de la libération',
        'note_hint' => 'Par exemple : rappel du fournisseur au numéro connu, expéditeur et coordonnées bancaires confirmés.',
        'release_action' => 'Libérer pour le paiement',
        'release_confirm' => 'Libérer la facture pour le paiement malgré l’e-mail évalué en rouge ? La libération est consignée dans le journal avec votre nom et le motif.',
        'badge_released' => 'Authenticité : rouge, libérée',
        'open' => 'Vérifier l’authenticité',
        // Phase 209: A — vier Augen (MVP-2098), Prüfung der Bankverbindung (MVP-2099), Urteil über den Datei-Hash (MVP-2100)
        'first_released_at' => 'Première libération',
        'awaiting_second' => ':name a libéré cette version. Le paiement reste bloqué jusqu’à ce qu’une deuxième personne habilitée à libérer les paiements la libère également.',
        'awaiting_second_self' => 'Vous avez libéré cette version. La deuxième libération doit venir d’une autre personne habilitée à libérer les paiements.',
        'release_action_second' => 'Donner la deuxième libération',
        'sole_hint' => 'Libérée par une seule personne : l’organisation ne compte aucune deuxième personne habilitée à libérer les paiements.',
        'iban_verified_hint' => 'Libérée grâce à la vérification téléphonique des coordonnées bancaires auprès de l’expéditeur.',
        'verify_hint' => 'La facture n’est rouge qu’à cause de ses coordonnées bancaires (IBAN …:last4). Si vous les avez confirmées auprès de l’expéditeur via un numéro de téléphone connu, la mention lève le blocage ; une deuxième libération n’est alors pas nécessaire.',
        'verify_action' => 'Coordonnées bancaires vérifiées par téléphone',
        'verify_confirm' => 'Avez-vous confirmé les coordonnées bancaires auprès de l’expéditeur via un numéro de téléphone connu ? Elles sont ensuite considérées comme connues pour cet expéditeur, et la facture est libérée pour le paiement.',
        'inherited_hint' => 'Ce fichier est déjà arrivé avec un e-mail vérifié. Le verdict s’applique aussi à cette réception ; une libération antérieure ne vaut pas ici.',
        'flash' => [
            'released' => 'La facture est libérée pour le paiement.',
            'stale' => 'Le verdict a changé entre-temps. Veuillez le vérifier à nouveau.',
            'not_held' => 'Cette facture n’est pas bloquée en raison de son authenticité.',
            'first_released' => 'Votre libération est enregistrée. Le paiement reste bloqué jusqu’à ce qu’une deuxième personne habilitée à libérer les paiements la libère.',
            'same_person' => 'Vous avez déjà libéré cette version. La deuxième libération doit venir d’une autre personne.',
            'iban_verified' => 'Les coordonnées bancaires sont enregistrées comme vérifiées par téléphone, et la facture est libérée pour le paiement.',
            'not_verifiable' => 'Le blocage ne tient pas seulement aux coordonnées bancaires ; la vérification ne le lève pas ici.',
            'inherited' => 'Ce fichier est déjà arrivé le :date avec un e-mail (authenticité : :level). La réception reprend ce verdict ; s’il est rouge, le paiement nécessite une nouvelle libération.',
            'inherited_count' => ':count d’entre eux sont déjà arrivés avec un e-mail et reprennent son verdict d’authenticité.',
        ],
    ],
    // Phase 209: A — Urteil in der Einzelansicht des Mailclients (Feature 214, MVP-2102)
    'mailclient' => [
        'title' => 'Authenticité selon la réception des e-mails',
        'hint' => 'Le verdict provient de la réception des e-mails de l’organisation, qui a vérifié le même e-mail. Le client de messagerie ne vérifie pas lui-même.',
        'open' => 'Voir le dossier',
    ],
];
