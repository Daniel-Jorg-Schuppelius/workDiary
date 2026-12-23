<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailRuleController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\MailClient;

use App\Enums\MailClient\{MailFolderRole, MailMailboxSettingsState, MailRight, MailRuleActionType, MailRuleKind, MailRuleOutcome};
use App\Http\Controllers\Controller;
use App\Http\Requests\MailClient\SaveMailRuleRequest;
use App\Models\Customer\Customer;
use App\Models\MailClient\{MailAccount, MailCategory, MailFolder, MailMessage, MailRule};
use App\Models\Platform\User;
use App\Models\Project\Project;
use App\Services\MailClient\AutoReply\Exceptions\MailAutoReplyRefusedException;
use App\Services\MailClient\AutoReply\MailAutoReplies;
use App\Services\MailClient\Exceptions\MailProviderException;
use App\Services\MailClient\{MailAccountAccess, MailErrorText};
use App\Services\MailClient\Rules\Exceptions\MailRuleRefusedException;
use App\Services\MailClient\Rules\{MailRuleConditions, MailRuleRunner, MailRules};
use App\Services\MailClient\Team\MailMessageHandlings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Regeln und Schnellaktionen eines Postfachs (MVP-2089). Die Seite zeigt je
 * Regel, dass sie in workDiary läuft, und daneben die Regeln beim Anbieter —
 * oder ehrlich, dass der Anbieter sie nicht zeigt.
 */
class MailRuleController extends Controller {
    /** Leere Bedingungszeilen im Dialog. */
    private const int FORM_ROWS = 4;

    private const int PROJECT_CHOICES = 500;

    public function __construct(
        private readonly MailAccountAccess $access,
        private readonly MailRules $rules,
        private readonly MailRuleRunner $runner,
        private readonly MailAutoReplies $settings,
    ) {}

    public function index(MailAccount $account): View {
        $user = $this->reader($account);
        $rules = $this->rules->forAccount($user, $account);
        $state = $this->settings->state($account);
        $serverRules = null;
        $serverError = null;
        if ($state === MailMailboxSettingsState::Available) {
            try {
                $serverRules = $this->settings->serverRules($user, $account);
            } catch (MailAutoReplyRefusedException) {
                $serverRules = null;
            } catch (MailProviderException $e) {
                $serverError = MailErrorText::forSync($e->errorCode());
            }
        }

        return view('mailclient.rules.index', [
            'account' => $account,
            'rules' => $rules,
            'results' => $this->rules->results($rules),
            'editable' => $rules->filter(fn (MailRule $rule): bool => $this->rules->editable($user, $rule))->modelKeys(),
            'manageable' => $rules->filter(fn (MailRule $rule): bool => $this->rules->manageable($user, $rule))->modelKeys(),
            'settingsState' => $state,
            'serverRules' => $serverRules,
            'serverError' => $serverError,
            'consentAction' => $this->settings->consentAction($user, $account, MailAutoReplies::RETURN_AUTOREPLY),
        ]);
    }

    public function create(Request $request, MailAccount $account): View {
        $user = $this->reader($account);
        $kind = MailRuleKind::tryFrom((string) $request->query('kind')) ?? MailRuleKind::Rule;

        return view('mailclient.rules._dialog', $this->dialog($user, $account, null, $kind));
    }

    public function store(SaveMailRuleRequest $request, MailAccount $account): RedirectResponse {
        $user = $this->reader($account);
        $kind = MailRuleKind::tryFrom((string) $request->validated('kind')) ?? MailRuleKind::Rule;
        $rule = $this->refusable(fn (): MailRule => $this->rules->save($user, $account, null, $request->toInput($kind)));

        return redirect()->route('mailclient.accounts.rules.index', $account)
            ->with('success', __('mailclient_rules.flash.created.' . $rule->kind->value, ['name' => $rule->name]));
    }

    public function edit(MailRule $mailRule): View {
        $account = $this->accountOf($mailRule);
        $user = $this->reader($account);
        abort_unless($this->rules->editable($user, $mailRule), 404);

        return view('mailclient.rules._dialog', $this->dialog($user, $account, $mailRule, $mailRule->kind));
    }

    public function update(SaveMailRuleRequest $request, MailRule $mailRule): RedirectResponse {
        $account = $this->accountOf($mailRule);
        $user = $this->reader($account);
        abort_unless($this->rules->editable($user, $mailRule), 404);
        $this->refusable(fn (): MailRule => $this->rules->save($user, $account, $mailRule, $request->toInput($mailRule->kind)));

        return redirect()->route('mailclient.accounts.rules.index', $account)->with('success', __('mailclient_rules.flash.updated', ['name' => $mailRule->name]));
    }

    public function toggle(Request $request, MailRule $mailRule): RedirectResponse {
        $account = $this->accountOf($mailRule);
        $user = $this->reader($account);
        abort_unless($this->rules->manageable($user, $mailRule), 404);
        $active = $request->boolean('active');

        try {
            $this->rules->setActive($user, $mailRule, $active);
        } catch (MailRuleRefusedException $e) {
            return redirect()->route('mailclient.accounts.rules.index', $account)->with('error', self::reason($e));
        }

        return redirect()->route('mailclient.accounts.rules.index', $account)
            ->with('success', __('mailclient_rules.flash.' . ($active ? 'activated' : 'deactivated'), ['name' => $mailRule->name]));
    }

