<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : InvitationState.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Invitations;

/**
 * Was eine Einladungsmail für die lesende Person bedeutet (MVP-2085). Texte
 * unter `mailclient_invitations.state.<wert>`.
 */
enum InvitationState: string {
    /** Noch nicht beantwortet. */
    case New = 'new';
    /** Schon beantwortet, gleicher Stand: Antwort ändern ja, Daten übernehmen nein. */
    case Current = 'current';
    /** Neuerer Stand desselben Organisators (höhere SEQUENCE, neue Instanzdaten, Organisatorwechsel). */
    case Update = 'update';
    /** Älterer oder gleicher Stand als zuletzt übernommen. */
    case Stale = 'stale';
    /** Absage, die den Termin noch betrifft. */
    case Cancel = 'cancel';
    /** Absage schon übernommen oder der Termin ist nicht (mehr) im Kalender. */
    case Cancelled = 'cancelled';
    /** Absage einer Besprechung, die nie beantwortet wurde. */
    case CancelUnknown = 'cancel_unknown';
    /** Absage älter als der übernommene Stand. */
    case CancelStale = 'cancel_stale';
    /** Absender ist nicht der Organisator des beantworteten Termins: keine Änderung. */
    case Unverified = 'unverified';
    /** Antwort einer anderen Person auf eine Einladung. */
    case Reply = 'reply';
    /** Andere Kalendermethoden (COUNTER, PUBLISH, …) oder unvollständige Angaben. */
    case Unsupported = 'unsupported';

    public function allowsResponse(): bool {
        return in_array($this, [self::New, self::Current, self::Update], true);
    }

    public function allowsCancel(): bool {
        return $this === self::Cancel;
    }
}
