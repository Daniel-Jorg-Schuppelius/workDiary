<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailDispatchesDue.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Scheduling\Guards;

use App\Enums\MailClient\MailDispatchStatus;
use App\Models\MailClient\MailDispatch;
use App\Scheduling\Contracts\JobGuard;
use App\Services\MailClient\Send\MailDispatchService;

/** Geplante Mails (mailclient:send-scheduled): nur mit fälligem Auftrag. */
final class MailDispatchesDue implements JobGuard {
    public function shouldRun(): bool {
        return MailDispatch::query()->withoutGlobalScopes()
            ->where('status', MailDispatchStatus::Queued->value)
            ->whereNotNull('scheduled_at')
            ->whereBetween('scheduled_at', [now()->subHours(MailDispatchService::MAX_LATENESS_HOURS), now()])
            ->exists();
    }
}
