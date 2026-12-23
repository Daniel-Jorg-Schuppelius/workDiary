<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_compose.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'title' => 'Brouillons',
    'subtitle' => 'Messages commencés. Vous seul voyez vos brouillons.',
    'back' => 'E-mail',
    'no_subject' => '(sans objet)',
    'no_recipients' => 'Pas encore de destinataire',
    'prefix' => [
        'reply' => 'RE : ',
        'forward' => 'TR : ',
    ],
    'quote' => [
        'reply_header' => 'Le :date, :sender a écrit :',
        'forward_header' => '-------- Message transféré --------',
        'subject' => 'Objet',
        'date' => 'Date',
        'from' => 'De',
        'to' => 'À',
        'cc' => 'Cc',
    ],
    'action' => [
        'compose' => 'Nouveau message',
        'drafts' => 'Brouillons',
        'all_drafts' => 'Tous les brouillons',
        'reply' => 'Répondre',
        'reply_all' => 'Répondre à tous',
        'forward' => 'Transférer',
        'edit' => 'Modifier',
        'delete' => 'Supprimer',
    ],
    'dialog' => [
        'group_options' => 'Options d’envoi',
        'priority' => 'Priorité',
        'scheduled_at' => 'Envoyer plus tard',
        'scheduled_hint' => 'Laissez vide pour envoyer tout de suite. Jusqu’à la remise, vous pouvez annuler l’envoi dans la boîte d’envoi.',
        'read_receipt' => 'Demander un accusé de lecture',
        'read_receipt_hint' => 'Le destinataire décide d’envoyer ou non un accusé ; tous les logiciels ne le prennent pas en charge.',
        'template' => 'Modèle',
        'template_none' => 'Choisir un modèle …',
        'template_apply' => 'Insérer',
        'template_manage' => 'Gérer les modèles',
        'title_new' => 'Nouveau message',
        'title_reply' => 'Répondre',
        'title_reply_all' => 'Répondre à tous',
        'title_forward' => 'Transférer',
        'title_edit' => 'Modifier le brouillon',
        'group_recipients' => 'Expéditeur et destinataires',
        'group_message' => 'Message',
        'group_attachments' => 'Pièces jointes',
        'account' => 'Boîte aux lettres',
        'from' => 'De',
        'to' => 'À',
        'cc' => 'Cc',
        'bcc' => 'Cci',
        'subject' => 'Objet',
        'body' => 'Texte',
        'addresses_hint' => 'Séparez plusieurs adresses par des virgules.',
        'bcc_hint' => 'Les destinataires en Cci ne voient pas les autres destinataires et ne sont jamais repris dans les réponses.',
        'attachments_add' => 'Joindre des fichiers',
        'attachments_hint' => 'Jusqu’à :max par fichier, :total au total.',
        'source_attachments' => 'Joindre les pièces jointes du message',
        'from_source' => 'du message',
        'remove_attachment' => 'Retirer :name',
        'appendix' => 'Ajouté sous votre texte à l’envoi',
        'appendix_hint' => 'La signature, le pied de page de l’organisation et la citation sont ajoutés à l’envoi.',
        'private_hint' => 'Vous seul voyez ce brouillon, même dans une boîte aux lettres partagée.',
        'save' => 'Enregistrer le brouillon',
        'delete' => 'Supprimer le brouillon',
    ],
    'status' => [
        'template_applied' => 'Modèle inséré.',
        'idle' => 'Enregistré automatiquement pendant la saisie.',
        'saving' => 'Enregistrement …',
        'saved' => 'Enregistré à :time.',
        'failed' => 'L’enregistrement a échoué. Vos saisies restent dans la boîte de dialogue ; la dernière version enregistrée est conservée.',
        'invalid' => 'Non enregistré : :error',
    ],
    'conflict' => [
        'message' => 'Ce brouillon a été enregistré ailleurs entre-temps, par exemple dans un deuxième onglet. Vos modifications ici n’ont pas été enregistrées.',
        'reload' => 'Charger la dernière version',
    ],
    'error' => [
        'address_invalid' => '« :address » n’est pas une adresse e-mail valide.',
        'header_injection' => 'Les sauts de ligne et les caractères de contrôle ne sont pas autorisés ici.',
        'too_many_recipients' => 'Un message peut avoir au maximum :max destinataires.',
        'attachment_too_large' => 'Une pièce jointe ne peut pas dépasser :size.',
        'attachments_total' => 'L’ensemble des pièces jointes ne peut pas dépasser :size.',
        'too_many_attachments' => 'Un message peut avoir au maximum :max pièces jointes.',
        'account_invalid' => 'Vous ne pouvez pas rédiger de messages dans cette boîte aux lettres.',
    ],
    'confirm' => [
        'delete' => 'Supprimer ce brouillon avec toutes les pièces jointes téléversées ?',
    ],
    'flash' => [
        'saved' => 'Brouillon enregistré.',
        'deleted' => 'Brouillon supprimé.',
        'attachment_removed' => 'Pièce jointe retirée.',
    ],
    'open' => [
        'title' => 'Brouillons en cours',
        'saved' => 'enregistré :time',
    ],
    'column' => [
        'subject' => 'Objet',
        'recipients' => 'À',
        'account' => 'Boîte aux lettres',
        'mode' => 'Type',
        'saved' => 'Enregistré',
        'attachments' => 'Pièces jointes',
    ],
    'empty' => [
        'title' => 'Aucun brouillon',
        'message' => 'Les messages commencés apparaissent ici dès qu’ils sont enregistrés.',
    ],
];
