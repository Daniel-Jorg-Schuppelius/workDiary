<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAccountMembers.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Team;

use App\Enums\MailClient\{MailAccountEventKind, MailAccountStatus, MailRight};
use App\Models\MailClient\{MailAccount, MailAccountMember};
use App\Models\Platform\User;
use App\Plugins\Support\SerializedBearerAuthentication;
use App\Services\MailClient\MailAccountAccess;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Mitglieder eines gemeinsamen Postfachs (Feature 209, MVP-2043): Lesen,
 * Bearbeiten, Senden und Verwalten getrennt. Nur wer verwaltet, ändert sie;
 * mindestens ein aktives Mitglied verwaltet immer. Persönliche Postfächer
 * behalten genau ihre eine Mitgliedschaft.
 *
 * Vergabe und Entzug schreibt das Mitgliedsmodell ohne Inhalt ins
 * Kontojournal (Akteur, betroffene Person, Rechte). Der Entzug wirkt sofort,
 * weil jede Prüfung über {@see MailAccountAccess} frisch liest; zusätzlich
 * werden Zuständigkeiten der Person im Postfach frei. Wer die Anmeldung beim
 * Anbieter erteilt hat, nimmt sie beim Austritt mit: das Postfach braucht
 * dann eine neue Anmeldung.
 */
final class MailAccountMembers {
    public function __construct(
        private readonly MailAccountAccess $access,
        private readonly MailMessageHandlings $handlings,
    ) {}

    /** @return Collection<int, MailAccountMember> */
    public function members(MailAccount $account): Collection {
        return MailAccountMember::query()->withoutGlobalScopes()
            ->where('mail_account_members.mail_account_id', $account->getKey())
            ->join('users', 'users.id', '=', 'mail_account_members.user_id')
            ->orderBy('users.name')
            ->select('mail_account_members.*')
            ->with('user')
            ->get();
    }

    /**
     * Aktive interne Personen der Organisation, die noch nicht Mitglied sind.
     *
     * @return Collection<int, User>
     */
    public function candidates(MailAccount $account): Collection {
        return User::query()->forOrganization((int) $account->organization_id)
            ->whereNull('users.deactivated_at')
            ->whereNull('users.customer_id')
            ->whereNotIn('users.id', MailAccountMember::query()->withoutGlobalScopes()->where('mail_account_id', $account->getKey())->select('user_id'))
            ->orderBy('users.name')
            ->get();
    }

    /**
     * @param  list<MailRight>  $rights
     * @param  CarbonImmutable|null  $validUntil  Ende einer Vertretung (UTC), steht so schon im ersten Journaleintrag
     *
     * @throws AuthorizationException ohne Recht „Verwalten“
     * @throws ValidationException bei persönlichem Postfach, unzulässiger Person oder Rechten
     */
    public function add(User $actor, MailAccount $account, User $user, array $rights, ?CarbonImmutable $validUntil = null): MailAccountMember {
        $this->authorizeManage($actor, $account);
        $this->assertShared($account);
        $columns = $this->columns($rights);
        if ((int) $user->organization_id !== (int) $account->organization_id || $user->isDeactivated() || $user->isCustomer()) {
            throw ValidationException::withMessages(['user' => __('mailclient_team.error.user')]);
        }

        return DB::transaction(function () use ($actor, $account, $user, $columns, $validUntil): MailAccountMember {
            $this->lockAccount($account);
            $exists = MailAccountMember::query()->withoutGlobalScopes()
                ->where('mail_account_id', $account->getKey())
                ->where('user_id', $user->getKey())
                ->exists();
            if ($exists) {
                throw ValidationException::withMessages(['user' => __('mailclient_team.error.already_member', ['name' => $user->name])]);
            }

            return MailAccountMember::query()->withoutGlobalScopes()->create([
                'organization_id' => $account->organization_id,
                'mail_account_id' => $account->getKey(),
                'user_id' => $user->getKey(),
                'created_by' => $actor->getKey(),
                'valid_until' => $validUntil,
                ...$columns,
            ]);
        });
    }

