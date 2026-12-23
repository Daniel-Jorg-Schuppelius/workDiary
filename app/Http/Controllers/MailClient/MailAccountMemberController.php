<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAccountMemberController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\MailClient;

use App\Enums\MailClient\MailRight;
use App\Enums\User\Permission as P;
use App\Http\Controllers\Controller;
use App\Models\MailClient\{MailAccount, MailAccountMember};
use App\Models\Platform\User;
use App\Services\MailClient\Team\MailAccountMembers;
use App\Support\SqidEncoder;
use Illuminate\Contracts\View\View;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Mitglieder eines gemeinsamen Postfachs (Feature 209, MVP-2043). Nur mit
 * Recht „Verwalten“; ohne Mitgliedschaft antwortet jede Route mit 404, ein
 * persönliches Postfach hat keine Mitgliederseite.
 */
class MailAccountMemberController extends Controller {
    /** @var array<string, list<string>> */
    private const array RIGHT_RULES = [
        'can_read' => ['sometimes', 'boolean'],
        'can_edit' => ['sometimes', 'boolean'],
        'can_send' => ['sometimes', 'boolean'],
        'can_manage' => ['sometimes', 'boolean'],
    ];

    public function __construct(private readonly MailAccountMembers $members) {}

    public function index(MailAccount $account): View {
        $this->authorizeShared($account);
        $members = $this->members->members($account);

        return view('mailclient.team.members', [
            'account' => $account,
            'members' => $members,
            'withoutModule' => $members->mapWithKeys(static fn (MailAccountMember $member): array => [
                $member->id => $member->user instanceof User && ! $member->user->can(P::MailClientUse->value),
            ])->filter()->all(),
            'selfId' => (int) $this->authUser()->id,
        ]);
    }

    public function create(MailAccount $account): View {
        $this->authorizeShared($account);

        return view('mailclient.team._member_dialog', [
            'account' => $account,
            'member' => null,
            'candidates' => $this->members->candidates($account),
        ]);
    }

    public function store(Request $request, MailAccount $account): RedirectResponse {
        $this->authorizeShared($account);
        $data = $request->validate(['user' => ['required', 'string', 'max:64'], ...self::RIGHT_RULES], [], $this->attributes());
        $userId = app(SqidEncoder::class)->decode(User::class, (string) $data['user']);
        $user = $userId !== null ? User::query()->forOrganization((int) $account->organization_id)->whereKey($userId)->first() : null;
        if (! $user instanceof User) {
            throw ValidationException::withMessages(['user' => __('mailclient_team.error.user')]);
        }

        $this->members->add($this->authUser(), $account, $user, $this->rights($request));

        return redirect()->toList('mailclient.accounts.members.index', ['account' => $account])
            ->with('success', __('mailclient_team.flash.added', ['name' => $user->name]));
    }

    public function edit(MailAccount $account, MailAccountMember $member): View {
        $this->authorizeMember($account, $member);

        return view('mailclient.team._member_dialog', [
            'account' => $account,
            'member' => $member->loadMissing('user'),
            'candidates' => null,
        ]);
    }

    public function update(Request $request, MailAccount $account, MailAccountMember $member): RedirectResponse {
        $this->authorizeMember($account, $member);
        $request->validate(self::RIGHT_RULES, [], $this->attributes());

        $this->members->update($this->authUser(), $member, $this->rights($request));

        return redirect()->toList('mailclient.accounts.members.index', ['account' => $account])
            ->with('success', __('mailclient_team.flash.updated', ['name' => (string) $member->user?->name]));
    }

    public function destroy(MailAccount $account, MailAccountMember $member): RedirectResponse {
        $this->authorizeMember($account, $member);
        $name = (string) $member->user?->name;

        $this->members->remove($this->authUser(), $member);

        return redirect()->toList('mailclient.accounts.members.index', ['account' => $account])
            ->with('success', __('mailclient_team.flash.removed', ['name' => $name]));
    }

    /** @return list<MailRight> */
    private function rights(Request $request): array {
        return array_values(array_filter(MailRight::cases(), static fn (MailRight $right): bool => $request->boolean($right->column())));
    }

    /** @return array<string, string> */
    private function attributes(): array {
        return [
            'user' => (string) __('mailclient_team.field.user'),
            'can_read' => MailRight::Read->label(),
            'can_edit' => MailRight::Edit->label(),
            'can_send' => MailRight::Send->label(),
            'can_manage' => MailRight::Manage->label(),
        ];
    }

    private function authorizeShared(MailAccount $account): void {
        Gate::authorize('update', $account);
        abort_if($account->isPersonal(), 404);
    }

    private function authorizeMember(MailAccount $account, MailAccountMember $member): void {
        $this->authorizeShared($account);
        abort_unless((int) $member->mail_account_id === (int) $account->id, 404);
    }
}
