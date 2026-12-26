<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailActionOutcome.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\MailClient;

/** Ergebnis einer Aktion an einer Nachricht, siehe {@see \App\Services\MailClient\Actions\MailMessageActions}. */
enum MailActionOutcome: string {
    /** Beim Anbieter ausgeführt und im Zwischenspeicher nachgeführt. */
    case Applied = 'applied';
    /** Verschoben, die Kennung im Ziel ist unbekannt: der nächste Abgleich zeigt die Nachricht dort. */
    case AppliedAwaitingSync = 'applied_awaiting_sync';
    /** Stand war schon so; kein Aufruf beim Anbieter. */
    case Unchanged = 'unchanged';
    /** Die Ansicht war veraltet (inzwischen verschoben oder entfernt); nichts geändert. */
    case Stale = 'stale';
    /** Beim Anbieter nicht mehr vorhanden; im Zwischenspeicher als entfernt markiert. */
    case Gone = 'gone';
    /** Anbieterfehler; der Zwischenspeicher blieb unverändert. */
    case NotApplied = 'not_applied';
    /** Der Server kann die Aktion nicht sicher ausführen. */
    case Unsupported = 'unsupported';
    /** Ziel- bzw. Rollenordner fehlt oder gehört nicht zum Postfach. */
    case NoFolder = 'no_folder';
    /** Postfach nicht aktiv oder Anbieter für die Organisation abgeschaltet. */
    case Unavailable = 'unavailable';
    /** Recht entzogen, seit die Ansicht geladen wurde. */
    case Forbidden = 'forbidden';

    /** Am Server wirksam oder schon so. */
    public function isSuccess(): bool {
        return in_array($this, [self::Applied, self::AppliedAwaitingSync, self::Unchanged], true);
    }

    /** Die Ansicht passte nicht mehr zum Stand. */
    public function isOutdated(): bool {
        return in_array($this, [self::Stale, self::Gone], true);
    }
}
