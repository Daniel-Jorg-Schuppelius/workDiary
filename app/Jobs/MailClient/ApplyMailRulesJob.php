<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ApplyMailRulesJob.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Jobs\MailClient;

use App\Jobs\Contracts\ModuleJob;
use App\Models\MailClient\MailAccount;
use App\Services\MailClient\Rules\MailRuleRunner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\{ShouldBeUnique, ShouldQueue};
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/**
 * Regeln eines Postfachs nach dem Abruf (Feature 209, MVP-2089). Je Konto
 * steht höchstens ein Auftrag an und läuft höchstens einer; ein Fehlschlag
 * wird nicht wiederholt — jede Regel wirkt je Nachricht höchstens einmal,
 * auch wenn ein Lauf mittendrin abbricht.
 */
final class ApplyMailRulesJob implements ModuleJob, ShouldBeUnique, ShouldQueue {
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    private const int RUN_LOCK_SECONDS = 600;

    public int $tries = 1;

    public int $uniqueFor = 900;

    public function __construct(public readonly int $accountId) {}

    public function uniqueId(): string {
        return (string) $this->accountId;
    }

    /** @return list<object> */
    public function middleware(): array {
        return [(new WithoutOverlapping('mailclient-rules:' . $this->accountId))->dontRelease()->expireAfter(self::RUN_LOCK_SECONDS)];
    }

    public function organizationId(): ?int {
        $id = MailAccount::query()->withoutGlobalScopes()->whereKey($this->accountId)->value('organization_id');

        return $id !== null ? (int) $id : null;
    }

    public function handle(MailRuleRunner $runner): void {
        $runner->runAccount($this->accountId);
    }
}
