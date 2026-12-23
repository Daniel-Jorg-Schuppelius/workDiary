<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailCategorySync.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Organize\Contracts;

use App\Models\MailClient\{MailAccount, MailMessage};
use App\Services\MailClient\Exceptions\MailProviderException;

/**
 * Zusatz für Anbieter, die Kategorien an der Nachricht führen (Graph
 * `categories`). Gilt nur, wenn zugleich {@see \App\Services\MailClient\Dto\MailCapabilities::$supportsCategories}
 * gesetzt ist. Kategorien sind Namen; die Stammliste mit Farben liest der
 * Kern nicht (Graph braucht dafür `MailboxSettings.Read`). Adapter liefern
 * die Namen einer Nachricht zusätzlich beim Abgleich in
 * {@see \App\Services\MailClient\Dto\RemoteMessageHeader::$categories}.
 */
interface MailCategorySync {
    /**
     * Aktuelle Kategorien der Nachricht beim Anbieter.
     *
     * @return list<string>
     *
     * @throws MailProviderException
     */
    public function categoriesOf(MailAccount $account, MailMessage $message): array;

    /**
     * Ersetzt die Kategorien der Nachricht beim Anbieter vollständig.
     *
     * @param  list<string>  $names
     *
     * @throws MailProviderException
     */
    public function setCategories(MailAccount $account, MailMessage $message, array $names): void;
}
