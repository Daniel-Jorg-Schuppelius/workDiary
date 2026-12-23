<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailDelegations.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Delegation;

use App\Enums\Calendar\CalendarShareLevel;
use App\Enums\MailClient\MailRight;
use App\Enums\User\Permission as P;
use App\Models\Calendar\CalendarShare;
use App\Models\MailClient\{MailAccount, MailAccountMember};
use App\Models\Platform\User;
use App\Services\MailClient\Delegation\Exceptions\MailDelegationRefusedException;
use App\Services\MailClient\MailAccountAccess;
use App\Services\MailClient\Team\MailAccountMembers;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Mail- und Kalendervertretung mit Frist (Feature 209, MVP-2089).
 *
 * Vertretung wird ausdrücklich vergeben: als befristete Mitgliedschaft an
 * einem gemeinsamen Postfach (Lesen, Bearbeiten, Senden — nie Verwalten) bzw.
 * als befristete Freigabe des eigenen Kalenders. Eine Vertretung aus der
 * Abwesenheitsplanung (`work_delegations`) vererbt keine Rechte. Die Frist
 * prüft jeder Zugriff selbst ({@see MailAccount::scopeAccessibleTo()},
 * {@see \App\Services\Calendar\Sharing\CalendarAccess::sharesFor()}); wer die
 * Vertretung vorher beendet, entzieht sie sofort.
 *
 * Persönliche Postfächer haben genau eine Mitgliedschaft (Eigentümer) und
 * lassen sich deshalb nicht vertreten. Eine unbefristete Mitgliedschaft oder
 * Freigabe wird nie still befristet.
 */
final class MailDelegations {
    /** Längste Vertretung. */
    public const int MAX_DAYS = 366;

    /** @var list<MailRight> */
    public const array MAIL_RIGHTS = [MailRight::Read, MailRight::Edit, MailRight::Send];

    public function __construct(
        private readonly MailAccountAccess $access,
        private readonly MailAccountMembers $members,
    ) {}

    /** @return Collection<int, MailAccount> gemeinsame Postfächer, die die Person verwaltet */
    public function grantableAccounts(User $actor): Collection {
        return $this->access->accounts($actor, MailRight::Manage)->reject(static fn (MailAccount $account): bool => $account->isPersonal())->values();
    }

    /** @return Collection<int, User> aktive interne Personen der Organisation außer der handelnden */
    public function candidates(User $actor): Collection {
        return User::query()->forOrganization((int) $actor->organization_id)
            ->whereKeyNot($actor->getKey())
            ->whereNull('users.deactivated_at')
            ->whereNull('users.customer_id')
            ->orderBy('users.name')
            ->get();
    }

    /**
     * Befristete Mitgliedschaften an Postfächern, die die Person verwaltet.
     *
     * @return Collection<int, MailAccountMember>
     */
    public function grantedMail(User $actor): Collection {
        return MailAccountMember::query()->withoutGlobalScopes()
            ->whereIn('mail_account_id', $this->grantableAccounts($actor)->modelKeys())
            ->whereNotNull('valid_until')
            ->with(['user:id,name', 'account:id,name,email_address'])
            ->orderBy('valid_until')
            ->get();
    }

    /** @return Collection<int, MailAccountMember> eigene befristete Mitgliedschaften */
    public function receivedMail(User $user): Collection {
        return MailAccountMember::query()->withoutGlobalScopes()
            ->where('user_id', $user->getKey())
            ->whereNotNull('valid_until')
            ->with(['account:id,name,email_address', 'creator:id,name'])
            ->orderBy('valid_until')
            ->get();
    }

    /** @return Collection<int, CalendarShare> befristete Freigaben des eigenen Kalenders */
    public function grantedCalendar(User $actor): Collection {
        return CalendarShare::query()->withoutGlobalScopes()
            ->where('organization_id', $actor->organization_id)
            ->where('owner_user_id', $actor->getKey())
            ->whereNotNull('valid_until')
            ->with('grantee:id,name')
            ->orderBy('valid_until')
            ->get();
    }

