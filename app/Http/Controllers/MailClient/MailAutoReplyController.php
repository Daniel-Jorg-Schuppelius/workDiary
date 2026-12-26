<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAutoReplyController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\MailClient;

use App\Enums\MailClient\{MailAutoReplyAudience, MailAutoReplyMode, MailMailboxSettingsState, MailRight};
use App\Http\Controllers\Controller;
use App\Models\MailClient\MailAccount;
use App\Models\Platform\User;
use App\Services\MailClient\AutoReply\Exceptions\{MailAutoReplyConflictException, MailAutoReplyRefusedException};
use App\Services\MailClient\AutoReply\{MailAutoReplies, MailAutoReplySetting};
use App\Services\MailClient\Exceptions\MailProviderException;
use App\Services\MailClient\{MailAccountAccess, MailErrorText};
use App\Services\MailClient\Organize\Exceptions\MailCategoryRefusedException;
use App\Support\Tz;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\{Rule, ValidationException};

/**
 * Abwesenheitsnotiz eines Postfachs beim Anbieter (MVP-2089) und die
 * Übernahme der Outlook-Kategorienfarben. Die Seite zeigt immer den Stand
 * beim Anbieter; ohne Fähigkeit „nicht verfügbar“, ohne Zustimmung den Weg
 * dorthin.
 */
class MailAutoReplyController extends Controller {
    public function __construct(
        private readonly MailAccountAccess $access,
        private readonly MailAutoReplies $autoReplies,
    ) {}

    public function show(MailAccount $account): View {
        $user = $this->reader($account);
        $state = $this->autoReplies->state($account);
        $current = null;
        $error = null;
        if ($state === MailMailboxSettingsState::Available) {
            try {
                $current = $this->autoReplies->current($user, $account);
            } catch (MailAutoReplyRefusedException) {
                $current = null;
            } catch (MailProviderException $e) {
                $error = MailErrorText::forSync($e->errorCode());
            }
        }

        return view('mailclient.autoreply.show', [
            'account' => $account,
            'state' => $state,
            'current' => $current,
            'error' => $error,
            'activeNow' => $current?->isActiveAt(CarbonImmutable::now()) ?? false,
            'competing' => $this->autoReplies->hasCompetingAutomation($account),
            'canManage' => $this->access->allows($user, $account, MailRight::Manage),
            'consentAction' => $this->autoReplies->consentAction($user, $account, MailAutoReplies::RETURN_AUTOREPLY),
        ]);
    }

    public function edit(MailAccount $account): View {
        $user = $this->manager($account);

        try {
            $current = $this->autoReplies->current($user, $account);
        } catch (MailAutoReplyRefusedException) {
            abort(404);
        } catch (MailProviderException $e) {
            return view('mailclient.autoreply._dialog', ['account' => $account, 'current' => null, 'error' => MailErrorText::forSync($e->errorCode())]);
        }

        return view('mailclient.autoreply._dialog', ['account' => $account, 'current' => $current, 'error' => null]);
    }

    public function update(Request $request, MailAccount $account): RedirectResponse {
        $user = $this->manager($account);
        $data = $request->validate([
            'mode' => ['required', Rule::in([MailAutoReplyMode::Off->value, MailAutoReplyMode::Scheduled->value])],
            'audience' => ['required', Rule::enum(MailAutoReplyAudience::class)],
            'internal_text' => ['nullable', 'string', 'max:' . MailAutoReplies::MAX_TEXT],
            'external_text' => ['nullable', 'string', 'max:' . MailAutoReplies::MAX_TEXT],
            'starts_at' => ['nullable', 'required_if:mode,' . MailAutoReplyMode::Scheduled->value, 'date'],
            'ends_at' => ['nullable', 'required_if:mode,' . MailAutoReplyMode::Scheduled->value, 'date', 'after:starts_at'],
            'fingerprint' => ['required', 'string', 'max:128'],
            'overwrite' => ['nullable', 'boolean'],
        ], [], $this->attributes());

        $mode = MailAutoReplyMode::from((string) $data['mode']);
        $scheduled = $mode === MailAutoReplyMode::Scheduled;
        $wanted = new MailAutoReplySetting(
            mode: $mode,
            audience: MailAutoReplyAudience::from((string) $data['audience']),
            internalText: trim((string) ($data['internal_text'] ?? '')),
            externalText: trim((string) ($data['external_text'] ?? '')),
            // datetime-local ist Ortszeit.
            startsAt: $scheduled ? Tz::parse((string) $data['starts_at']) : null,
            endsAt: $scheduled ? Tz::parse((string) $data['ends_at']) : null,
        );

        try {
            $saved = $this->autoReplies->save($user, $account, $wanted, (string) $data['fingerprint'], (bool) ($data['overwrite'] ?? false));
        } catch (MailAutoReplyConflictException) {
            throw ValidationException::withMessages(['overwrite' => __('mailclient_rules.autoreply.error.conflict')]);
        } catch (MailAutoReplyRefusedException $e) {
            throw ValidationException::withMessages([$e->field => __('mailclient_rules.autoreply.error.' . $e->reason)]);
        } catch (MailProviderException $e) {
            return redirect()->route('mailclient.accounts.autoreply.show', $account)
                ->with('error', __('mailclient_rules.autoreply.error.provider', ['error' => MailErrorText::forSync($e->errorCode())]));
        }

        return redirect()->route('mailclient.accounts.autoreply.show', $account)
            ->with('success', __('mailclient_rules.autoreply.flash.' . ($saved->mode === MailAutoReplyMode::Off ? 'off' : 'saved')));
    }

    /** „Outlook-Farben übernehmen“ auf der Kategorienseite. */
    public function adoptColors(MailAccount $account): RedirectResponse {
        $user = $this->manager($account);
        Gate::authorize('edit', $account);
        $back = redirect()->route('mailclient.accounts.categories.index', $account);

        try {
            $count = $this->autoReplies->adoptOutlookColors($user, $account);
        } catch (MailAutoReplyRefusedException $e) {
            return $back->with('error', __('mailclient_rules.autoreply.error.' . $e->reason));
        } catch (MailCategoryRefusedException $e) {
            return $back->with('error', MailCategoryController::reason($e));
        } catch (MailProviderException $e) {
            return $back->with('error', __('mailclient_rules.autoreply.error.provider', ['error' => MailErrorText::forSync($e->errorCode())]));
        }

        return $back->with('success', __('mailclient_rules.colors.flash.adopted', ['count' => $count]));
    }

    private function reader(MailAccount $account): User {
        Gate::authorize('viewAny', MailAccount::class);
        $user = $this->authUser();
        abort_unless($this->access->allows($user, $account, MailRight::Read), 404);

        return $user;
    }

    private function manager(MailAccount $account): User {
        $user = $this->reader($account);
        Gate::authorize('update', $account);

        return $user;
    }

    /** @return array<string, string> */
    private function attributes(): array {
        $out = [];
        foreach (['mode', 'audience', 'internal_text', 'external_text', 'starts_at', 'ends_at', 'overwrite'] as $field) {
            $out[$field] = (string) __('mailclient_rules.autoreply.field.' . $field);
        }

        return $out;
    }
}