    /**
     * @param  list<MailRight>  $rights
     * @param  CarbonImmutable|null  $validUntil  neues Ende einer Vertretung; null lässt die Frist unverändert
     *
     * @throws AuthorizationException ohne Recht „Verwalten“
     * @throws ValidationException bei persönlichem Postfach, Rechten oder ohne verbleibendes Verwalten
     */
    public function update(User $actor, MailAccountMember $member, array $rights, ?CarbonImmutable $validUntil = null): MailAccountMember {
        $account = $this->accountOf($member);
        $this->authorizeManage($actor, $account);
        $this->assertShared($account);
        $columns = $this->columns($rights);

        $member = DB::transaction(function () use ($account, $member, $columns, $validUntil): MailAccountMember {
            $this->lockAccount($account);
            $locked = MailAccountMember::query()->withoutGlobalScopes()->whereKey($member->getKey())->lockForUpdate()->firstOrFail();
            // Verwalten ist unbefristet; mit der Frist liefe es sonst samt Mitgliederpflege aus.
            if ($columns['can_manage'] && ($validUntil ?? $locked->valid_until) !== null) {
                throw ValidationException::withMessages(['rights' => __('mailclient_team.error.delegate_manage')]);
            }
            if (! $columns['can_manage'] && $locked->can_manage) {
                $this->assertOtherManager($account, $locked);
            }
            $locked->forceFill($validUntil !== null ? [...$columns, 'valid_until' => $validUntil] : $columns)->save();

            return $locked;
        });
        if (! $member->can_read) {
            $this->handlings->releaseAssignments($this->userOf($member), $account);
        }

        return $member;
    }

    /**
     * @throws AuthorizationException ohne Recht „Verwalten“
     * @throws ValidationException bei persönlichem Postfach oder beim letzten verwaltenden Mitglied
     */
    public function remove(User $actor, MailAccountMember $member): void {
        $account = $this->accountOf($member);
        $this->authorizeManage($actor, $account);
        $this->assertShared($account);
        $this->detach($account, $member, true);
    }

    /**
     * Entfernt die Mitgliedschaft samt Zuständigkeiten und Anbieter-Anmeldung
     * der Person. `$keepManager` false nur beim Austritt: dann darf das
     * Postfach ohne Verwalter zurückbleiben (der Aufrufer meldet es).
     *
     * @return bool ob die Person die letzte Verwalterin war
     */
    public function detach(MailAccount $account, MailAccountMember $member, bool $keepManager): bool {
        $lastManager = DB::transaction(function () use ($account, $member, $keepManager): bool {
            $this->lockAccount($account);
            $locked = MailAccountMember::query()->withoutGlobalScopes()->whereKey($member->getKey())->lockForUpdate()->first();
            if (! $locked instanceof MailAccountMember) {
                return false;
            }
            $lastManager = $locked->can_manage && ! $this->hasOtherManager($account, $locked);
            if ($lastManager && $keepManager) {
                throw ValidationException::withMessages(['member' => __('mailclient_team.error.last_manager')]);
            }
            $locked->delete();

            return $lastManager;
        });

        $user = $this->userOf($member);
        $this->handlings->releaseAssignments($user, $account);
        $this->revokeGrantOf($account, $user);

        return $lastManager;
    }

