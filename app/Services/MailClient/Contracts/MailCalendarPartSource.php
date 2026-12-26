<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailCalendarPartSource.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Contracts;

use App\Models\MailClient\{MailAccount, MailMessage};
use App\Services\MailClient\Exceptions\MailProviderException;

/**
 * Optionaler Erweiterungspunkt (MVP-2085): Kalenderteile einer Nachricht, die
 * ein Anbieter nicht als Anhang führt — Graph liefert eine Einladung als
 * `eventMessage` ohne `text/calendar`-Anhang, der Teil steckt nur im MIME.
 * Anbieter, deren Anhangsliste den Teil schon enthält (IMAP), brauchen keine
 * Quelle; dann liest der Kern ihn über {@see MailProviderAdapter::fetchAttachment()}.
 *
 * Wie ein Adapter: keine Rechteprüfung, kein Schreiben in die Datenbank,
 * Fehler als {@see MailProviderException} ohne Inhalt in der Meldung.
 */
interface MailCalendarPartSource {
    /** Schlüssel des Anbieters wie {@see MailProviderAdapter::key()}. */
    public function key(): string;

    /**
     * Rohinhalt der `text/calendar`-Teile, jeder höchstens `$maxBytes` groß;
     * leer, wenn die Nachricht keine Einladung trägt.
     *
     * @return list<string>
     *
     * @throws MailProviderException
     */
    public function calendarParts(MailAccount $account, MailMessage $message, int $maxBytes): array;
}
