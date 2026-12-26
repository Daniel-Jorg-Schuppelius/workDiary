<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : mailclient.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'provider_label' => 'Microsoft 365 (Graph)',
    'attachment_unnamed' => 'Pièce jointe sans nom',
    'flash' => [
        'connected' => 'La boîte aux lettres « :name » est connectée à Microsoft 365.',
        'state_invalid' => 'La connexion a expiré ou appartient à une autre session. Veuillez la relancer.',
        'consent_denied' => 'La connexion à Microsoft a été interrompue ou le consentement refusé.',
        'token_failed' => 'Microsoft n’a pas confirmé la connexion. Veuillez réessayer.',
        'scope_missing' => 'Microsoft n’a pas accordé toutes les autorisations nécessaires. Veuillez accepter toutes les autorisations lors de la connexion.',
        'not_configured' => 'L’intégration Microsoft n’est pas encore configurée pour votre organisation.',
        'provider_unavailable' => 'Le plugin Microsoft n’est pas activé pour votre organisation.',
        'forbidden' => 'Vous n’êtes pas autorisé à gérer cette boîte aux lettres.',
        'access_denied' => 'Votre compte Microsoft n’a pas accès à cette boîte aux lettres. Demandez l’accès complet et le droit « Envoyer en tant que » dans Exchange.',
        'identity_missing' => 'Microsoft n’a pas indiqué d’adresse de boîte aux lettres.',
        'mailbox_mismatch' => 'Vous vous êtes connecté avec un autre compte Microsoft qu’auparavant. Connectez-vous avec le compte précédent ou ajoutez une nouvelle boîte aux lettres.',
        'unavailable' => 'Microsoft est actuellement indisponible. Veuillez réessayer plus tard.',
        'shared_address_missing' => 'L’adresse de la boîte aux lettres partagée manque.',
        'mailbox_settings_personal_only' => 'Les réponses automatiques, les règles du serveur et les couleurs Outlook ne sont disponibles que pour les boîtes aux lettres Microsoft personnelles.',
        'mailbox_settings_denied' => 'Microsoft n’a pas accordé l’autorisation pour les paramètres de la boîte aux lettres. La boîte aux lettres continue de fonctionner comme avant.',
        'mailbox_settings_granted' => 'Les réponses automatiques, les règles du serveur et les couleurs Outlook sont désormais activées pour « :name ».',
    ],
];