    /** @return Collection<int, CalendarShare> befristete Freigaben an die Person */
    public function receivedCalendar(User $user): Collection {
        return CalendarShare::query()->withoutGlobalScopes()
            ->where('organization_id', $user->organization_id)
            ->where('grantee_user_id', $user->getKey())
            ->whereNotNull('valid_until')
            ->with('owner:id,name')
            ->orderBy('valid_until')
            ->get();
    }

    /**
     * Vertretung an einem gemeinsamen Postfach bis `$until` (UTC). Eine
     * frühere befristete Vertretung derselben Person wird verlängert bzw.
     * angepasst, eine unbefristete Mitgliedschaft abgewiesen.
     *
     * @param  list<MailRight>  $rights
     *
     * @throws MailDelegationRefusedException
     */
    public function grantMail(User $actor, MailAccount $account, User $deputy, array $rights, CarbonImmutable $until): MailAccountMember {
        if ($account->isPersonal()) {
            throw new MailDelegationRefusedException('personal_account', 'account');
        }
        if (! $this->access->allows($actor, $account, MailRight::Manage)) {
            throw new MailDelegationRefusedException('forbidden', 'account');
        }
        $this->assertDeputy($actor, $deputy);
        if (! $deputy->can(P::MailClientUse->value)) {
            throw new MailDelegationRefusedException('module_right');
        }
        self::assertUntil($until);
        $rights = array_values(array_filter(self::MAIL_RIGHTS, static fn (MailRight $right): bool => in_array($right, $rights, true)));
        if (! in_array(MailRight::Read, $rights, true)) {
            throw new MailDelegationRefusedException('read_required', 'rights');
        }

        return DB::transaction(function () use ($actor, $account, $deputy, $rights, $until): MailAccountMember {
            MailAccount::query()->withoutGlobalScopes()->whereKey($account->getKey())->lockForUpdate()->firstOrFail();
            $existing = MailAccountMember::query()->withoutGlobalScopes()
                ->where('mail_account_id', $account->getKey())
                ->where('user_id', $deputy->getKey())
                ->lockForUpdate()
                ->first();
            if ($existing instanceof MailAccountMember && $existing->valid_until === null) {
                throw new MailDelegationRefusedException('already_member');
            }
            return $existing instanceof MailAccountMember
                ? $this->members->update($actor, $existing, $rights, $until)
                : $this->members->add($actor, $account, $deputy, $rights, $until);
        });
    }

    /**
     * Freigabe des eigenen Kalenders bis `$until` (UTC).
     *
     * @throws MailDelegationRefusedException
     */
    public function grantCalendar(User $actor, User $deputy, CalendarShareLevel $level, CarbonImmutable $until): CalendarShare {
        $this->assertDeputy($actor, $deputy);
        self::assertUntil($until);

        return DB::transaction(function () use ($actor, $deputy, $level, $until): CalendarShare {
            $existing = CalendarShare::query()->withoutGlobalScopes()
                ->where('owner_user_id', $actor->getKey())
                ->where('grantee_user_id', $deputy->getKey())
                ->lockForUpdate()
                ->first();
            if ($existing instanceof CalendarShare && $existing->valid_until === null) {
                throw new MailDelegationRefusedException('already_shared');
            }
            $share = $existing ?? new CalendarShare;
            $share->forceFill([
                'organization_id' => (int) $actor->organization_id,
                'owner_user_id' => (int) $actor->getKey(),
                'grantee_user_id' => (int) $deputy->getKey(),
                'level' => $level,
                'valid_until' => $until,
                'created_by' => $share->exists ? $share->created_by : $actor->getKey(),
                'updated_by' => $actor->getKey(),
            ])->save();

            return $share;
        });
    }

