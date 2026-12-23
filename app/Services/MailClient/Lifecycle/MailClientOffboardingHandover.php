<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailClientOffboardingHandover.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Lifecycle;

use App\Models\MailClient\MailAccountMember;
use App\Models\Platform\User;
use App\Services\MailClient\Team\{MailAccountMembers, MailTeamOffboarding};
use App\Services\Org\Contracts\OffboardingHandover;

/**
 * Übergabe-Dialog (Feature 209, MVP-2045): gemeinsame Postfächer, die die
 * austretende Person als Einzige verwaltet. Der Dialog nennt nur die Anzahl,
 * nie Namen oder Adressen. Die Nachfolge erhält nur „Verwalten“, also keinen
 * Inhalt; Lesen und Senden vergibt sie danach selbst.
 *
 * Gilt der Austritt sofort, ist er schon vollzogen ({@see MailClientOffboardingStep}):
 * dann endet hier auch die verbliebene Mitgliedschaft der Person, und ein vom
 * Austritt pausierter Abruf läuft wieder. Ohne Wahl bleibt das Postfach pausiert.
 */
final class MailClientOffboardingHandover implements OffboardingHandover {
    public function __construct(
        private readonly MailTeamOffboarding $team,
        private readonly MailAccountMembers $members,
        private readonly MailAccountLifecycle $lifecycle,
    ) {}

    public function key(): string {
        return 'mailclient_shared';
    }

    public function label(int $count): string {
        return trans_choice('mailclient_lifecycle.offboarding.handover', $count, ['count' => $count]);
    }

    public function count(User $member): int {
        return $this->team->soleManagedAccounts($member)->count();
    }

    public function handOver(User $member, User $successor, User $actor): int {
        if ((int) $successor->id === (int) $member->id || (int) $successor->organization_id !== (int) $member->organization_id
            || $successor->isDeactivated() || $successor->isCustomer()) {
            return 0;
        }
        $accounts = $this->team->soleManagedAccounts($member);
        $count = $this->team->handOver($member, $successor, $actor);

        if ($member->fresh()?->isDeactivated() === true) {
            foreach ($accounts as $account) {
                $membership = MailAccountMember::query()->withoutGlobalScopes()
                    ->where('mail_account_id', $account->id)
                    ->where('user_id', $member->id)
                    ->first();
                if ($membership instanceof MailAccountMember) {
                    $this->members->detach($account, $membership, true);
                }
                $this->lifecycle->resumeAfterHandover($account, $member, $actor);
            }
        }

        return $count;
    }
}
