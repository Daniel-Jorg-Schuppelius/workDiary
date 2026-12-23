<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMessageImporter.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Contracts;

use App\Models\MailClient\{MailAccount, MailFolder};
use App\Services\MailClient\Exceptions\{MailCapabilityMissingException, MailProviderException};

/**
 * Optionaler Erweiterungspunkt (Feature 209, MVP-2091): legt eine vollständige
 * Nachricht beim Anbieter in einen Ordner — der Anbieter führt, der Kern hält
 * nur den Zwischenspeicher. Gewählt über `key()` = `mail_accounts.provider`;
 * ein Anbieter ohne Beitrag kann keine Mails übernehmen und erscheint als
 * „nicht verfügbar“.
 *
 * Wie {@see MailProviderAdapter}: keine Rechteprüfung, kein Schreiben in die
 * Datenbank, Meldungen ohne Inhalt.
 */
interface MailMessageImporter {
    public function key(): string;

    /**
     * Legt die Nachricht (RFC 5322) in den Ordner. Liegt dort schon eine mit
     * derselben Message-ID, passiert nichts — eine Wiederholung nach Abbruch
     * erzeugt keine Dublette.
     *
     * @return bool true = abgelegt, false = lag schon dort
     *
     * @throws MailCapabilityMissingException Ordner fehlt oder nimmt nichts an (`folder`)
     * @throws MailProviderException
     */
    public function importMessage(MailAccount $account, MailFolder $folder, string $mime, bool $seen): bool;
}
