<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailProviderAuthorization.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Contracts;

use App\Models\MailClient\MailAccount;

/**
 * Zusatz für Anbieter, deren Konten eine Anmeldung beim Anbieter brauchen
 * (OAuth, etwa Microsoft Graph). Der Kern legt das Konto mit Status
 * `pending` ohne Serverfelder an und bietet für `pending`-Konten einen Knopf,
 * der per POST mit CSRF an {@see authorizationStartUrl()} schickt. Der
 * Rückweg des Anbieters prüft State, Organisation und Recht der Person,
 * speichert Tokens samt `oauth_user_id`, setzt den Status über den
 * Statusvertrag und leitet auf `mailclient.accounts.index`.
 */
interface MailProviderAuthorization {
    public function authorizationStartUrl(MailAccount $account): string;
}
