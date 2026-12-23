<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailTeamOffboarding.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Team;

use App\Enums\MailClient\MailAccountKind;
use App\Models\MailClient\{MailAccount, MailAccountMember};
use App\Models\Platform\User;
use App\Services\MailClient\Team\Dto\MailTeamRelease;
use Illuminate\Database\Eloquent\{Builder, Collection};
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Austritt einer Person aus den gemeinsamen Postfächern (Feature 209,
 * MVP-2043; Anschluss für MVP-2045). Der Lebenszyklus ruft:
 *
 * - {@see soleManagedAccounts()} als Sperrgrund bzw. Zähler im Austritts-Dialog,
 * - {@see handOver()} mit der gewählten Nachfolge — sie erhält nur „Verwalten“,
 *   also keinen Inhalt,
 * - {@see release()} beim Vollzug: alle Mitgliedschaften an gemeinsamen
 *   Postfächern entfernen, Zuständigkeiten lösen, Anbieter-Anmeldungen der
 *   Person verwerfen. Idempotent.
 *
 * Persönliche Postfächer (Trennen, Tokens, Cache) bleiben beim Lebenszyklus.
 * Vergabe und Entzug stehen über das Mitgliedsmodell im Kontojournal.
 */
final class MailTeamOffboarding {
    public function __construct(
        private readonly MailAccountMembers $members,
        private readonly MailMessageHandlings $handlings,
    ) {}

    /**
     * Gemeinsame Postfächer, die außer dieser Person niemand Aktives verwaltet.
     *
     * @return Collection<int, MailAccount>
     */
    public function soleManagedAccounts(User $member): Collection {
        return MailAccount::query()->withoutGlobalScopes()
            ->where('mail_accounts.organization_id', $member->organization_id)
            ->where('mail_accounts.kind', MailAccountKind::Shared->value)
            ->whereHas('members', static fn (Builder $q) => $q->withoutGlobalScopes()->where('user_id', $member->getKey())->where('can_manage', true))
            ->whereDoesntHave('members', static fn (Builder $q) => $q->withoutGlobalScopes()->where('user_id', '!=', $member->getKey())->where('can_manage', true)
                ->whereHas('user', static fn (Builder $user) => $user->whereNull('users.deactivated_at')))
            ->orderBy('mail_accounts.name')
            ->get();
    }

    /**
     * Gibt das Verwalten dieser Postfächer an die Nachfolge weiter. Lesen,
     * Bearbeiten und Senden vergibt danach die Nachfolge selbst.
     *
     * @return int Anzahl der übergebenen Postfächer
     */
    public function handOver(User $member, User $successor, User $actor): int {
        if ((int) $successor->getKey() === (int) $member->getKey() || (int) $successor->organization_id !== (int) $member->organization_id
            || $successor->isDeactivated() || $successor->isCustomer()) {
            throw new InvalidArgumentException('Die Nachfolge muss eine andere aktive Person derselben Organisation sein.');
        }

        $count = 0;
        foreach ($this->soleManagedAccounts($member) as $account) {
            DB::transaction(static function () use ($account, $successor, $actor): void {
                MailAccount::query()->withoutGlobalScopes()->whereKey($account->getKey())->lockForUpdate()->firstOrFail();
                $existing = MailAccountMember::query()->withoutGlobalScopes()
                    ->where('mail_account_id', $account->getKey())
                    ->where('user_id', $successor->getKey())
                    ->lockForUpdate()
                    ->first();
                if ($existing instanceof MailAccountMember) {
                    // Eine befristete Vertretung wird als Nachfolge unbefristet; Verwalten läuft nie aus.
                    $existing->forceFill(['can_manage' => true, 'valid_until' => null])->save();

                    return;
                }
                MailAccountMember::query()->withoutGlobalScopes()->create([
                    'organization_id' => $account->organization_id,
                    'mail_account_id' => $account->getKey(),
                    'user_id' => $successor->getKey(),
                    'can_read' => false,
                    'can_edit' => false,
                    'can_send' => false,
                    'can_manage' => true,
                    'created_by' => $actor->getKey(),
                ]);
            });
            $count++;
        }

        return $count;
    }

    public function release(User $member): MailTeamRelease {
        $released = $this->handlings->releaseAssignments($member);
        $grantAccounts = MailAccount::query()->withoutGlobalScopes()
            ->where('organization_id', $member->organization_id)
            ->where('kind', MailAccountKind::Shared->value)
            ->where('oauth_user_id', $member->getKey())
            ->get();

        $memberships = MailAccountMember::query()->withoutGlobalScopes()
            ->where('user_id', $member->getKey())
            ->whereHas('account', static fn (Builder $q) => $q->withoutGlobalScopes()->where('kind', MailAccountKind::Shared->value))
            ->get();
        $removed = 0;
        $unmanaged = [];
        foreach ($memberships as $membership) {
            $account = MailAccount::query()->withoutGlobalScopes()->find($membership->mail_account_id);
            if (! $account instanceof MailAccount) {
                continue;
            }
            if ($this->members->detach($account, $membership, false)) {
                $unmanaged[] = (int) $account->getKey();
            }
            $removed++;
        }
        foreach ($grantAccounts as $account) {
            $this->members->revokeGrantOf($account, $member);
        }

        return new MailTeamRelease(
            removedMemberships: $removed,
            releasedAssignments: $released,
            unmanagedAccountIds: $unmanaged,
            grantRevokedAccountIds: array_values(array_map(static fn (MailAccount $a): int => (int) $a->getKey(), $grantAccounts->all())),
        );
    }
}
