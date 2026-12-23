<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailInvitationController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\MailClient;

use App\Enums\MailClient\{MailDispatchStatus, MailInvitationResponse};
use App\Http\Controllers\Controller;
use App\Models\MailClient\{MailAccount, MailMessage};
use App\Models\Platform\User;
use App\Services\MailClient\Invitations\Dto\InvitationOutcome;
use App\Services\MailClient\Invitations\Exceptions\MailInvitationNotApplicableException;
use App\Services\MailClient\Invitations\{InvitationConflicts, MailInvitationReader, MailInvitations};
use App\Services\MailClient\{MailAccountAccess, MailErrorText};
use App\Services\MailClient\Reading\MailReader;
use App\Support\Sqid;
use Illuminate\Contracts\View\View;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Einladungen an einer Mail (Feature 209, MVP-2085): annehmen, vorläufig,
 * ablehnen mit iTIP-Antwort aus einem Postfach der Person, Absage übernehmen.
 * Ohne Leserecht an der Mail 404; was die Mail am Kalender ändern darf,
 * entscheidet {@see MailInvitations}.
 */
class MailInvitationController extends Controller {
    public function __construct(
        private readonly MailAccountAccess $access,
        private readonly MailInvitationReader $invitationReader,
        private readonly MailInvitations $invitations,
        private readonly InvitationConflicts $conflicts,
        private readonly MailReader $reader,
    ) {}

    public function create(MailMessage $message, string $response): View {
        $user = $this->readable($message);
        $answer = MailInvitationResponse::from($response);
        $invitation = $this->invitationReader->forMessage($message);
        abort_if($invitation === null, 404);
        $assessment = $this->invitations->assess($user, $message, $invitation);
        $accounts = $this->invitations->replyAccounts($user);
        $linked = $assessment->link()?->event_id;

        return view('mailclient.invitations._dialog', [
            'message' => $message,
            'response' => $answer,
            'invitation' => $invitation,
            'assessment' => $assessment,
            'block' => $this->invitations->calendarBlock($user),
            'accounts' => $accounts,
            'defaultAccount' => $accounts->firstWhere('id', $message->mail_account_id) ?? $accounts->first(),
            'own' => $answer->keepsEvent() ? $this->conflicts->own($user, $invitation, $linked) : collect(),
            'clientKey' => (string) Str::uuid(),
        ]);
    }

    public function store(Request $request, MailMessage $message, string $response): RedirectResponse {
        $user = $this->readable($message);
        $answer = MailInvitationResponse::from($response);
        $data = $request->validate([
            'send_reply' => ['sometimes', 'boolean'],
            'reply_account' => ['nullable', 'string', 'max:64'],
            'idempotency_key' => ['required', 'uuid'],
        ], [], [
            'send_reply' => (string) __('mailclient_invitations.field.send_reply'),
            'reply_account' => (string) __('mailclient_invitations.field.reply_account'),
        ]);

        $from = null;
        if ($request->boolean('send_reply')) {
            $id = Sqid::decode(MailAccount::class, $data['reply_account'] ?? null);
            $from = $id !== null ? $this->invitations->replyAccounts($user)->firstWhere('id', $id) : null;
            if (! $from instanceof MailAccount) {
                return back()->withErrors(['reply_account' => (string) __('mailclient_invitations.error.reply_account')]);
            }
        }

        try {
            $outcome = $this->invitations->respond($user, $message, $answer, $from, (string) $data['idempotency_key']);
        } catch (MailInvitationNotApplicableException $e) {
            return $this->notApplicable($message, $e);
        }

        return $this->finish($message, $outcome, (string) __('mailclient_invitations.flash.' . $answer->value));
    }

    public function cancel(MailMessage $message): RedirectResponse {
        $user = $this->readable($message);
        try {
            $outcome = $this->invitations->cancel($user, $message);
        } catch (MailInvitationNotApplicableException $e) {
            return $this->notApplicable($message, $e);
        }

        return $this->finish($message, $outcome, (string) __('mailclient_invitations.flash.cancelled'));
    }

    private function readable(MailMessage $message): User {
        Gate::authorize('viewAny', MailAccount::class);
        $user = $this->authUser();
        abort_unless($message->remote_deleted_at === null && $this->access->allowsMessage($user, $message), 404);
        // Die Anhangsliste (IMAP: Kalenderteil) entsteht beim Öffnen.
        $this->reader->open($user, $message);

        return $user;
    }

    private function notApplicable(MailMessage $message, MailInvitationNotApplicableException $e): RedirectResponse {
        return redirect()->route('mailclient.messages.show', $message)
            ->with('warning', (string) __('mailclient_invitations.flash.not_applicable', ['reason' => __('mailclient_invitations.state.' . ($e->state->value ?? 'unsupported'))]));
    }

    private function finish(MailMessage $message, InvitationOutcome $outcome, string $done): RedirectResponse {
        $redirect = redirect()->route('mailclient.messages.show', $message)->with('success', $done);
        $warnings = [];
        if ($outcome->notice !== null) {
            $warnings[] = (string) __('mailclient_invitations.notice.' . $outcome->notice);
        }
        if ($outcome->sendError !== null) {
            $warnings[] = (string) __('mailclient_invitations.reply.failed', ['reason' => MailErrorText::forSend($outcome->sendError)]);
        } elseif ($outcome->dispatch !== null) {
            $status = $outcome->dispatch->status;
            if (in_array($status, [MailDispatchStatus::Rejected, MailDispatchStatus::Unknown], true)) {
                $warnings[] = (string) __('mailclient_invitations.reply.failed', ['reason' => MailErrorText::forSend($outcome->dispatch->error_code)]);
            } else {
                $redirect->with('info', (string) __($status === MailDispatchStatus::Accepted ? 'mailclient_invitations.reply.sent' : 'mailclient_invitations.reply.queued'));
            }
        }

        return $warnings !== [] ? $redirect->with('warning', implode(' ', $warnings)) : $redirect;
    }
}
