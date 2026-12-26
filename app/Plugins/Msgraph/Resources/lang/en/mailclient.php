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
    'attachment_unnamed' => 'Unnamed attachment',
    'flash' => [
        'connected' => 'The mailbox “:name” is connected to Microsoft 365.',
        'state_invalid' => 'The sign-in has expired or belongs to another session. Please start it again.',
        'consent_denied' => 'The Microsoft sign-in was cancelled or consent was refused.',
        'token_failed' => 'Microsoft did not confirm the sign-in. Please try again.',
        'scope_missing' => 'Microsoft did not grant all required permissions. Please accept all permissions when signing in.',
        'not_configured' => 'The Microsoft integration has not been set up for your organisation yet.',
        'provider_unavailable' => 'The Microsoft plugin is not enabled for your organisation.',
        'forbidden' => 'You are not allowed to manage this mailbox.',
        'access_denied' => 'Your Microsoft account has no access to this mailbox. Please ask for Full Access and “Send As” in Exchange.',
        'identity_missing' => 'Microsoft did not provide a mailbox address.',
        'mailbox_mismatch' => 'You signed in with a different Microsoft account than before. Please sign in with the previous account or add a new mailbox.',
        'unavailable' => 'Microsoft is currently unavailable. Please try again later.',
        'shared_address_missing' => 'The shared mailbox has no address.',
        'mailbox_settings_personal_only' => 'Automatic replies, server rules and Outlook colours are only available for personal Microsoft mailboxes.',
        'mailbox_settings_denied' => 'Microsoft did not grant the permission for mailbox settings. The mailbox continues to work as before.',
        'mailbox_settings_granted' => 'Automatic replies, server rules and Outlook colours are now enabled for “:name”.',
    ],
];
