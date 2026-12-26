<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailRuleEffects.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Rules;

use App\Enums\MailClient\{MailDraftMode, MailHandlingStatus, MailMessageAction, MailRight, MailRuleActionType, MailRuleOutcome};
use App\Enums\Task\TaskPriority;
use App\Models\Communication\CommunicationNote;
use App\Models\MailClient\{MailAccount, MailAttachment, MailFolder, MailMessage, MailRule};
use App\Models\Platform\{Organization, User};
use App\Models\Project\{Project, Task};
use App\Services\MailClient\Actions\MailMessageActions;
use App\Services\MailClient\Compose\MailDraftService;
use App\Services\MailClient\Filing\Exceptions\MailFilingRefusedException;
use App\Services\MailClient\Filing\MailFilingService;
use App\Services\MailClient\FollowUp\{MailFollowUpInput, MailFollowUpService};
use App\Services\MailClient\MailAccountAccess;
use App\Services\MailClient\Organize\Exceptions\MailCategoryRefusedException;
use App\Services\MailClient\Organize\MailCategories;
use App\Services\MailClient\Send\Exceptions\{MailSendConfirmationRequiredException, MailSendRefusedException};
use App\Services\MailClient\Send\MailDispatchService;
use App\Services\MailClient\Team\MailMessageHandlings;
use App\Support\Tz;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\{Gate, Log};
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Führt die Wirkungen einer Regel an einer Nachricht aus (MVP-2089) — nur
 * über die Dienste, die auch die Oberfläche nutzt, und mit den Rechten der
 * Eigentümerin zum Zeitpunkt der Ausführung. Ablage und Aufgabe prüfen wie
 * ihre Dialoge Fachrecht und Ziel; Weiterleiten braucht das Senderecht.
 *
 * Gemeldet wird je Wirkung nur ein Code, nie Inhalt oder Fehlertext eines
 * Anbieters.
 */
final class MailRuleEffects {
    public function __construct(
        private readonly MailAccountAccess $access,
        private readonly MailFilingService $filing,
        private readonly MailFollowUpService $followUps,
        private readonly MailDraftService $drafts,
        private readonly MailDispatchService $dispatches,
        private readonly MailCategories $categories,
        private readonly MailMessageHandlings $handlings,
        private readonly MailMessageActions $actions,
    ) {}

    /**
     * @return array{0: MailRuleOutcome, 1: string|null} Ergebnis und erster Fehlercode
     */
    public function apply(User $owner, MailRule $rule, MailMessage $message): array {
        $account = MailAccount::query()->withoutGlobalScopes()->findOrFail($message->mail_account_id);
        $done = 0;
        $failures = [];
        foreach ((array) $rule->actions as $action) {
            $type = MailRuleActionType::tryFrom((string) ($action['type'] ?? ''));
            if ($type === null) {
                continue;
            }
            $error = $this->access->allows($owner, $account, $type->right())
                ? $this->run($owner, $rule, $account, $message, $type, $action)
                : 'forbidden';
            if ($error === null) {
                $done++;
            } else {
                $failures[] = $type->value . ':' . $error;
            }
        }

        $outcome = match (true) {
            $failures === [] => MailRuleOutcome::Applied,
            $done > 0 => MailRuleOutcome::Partial,
            default => MailRuleOutcome::Failed,
        };

        return [$outcome, $failures[0] ?? null];
    }

    /**
     * @param  array<string, mixed>  $action
     * @return string|null Fehlercode
     */
    private function run(User $owner, MailRule $rule, MailAccount $account, MailMessage $message, MailRuleActionType $type, array $action): ?string {
        try {
            return match ($type) {
                MailRuleActionType::File => $this->file($owner, $message, $action),
                MailRuleActionType::Task => $this->task($owner, $message, $action),
                MailRuleActionType::Forward => $this->forward($owner, $rule, $account, $message, $action),
                MailRuleActionType::Category => $this->category($owner, $message, $action),
                MailRuleActionType::Assign => $this->assign($owner, $account, $message, $action),
                MailRuleActionType::Done => $this->done($owner, $account, $message),
                MailRuleActionType::Read => $this->flagAction($owner, $message, MailMessageAction::Read, null),
                MailRuleActionType::Flag => $this->flagAction($owner, $message, MailMessageAction::Flag, null),
                MailRuleActionType::Archive => $this->flagAction($owner, $message, MailMessageAction::Archive, null),
                MailRuleActionType::Move => $this->move($owner, $account, $message, $action),
            };
        } catch (AuthorizationException) {
            return 'forbidden';
        } catch (ValidationException) {
            return 'refused';
        } catch (LockTimeoutException) {
            return 'busy';
        } catch (RuntimeException $e) {
            // Klasse statt Meldung: Ausnahmetexte können Betreff oder Adressen tragen.
            Log::warning('Mailregel: Wirkung abgebrochen.', ['rule' => (int) $rule->getKey(), 'action' => $type->value, 'exception' => $e::class]);

            return 'error';
        }
    }