    /** Beenden darf, wer das Postfach verwaltet, und die Vertretung selbst. */
    public function canEndMail(User $actor, MailAccountMember $member): bool {
        if ($member->valid_until === null) {
            return false;
        }
        $account = MailAccount::query()->withoutGlobalScopes()->find($member->mail_account_id);

        return $account instanceof MailAccount
            && ((int) $member->user_id === (int) $actor->getKey() || $this->access->allows($actor, $account, MailRight::Manage));
    }

    /** @throws MailDelegationRefusedException */
    public function endMail(User $actor, MailAccountMember $member): void {
        if (! $this->canEndMail($actor, $member)) {
            throw new MailDelegationRefusedException('forbidden', 'member');
        }
        $account = MailAccount::query()->withoutGlobalScopes()->findOrFail($member->mail_account_id);
        // Zuständigkeiten und eine Anbieter-Anmeldung der Person gehen mit, wie beim Entfernen im Team.
        $this->members->detach($account, $member, true);
    }

    public function canEndCalendar(User $actor, CalendarShare $share): bool {
        return $share->valid_until !== null
            && in_array((int) $actor->getKey(), [(int) $share->owner_user_id, (int) $share->grantee_user_id], true);
    }

    /** @throws MailDelegationRefusedException */
    public function endCalendar(User $actor, CalendarShare $share): void {
        if (! $this->canEndCalendar($actor, $share)) {
            throw new MailDelegationRefusedException('forbidden', 'share');
        }
        CalendarShare::query()->withoutGlobalScopes()->whereKey($share->getKey())->delete();
    }

    /**
     * Räumt abgelaufene Vertretungen ab. Der Zugriff endete schon mit der Frist
     * (`inForce()`); übrig blieben Zuweisungen, eine Anbieter-Anmeldung und die
     * Zeile auf der Team-Seite.
     *
     * @return array{mail: int, calendar: int}
     */
    public function endExpired(CarbonImmutable $now, ?int $organizationId = null): array {
        $cutoff = $now->utc()->format('Y-m-d H:i:s');
        $mail = 0;
        MailAccountMember::query()->withoutGlobalScopes()
            ->whereNotNull('valid_until')
            ->where('valid_until', '<', $cutoff)
            ->when($organizationId !== null, static fn ($query) => $query->where('organization_id', $organizationId))
            ->chunkById(100, function (Collection $members) use (&$mail): void {
                foreach ($members as $member) {
                    $account = MailAccount::query()->withoutGlobalScopes()->find($member->mail_account_id);
                    if ($account instanceof MailAccount) {
                        $this->members->detach($account, $member, false);
                        $mail++;
                    }
                }
            });

        $calendar = CalendarShare::query()->withoutGlobalScopes()
            ->whereNotNull('valid_until')
            ->where('valid_until', '<', $cutoff)
            ->when($organizationId !== null, static fn ($query) => $query->where('organization_id', $organizationId))
            ->delete();

        return ['mail' => $mail, 'calendar' => (int) $calendar];
    }

    /** @throws MailDelegationRefusedException */
    private function assertDeputy(User $actor, User $deputy): void {
        if ((int) $deputy->getKey() === (int) $actor->getKey()) {
            throw new MailDelegationRefusedException('self');
        }
        if ((int) $deputy->organization_id !== (int) $actor->organization_id || $deputy->isDeactivated() || $deputy->isCustomer()) {
            throw new MailDelegationRefusedException('user');
        }
    }

    /** @throws MailDelegationRefusedException */
    private static function assertUntil(CarbonImmutable $until): void {
        $now = CarbonImmutable::now();
        if ($until->lessThanOrEqualTo($now)) {
            throw new MailDelegationRefusedException('until_past', 'valid_until');
        }
        if ($until->greaterThan($now->addDays(self::MAX_DAYS))) {
            throw new MailDelegationRefusedException('until_long', 'valid_until');
        }
    }
}
