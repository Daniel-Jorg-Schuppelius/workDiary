<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient_sync.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'provider_imap' => 'IMAP/SMTP',
    'error' => [
        'smtp_sender_identity' => 'L\'expéditeur ne correspond pas à cette boîte aux lettres.',
        'smtp_invalid_message' => 'Le message contient une adresse ou un identifiant non valide.',
        'smtp_host_rejected' => 'Le serveur d\'envoi se trouve dans un réseau bloqué ou n\'est pas chiffré.',
        'smtp_connect' => 'Le serveur d\'envoi est injoignable ou son certificat n\'est pas valide.',
        'smtp_auth' => 'Le serveur d\'envoi a refusé la connexion. Veuillez vérifier votre nom d\'utilisateur et votre mot de passe.',
        'smtp_sender' => 'Le serveur d\'envoi a refusé l\'expéditeur.',
        'smtp_recipient' => 'Le serveur d\'envoi a refusé un destinataire.',
        'smtp_data' => 'Le serveur d\'envoi a refusé la remise du message.',
        'smtp_message' => 'Le serveur d\'envoi a refusé le message.',
        'smtp_unknown' => 'La connexion a été interrompue après la remise. Veuillez vérifier dans le dossier « Envoyés » si le message est arrivé avant de le renvoyer.',
    ],
];
