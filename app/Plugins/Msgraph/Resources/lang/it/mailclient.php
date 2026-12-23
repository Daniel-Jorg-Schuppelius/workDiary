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
    'attachment_unnamed' => 'Allegato senza nome',
    'flash' => [
        'connected' => 'La casella di posta «:name» è collegata a Microsoft 365.',
        'state_invalid' => 'L’accesso è scaduto o appartiene a un’altra sessione. La preghiamo di avviarlo di nuovo.',
        'consent_denied' => 'L’accesso a Microsoft è stato interrotto o il consenso è stato negato.',
        'token_failed' => 'Microsoft non ha confermato l’accesso. La preghiamo di riprovare.',
        'scope_missing' => 'Microsoft non ha concesso tutte le autorizzazioni necessarie. La preghiamo di accettare tutte le autorizzazioni durante l’accesso.',
        'not_configured' => 'L’integrazione con Microsoft non è ancora configurata per la Sua organizzazione.',
        'provider_unavailable' => 'Il plugin Microsoft non è attivo per la Sua organizzazione.',
        'forbidden' => 'Lei non è autorizzato a gestire questa casella di posta.',
        'access_denied' => 'Il Suo account Microsoft non ha accesso a questa casella di posta. Richieda l’accesso completo e il diritto «Invia come» in Exchange.',
        'identity_missing' => 'Microsoft non ha indicato alcun indirizzo di posta.',
        'mailbox_mismatch' => 'Ha effettuato l’accesso con un account Microsoft diverso da quello precedente. Acceda con l’account precedente o aggiunga una nuova casella di posta.',
        'unavailable' => 'Microsoft non è al momento raggiungibile. La preghiamo di riprovare più tardi.',
        'shared_address_missing' => 'Manca l’indirizzo della casella di posta condivisa.',
        'mailbox_settings_personal_only' => 'Risposte automatiche, regole del server e colori di Outlook sono disponibili solo per le caselle di posta Microsoft personali.',
        'mailbox_settings_denied' => 'Microsoft non ha concesso l’autorizzazione per le impostazioni della casella di posta. La casella continua a funzionare come prima.',
        'mailbox_settings_granted' => 'Per «:name» sono ora abilitati risposte automatiche, regole del server e colori di Outlook.',
    ],
];
