<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMessageHandlingController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\MailClient;

use App\Enums\MailClient\{MailHandlingStatus, MailRight};
use App\Http\Controllers\Controller;
use App\Models\MailClient\{MailAccount, MailMessage, MailMessageHandling};
use App\Models\Platform\User;
use App\Services\MailClient\MailAccountAccess;
use App\Services\MailClient\Team\MailMessageHandlings;
use App\Support\SqidEncoder;
use Illuminate\Contracts\View\View;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\{Rule, ValidationException};

/**
 * Zuständigkeit und Stand einer Nachricht im gemeinsamen Postfach (Feature
 * 209, MVP-2043). Sehen darf, wer liest; ändern, wer bearbeitet — ein reines
 * Leserecht bekommt 403, ohne Mitgliedschaft antwortet jede Route mit 404.
 */
class MailMessageHandlingController extends Controller {
    public function __construct(
        private readonly MailAccountAccess $access,
        private readonly MailMessageHandlings $handlings,
    ) {}

    /** Dialog „Zuweisen“. */
    public function edit(MailMessage $message): View {
        $account = $this->authorizeEdit($message);

        return view('mailclient.team._assign_dialog', [
            'message' => $message,
            'handling' => $this->handlings->for($message)?->loadMissing('assignee:id,name'),
            'assignees' => $this->handlings->assignees($account),
        ]);
    }

    /**
     * `assignee` leer löst die Zuständigkeit. `expected` ist der Stand, den der
     * Dialog gezeigt hat (verstecktes Feld, keine Meldung an die Person); fehlt
     * es, wird nicht verglichen. Ein unlesbarer Wert gilt als „niemand“.
     */
    public function assign(Request $request, MailMessage $message): RedirectResponse {
        $account = $this->authorizeEdit($message);
        $data = $request->validate(['assignee' => ['nullable', 'string', 'max:64']], [], ['assignee' => (string) __('mailclient_team.field.assignee')]);

        $assignee = null;
        if (filled($data['assignee'] ?? null)) {
            $assignee = $this->user($account, (string) $data['assignee']);
            if ($assignee === null) {
                throw ValidationException::withMessages(['assignee' => __('mailclient_team.error.assignee')]);
            }
        }
        $expected = false;
        if ($request->has('expected')) {
            $raw = $request->input('expected');
            $expected = is_string($raw) && $raw !== '' && strlen($raw) <= 64 ? $this->user($account, $raw)?->id : null;
        }

        $this->handlings->assign($this->authUser(), $message, $assignee, $expected);

        return redirect()->route('mailclient.messages.show', $message)->with('success', $assignee !== null
            ? __('mailclient_team.flash.assigned', ['name' => $assignee->name])
            : __('mailclient_team.flash.unassigned'));
    }

    public function status(Request $request, MailMessage $message): RedirectResponse {
        $this->authorizeEdit($message);
        $data = $request->validate(['status' => ['required', Rule::enum(MailHandlingStatus::class)]]);
        $status = MailHandlingStatus::from((string) $data['status']);

        $this->handlings->setStatus($this->authUser(), $message, $status);

        return redirect()->route('mailclient.messages.show', $message)->with('success', $status === MailHandlingStatus::Done
            ? __('mailclient_team.flash.status_done')
            : __('mailclient_team.flash.status_open'));
    }

    /** Ziel von Benachrichtigung und Arbeitsvorrat: die Nachricht, wo sie jetzt liegt. */
    public function show(MailMessageHandling $handling): RedirectResponse {
        Gate::authorize('viewAny', MailAccount::class);
        $user = $this->authUser();
        $account = MailAccount::query()->withoutGlobalScopes()->find($handling->mail_account_id);
        abort_unless($account instanceof MailAccount && $this->access->allows($user, $account, MailRight::Read), 404);

        $message = $this->handlings->currentMessage($user, $handling);
        if ($message === null) {
            return redirect()->toList('mailclient.index', ['account' => $account->sqid])->with('warning', __('mailclient_team.flash.message_gone'));
        }

        return redirect()->route('mailclient.messages.show', $message);
    }

    private function authorizeEdit(MailMessage $message): MailAccount {
        Gate::authorize('viewAny', MailAccount::class);
        abort_unless($message->remote_deleted_at === null && $this->access->allowsMessage($this->authUser(), $message), 404);
        Gate::authorize('update', $message);
        $account = MailAccount::query()->withoutGlobalScopes()->findOrFail($message->mail_account_id);
        abort_if($account->isPersonal(), 404);

        return $account;
    }

    private function user(MailAccount $account, string $sqid): ?User {
        $id = app(SqidEncoder::class)->decode(User::class, $sqid);

        return $id !== null ? User::query()->forOrganization((int) $account->organization_id)->whereKey($id)->first() : null;
    }
}