    public function destroy(MailRule $mailRule): RedirectResponse {
        $account = $this->accountOf($mailRule);
        $user = $this->reader($account);
        abort_unless($this->rules->manageable($user, $mailRule), 404);
        $this->rules->delete($user, $mailRule);

        return redirect()->route('mailclient.accounts.rules.index', $account)->with('success', __('mailclient_rules.flash.deleted', ['name' => $mailRule->name]));
    }

    /** Probelauf: Treffer unter den jüngsten Nachrichten, ohne Wirkung. */
    public function preview(MailRule $mailRule): View {
        $account = $this->accountOf($mailRule);
        $user = $this->reader($account);
        abort_unless($this->rules->editable($user, $mailRule) && $mailRule->kind === MailRuleKind::Rule, 404);

        return view('mailclient.rules._preview', [
            'account' => $account,
            'rule' => $mailRule,
            'matches' => $this->rules->preview($user, $mailRule),
            'scanned' => MailRules::PREVIEW_SCAN,
        ]);
    }

    public function run(MailMessage $message, MailRule $mailRule): RedirectResponse {
        Gate::authorize('viewAny', MailAccount::class);
        $user = $this->authUser();
        abort_unless($message->remote_deleted_at === null && $this->access->allowsMessage($user, $message), 404);
        abort_unless($mailRule->kind === MailRuleKind::QuickAction && (int) $mailRule->owner_user_id === (int) $user->getKey(), 404);

        $result = $this->runner->runQuickAction($user, $mailRule, $message);
        $back = redirect()->route('mailclient.messages.show', $message);
        if ($result === null) {
            return $back->with('info', __('mailclient_rules.flash.quick.already', ['name' => $mailRule->name]));
        }
        [$outcome, $error] = $result;

        return $back->with(
            match ($outcome) {
                MailRuleOutcome::Applied => 'success',
                MailRuleOutcome::Partial => 'warning',
                MailRuleOutcome::Failed => 'error',
            },
            __('mailclient_rules.flash.quick.' . $outcome->value, ['name' => $mailRule->name, 'error' => self::errorText($error)]),
        );
    }

    /** Lesbarer Grund eines Ausführungsfehlers `<wirkung>:<code>`. */
    public static function errorText(?string $error): string {
        if ($error === null || $error === '') {
            return '';
        }
        [$action, $code] = array_pad(explode(':', $error, 2), 2, '');
        $key = 'mailclient_rules.run_error.' . $code;
        $text = __($key) !== $key ? (string) __($key) : MailErrorText::forSync($code);
        $label = MailRuleActionType::tryFrom($action)?->label();

        return $label !== null ? $label . ': ' . $text : $text;
    }

    public static function reason(MailRuleRefusedException $e): string {
        $action = $e->action !== null ? MailRuleActionType::tryFrom($e->action)?->label() : null;

        return (string) __('mailclient_rules.error.' . $e->reason, ['action' => (string) $action]);
    }

    /**
     * @return array<string, mixed>
     */
    private function dialog(User $user, MailAccount $account, ?MailRule $rule, MailRuleKind $kind): array {
        $actions = collect($rule !== null ? $rule->actions : [])->keyBy('type')->all();
        $conditions = MailRuleConditions::toRows($rule?->conditions);
        $rows = $conditions['rows'];
        while (count($rows) < max(self::FORM_ROWS, count($conditions['rows']) + 1) && count($rows) < MailRuleConditions::MAX_ROWS) {
            $rows[] = ['field' => '', 'operator' => '', 'value' => ''];
        }

        return [
            'account' => $account,
            'rule' => $rule,
            'kind' => $kind,
            'match' => $conditions['match'],
            'rows' => $rows,
            'actions' => $actions,
            'choices' => $this->rules->actionChoices($user, $account),
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name']),
            'projects' => Project::query()->orderBy('name')->limit(self::PROJECT_CHOICES)->get(['id', 'name', 'customer_id', 'foreign_customer_id']),
            'categories' => MailCategory::query()->withoutGlobalScopes()->where('mail_account_id', $account->getKey())->orderBy('name')->get(),
            'assignees' => $account->isPersonal() ? collect() : app(MailMessageHandlings::class)->assignees($account),
            'folders' => MailFolder::query()->withoutGlobalScopes()
                ->where('mail_account_id', $account->getKey())
                ->where('is_selectable', true)
                ->where('role', '!=', MailFolderRole::Inbox->value)
                ->orderBy('path')
                ->get(),
        ];
    }

    private function reader(MailAccount $account): User {
        Gate::authorize('viewAny', MailAccount::class);
        $user = $this->authUser();
        abort_unless($this->access->allows($user, $account, MailRight::Read), 404);

        return $user;
    }

    private function accountOf(MailRule $rule): MailAccount {
        return MailAccount::query()->withoutGlobalScopes()->findOrFail($rule->mail_account_id);
    }

    /**
     * @param  \Closure(): MailRule  $action
     */
    private function refusable(\Closure $action): MailRule {
        try {
            return $action();
        } catch (MailRuleRefusedException $e) {
            throw ValidationException::withMessages([$e->field => self::reason($e)]);
        }
    }
}