    /** @param  array<string, mixed>  $action */
    private function file(User $owner, MailMessage $message, array $action): ?string {
        $target = $this->filing->target((int) $message->organization_id, (string) ($action['target_kind'] ?? ''), (int) ($action['target_id'] ?? 0));
        if ($target === null) {
            return 'target_missing';
        }
        $gate = Gate::forUser($owner);
        if (! $gate->allows('create', CommunicationNote::class) || (Gate::getPolicyFor($target) !== null && ! $gate->allows('view', $target))) {
            return 'forbidden';
        }

        try {
            // Liegt die Mail schon an diesem Ziel, legt der Dienst nichts an.
            $this->filing->file($owner, $message, $target);
        } catch (MailFilingRefusedException $e) {
            return $e->reason;
        }

        return null;
    }

    /** @param  array<string, mixed>  $action */
    private function task(User $owner, MailMessage $message, array $action): ?string {
        $project = Project::query()->withoutGlobalScopes()
            ->where('organization_id', $message->organization_id)
            ->whereKey((int) ($action['project_id'] ?? 0))
            ->first();
        if (! $project instanceof Project) {
            return 'target_missing';
        }
        $gate = Gate::forUser($owner);
        if (! $gate->allows('create', Task::class) || ! $gate->allows('view', $project)) {
            return 'forbidden';
        }
        $organization = Organization::query()->find($message->organization_id);
        $this->followUps->createTask($owner, $message, $project, new MailFollowUpInput(
            title: is_string($action['title'] ?? null) ? $action['title'] : null,
            dueAt: Tz::today($organization)->addDays(max(0, (int) ($action['due_days'] ?? 0))),
            takeSubject: (bool) ($action['take_subject'] ?? false),
            priority: TaskPriority::Medium,
        ));

        return null;
    }

    /**
     * Weiterleitung als eigener Versandauftrag der Eigentümerin. Der
     * Schlüssel aus Regel und Nachricht macht eine Wiederholung zum selben
     * Auftrag; abgewiesene Entwürfe bleiben nicht liegen.
     *
     * @param  array<string, mixed>  $action
     */
    private function forward(User $owner, MailRule $rule, MailAccount $account, MailMessage $message, array $action): ?string {
        $to = mb_strtolower(trim((string) ($action['to'] ?? '')));
        if ($to === '' || $to === mb_strtolower(trim((string) $account->email_address))) {
            return 'forward_loop';
        }
        if (! $this->access->allows($owner, $account, MailRight::Edit)) {
            return 'forbidden';
        }
        $attachments = MailAttachment::query()->withoutGlobalScopes()
            ->where('mail_message_id', $message->getKey())
            ->where('is_inline', false)
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
        $draft = $this->drafts->create($owner, $account, ['to_addresses' => [['address' => $to, 'name' => null]]], [], $message, MailDraftMode::Forward, array_values($attachments));

        try {
            $this->dispatches->send($owner, $draft, (int) $draft->version, 'mail-rule:' . $rule->getKey() . ':' . $message->stable_key);
        } catch (MailSendRefusedException $e) {
            $this->drafts->delete($draft);

            return $e->errorCode;
        } catch (MailSendConfirmationRequiredException) {
            $this->drafts->delete($draft);

            return 'confirmation_required';
        }

        return null;
    }

    /** @param  array<string, mixed>  $action */
    private function category(User $owner, MailMessage $message, array $action): ?string {
        $current = array_map(static fn ($category): int => (int) $category->getKey(), $this->categories->forMessages($owner, [$message])[(int) $message->getKey()] ?? []);
        $wanted = (int) ($action['category_id'] ?? 0);
        if (in_array($wanted, $current, true)) {
            return null;
        }

        try {
            $this->categories->assign($owner, $message, [...$current, $wanted]);
        } catch (MailCategoryRefusedException $e) {
            return $e->reason;
        }

        return null;
    }

    /** @param  array<string, mixed>  $action */
    private function assign(User $owner, MailAccount $account, MailMessage $message, array $action): ?string {
        if ($account->isPersonal()) {
            return 'shared_only';
        }
        $assignee = User::query()->withoutGlobalScopes()
            ->where('organization_id', $account->organization_id)
            ->whereKey((int) ($action['user_id'] ?? 0))
            ->first();
        if (! $assignee instanceof User) {
            return 'target_missing';
        }
        $this->handlings->assign($owner, $message, $assignee);

        return null;
    }

    private function done(User $owner, MailAccount $account, MailMessage $message): ?string {
        if ($account->isPersonal()) {
            return 'shared_only';
        }
        $this->handlings->setStatus($owner, $message, MailHandlingStatus::Done);

        return null;
    }

    /** @param  array<string, mixed>  $action */
    private function move(User $owner, MailAccount $account, MailMessage $message, array $action): ?string {
        $target = MailFolder::query()->withoutGlobalScopes()
            ->where('mail_account_id', $account->getKey())
            ->where('is_selectable', true)
            ->whereKey((int) ($action['folder_id'] ?? 0))
            ->first();

        return $target instanceof MailFolder ? $this->flagAction($owner, $message, MailMessageAction::Move, $target) : 'target_missing';
    }

    private function flagAction(User $owner, MailMessage $message, MailMessageAction $action, ?MailFolder $target): ?string {
        if ($target !== null && (int) $target->getKey() === (int) $message->mail_folder_id) {
            return null;
        }
        $report = $this->actions->apply($owner, [(int) $message->getKey()], $action, (int) $message->mail_folder_id, $target);
        $failure = $report->failure();

        return $failure === null ? null : ($failure->errorCode ?? $failure->outcome->value);
    }
}
