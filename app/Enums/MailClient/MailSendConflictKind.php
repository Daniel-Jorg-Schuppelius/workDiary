<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailSendConflictKind.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\MailClient;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

/**
 * Was sich seit dem Öffnen einer Nachricht geändert hat (MVP-2043). Die
 * Prüfung vor dem Senden meldet es; gesendet wird erst nach ausdrücklicher
 * Bestätigung.
 */
enum MailSendConflictKind: string implements HasLabel {
    use HasOptions;

    /** Eine andere Person hat über workDiary geantwortet. */
    case Replied = 'replied';
    /** Aus dem Postfach wurde geantwortet, etwa über ein anderes Mailprogramm. */
    case RepliedElsewhere = 'replied_elsewhere';
    /** Im Verlauf ist eine neue Nachricht eingegangen. */
    case NewMessage = 'new_message';
    /** Die Mail ist jetzt einer anderen Person zugewiesen. */
    case Reassigned = 'reassigned';
    /** Eine andere Person hat die Mail als erledigt markiert. */
    case Completed = 'completed';

    public function label(): string {
        return (string) __('mailclient_team.conflict.' . $this->value . '.label');
    }
}