    /**
     * Gemeinsames Postfach mit Anmeldung dieser Person: Tokens verwerfen, neue
     * Anmeldung nötig. Sonst arbeitete das Team mit dem Zugang einer Person
     * weiter, die das Postfach nicht mehr nutzen darf.
     *
     * @return bool ob eine Anmeldung verworfen wurde
     */
    public function revokeGrantOf(MailAccount $account, User $user): bool {
        $holder = MailAccount::query()->withoutGlobalScopes()->whereKey($account->getKey())->value('oauth_user_id');
        if ($holder === null || (int) $holder !== (int) $user->getKey() || $account->isPersonal()) {
            return false;
        }
        // Dieselbe Sperre wie die Token-Erneuerung: ein laufender Refresh schreibt danach keine Tokens zurück.
        SerializedBearerAuthentication::lock($account)->block(30, function () use ($account, $user): void {
            DB::transaction(function () use ($account, $user): void {
                $locked = $this->lockAccount($account);
                if ((int) $locked->oauth_user_id !== (int) $user->getKey()) {
                    return;
                }
                $locked->forceFill([
                    'oauth_access_token' => null,
                    'oauth_refresh_token' => null,
                    'oauth_expires_at' => null,
                    'oauth_user_id' => null,
                ]);
                if ($locked->status !== MailAccountStatus::AuthFailed && $locked->status->canTransitionTo(MailAccountStatus::AuthFailed)) {
                    $locked->forceFill(['status' => MailAccountStatus::AuthFailed]);
                }
                $locked->save();
                $locked->record(MailAccountEventKind::AuthFailed, ['error' => 'grant_holder_removed', 'user_id' => (int) $user->getKey()]);
            });
        });
        $account->refresh();

        return true;
    }

    /**
     * @param  list<MailRight>  $rights
     * @return array{can_read: bool, can_edit: bool, can_send: bool, can_manage: bool}
     */
    private function columns(array $rights): array {
        $has = static fn (MailRight $right): bool => in_array($right, $rights, true);
        $columns = ['can_read' => $has(MailRight::Read), 'can_edit' => $has(MailRight::Edit), 'can_send' => $has(MailRight::Send), 'can_manage' => $has(MailRight::Manage)];
        if (! in_array(true, $columns, true)) {
            throw ValidationException::withMessages(['rights' => __('mailclient_team.error.no_rights')]);
        }
        if (($columns['can_edit'] || $columns['can_send']) && ! $columns['can_read']) {
            throw ValidationException::withMessages(['rights' => __('mailclient_team.error.read_required')]);
        }

        return $columns;
    }

    private function assertOtherManager(MailAccount $account, MailAccountMember $member): void {
        if (! $this->hasOtherManager($account, $member)) {
            throw ValidationException::withMessages(['rights' => __('mailclient_team.error.last_manager')]);
        }
    }

    /** Nur aktive Personen zählen — ein deaktiviertes Konto verwaltet nichts. */
    private function hasOtherManager(MailAccount $account, MailAccountMember $member): bool {
        return MailAccountMember::query()->withoutGlobalScopes()
            ->where('mail_account_id', $account->getKey())
            ->whereKeyNot($member->getKey())
            ->where('can_manage', true)
            ->whereHas('user', static fn ($q) => $q->whereNull('users.deactivated_at'))
            ->exists();
    }

    /** @throws AuthorizationException */
    private function authorizeManage(User $actor, MailAccount $account): void {
        if (! $this->access->allows($actor, $account, MailRight::Manage)) {
            throw new AuthorizationException((string) __('mailclient_team.error.manage_forbidden'));
        }
    }

    private function assertShared(MailAccount $account): void {
        if ($account->isPersonal()) {
            throw ValidationException::withMessages(['user' => __('mailclient_team.error.personal')]);
        }
    }

    private function lockAccount(MailAccount $account): MailAccount {
        return MailAccount::query()->withoutGlobalScopes()->whereKey($account->getKey())->lockForUpdate()->firstOrFail();
    }

    private function accountOf(MailAccountMember $member): MailAccount {
        return MailAccount::query()->withoutGlobalScopes()->findOrFail($member->mail_account_id);
    }

    private function userOf(MailAccountMember $member): User {
        return User::query()->withoutGlobalScopes()->whereKey($member->user_id)->firstOrFail();
    }
}
