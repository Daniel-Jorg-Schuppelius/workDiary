<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ApplyMailRulesAfterSync.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Listeners\MailClient;

use App\Enums\MailClient\MailRuleKind;
use App\Events\MailClient\MailAccountSynced;
use App\Jobs\MailClient\ApplyMailRulesJob;
use App\Listeners\ModuleListener;
use App\Models\MailClient\MailRule;

/** Nach dem Abruf eines Postfachs seine Regeln im Hintergrund auswerten (MVP-2089). */
final class ApplyMailRulesAfterSync extends ModuleListener {
    protected function module(): string {
        return 'mailclient';
    }

    public function handle(MailAccountSynced $event): void {
        if (! $this->shouldHandle($event->organizationId)) {
            return;
        }
        // Ohne eingeschaltete Regel kein Auftrag je Abruf.
        $hasRules = MailRule::query()->withoutGlobalScopes()
            ->where('mail_account_id', $event->accountId)
            ->where('kind', MailRuleKind::Rule->value)
            ->where('is_active', true)
            ->exists();
        if ($hasRules) {
            ApplyMailRulesJob::dispatch($event->accountId);
        }
    }
}
