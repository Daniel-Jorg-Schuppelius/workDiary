<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailRules.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Rules;

use App\Enums\MailClient\{MailFolderRole, MailRight, MailRuleActionType, MailRuleKind};
use App\Models\Communication\CommunicationNote;
use App\Models\MailClient\{MailAccount, MailCategory, MailFolder, MailMessage, MailRule};
use App\Models\Platform\User;
use App\Models\Project\{Project, Task};
use App\Services\MailClient\Filing\MailFilingService;
use App\Services\MailClient\MailAccountAccess;
use App\Services\MailClient\Rules\Exceptions\MailRuleRefusedException;
use App\Services\MailClient\Team\MailMessageHandlings;
use CommonToolkit\Helper\Data\{EmailHelper, StringHelper};
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\{DB, Gate};

/**
 * Regeln und Schnellaktionen je Postfach und Person (Feature 209, MVP-2089).
 *
 * Eine Regel gehört der Person, die sie anlegt, und wirkt nur mit deren
 * Rechten am Postfach — wer eine Wirkung nicht selbst auslösen darf, kann sie
 * auch nicht als Regel speichern. Schnellaktionen sind persönlich; Regeln
 * anderer sieht in einem gemeinsamen Postfach jedes lesende Mitglied, damit
 * niemand von einer stillen Automatik überrascht wird. Ändern darf nur die
 * Eigentümerin; abschalten und löschen auch, wer das Postfach verwaltet.
 *
 * Regeln laufen nur in workDiary und nur auf Nachrichten, die nach dem
 * Anlegen bzw. Einschalten eintreffen. Kein Journal: Name und Bedingungen
 * sagen viel über die Arbeit im Postfach, ihre Ergebnisse stehen ohne Inhalt
 * in `mail_rule_applications`.
 */
final class MailRules {
    public const int MAX_PER_OWNER = 50;

    /** Probelauf: so viele jüngste Nachrichten im Posteingang, höchstens so viele Treffer. */
    public const int PREVIEW_SCAN = 200;

    public const int PREVIEW_HITS = 50;

    public const int MAX_NAME = 120;

    public const int MAX_DUE_DAYS = 365;

    public const int MAX_TITLE = 200;

    private const string APPLICATIONS = 'mail_rule_applications';

    public function __construct(
        private readonly MailAccountAccess $access,
        private readonly MailRuleConditions $conditions,
        private readonly MailFilingService $filing,
        private readonly MailMessageHandlings $handlings,
    ) {}

    /**
     * Eigene Regeln und Schnellaktionen, dazu die Regeln anderer Mitglieder.
     *
     * @return Collection<int, MailRule>
     */
    public function forAccount(User $viewer, MailAccount $account): Collection {
        if (! $this->access->allows($viewer, $account, MailRight::Read)) {
            return new Collection;
        }

        return MailRule::query()->withoutGlobalScopes()
            ->where('mail_account_id', $account->getKey())
            ->where(static fn ($q) => $q->where('owner_user_id', $viewer->getKey())->orWhere('kind', MailRuleKind::Rule->value))
            ->with('owner:id,name')
            ->orderBy('kind')
            ->orderBy('priority')
            ->orderBy('id')
            ->get();
    }

    /** @return Collection<int, MailRule> eigene, eingeschaltete Schnellaktionen am Postfach der Nachricht */
    public function quickActionsFor(User $user, MailMessage $message): Collection {
        if ($message->remote_deleted_at !== null || ! $this->access->allowsMessage($user, $message)) {
            return new Collection;
        }

        return MailRule::query()->withoutGlobalScopes()
            ->where('mail_account_id', $message->mail_account_id)
            ->where('owner_user_id', $user->getKey())
            ->where('kind', MailRuleKind::QuickAction->value)
            ->where('is_active', true)
            ->orderBy('priority')
            ->orderBy('name')
            ->get();
    }

    public function editable(User $actor, MailRule $rule): bool {
        return (int) $rule->owner_user_id === (int) $actor->getKey() && $this->access->allows($actor, $this->accountOf($rule), MailRight::Read);
    }

    /** Abschalten und löschen: Eigentümerin oder Verwaltung des Postfachs. */
    public function manageable(User $actor, MailRule $rule): bool {
        return $this->editable($actor, $rule) || $this->access->allows($actor, $this->accountOf($rule), MailRight::Manage);
    }

    /**
     * Wirkungen, die die Person an diesem Postfach als Regel speichern kann.
     *
     * @return list<MailRuleActionType>
     */
    public function actionChoices(User $owner, MailAccount $account): array {
        $gate = Gate::forUser($owner);

        return array_values(array_filter(MailRuleActionType::cases(), fn (MailRuleActionType $type): bool => match (true) {
            ! $this->access->allows($owner, $account, $type->right()) => false,
            $type->needsSharedAccount() && $account->isPersonal() => false,
            $type === MailRuleActionType::File => $gate->allows('create', CommunicationNote::class),
            $type === MailRuleActionType::Task => $gate->allows('create', Task::class),
            $type === MailRuleActionType::Forward => $this->access->allows($owner, $account, MailRight::Edit),
            default => true,
        }));
    }

    /**
     * Neue Regel (`$rule` null) oder Änderung der eigenen.
     *
     * @throws MailRuleRefusedException
     */
    public function save(User $actor, MailAccount $account, ?MailRule $rule, MailRuleInput $input): MailRule {
        if ($rule !== null && ! $this->editable($actor, $rule)) {
            throw new MailRuleRefusedException('not_owner');
        }
        if (! $this->access->allows($actor, $account, MailRight::Read)) {
            throw new MailRuleRefusedException('forbidden');
        }
        $kind = $rule !== null ? $rule->kind : $input->kind;
        $name = StringHelper::trimToNull(StringHelper::truncate(trim($input->name), self::MAX_NAME, '')) ?? throw new MailRuleRefusedException('name');
        $conditions = $kind === MailRuleKind::Rule ? $input->conditions : null;
        if ($kind === MailRuleKind::Rule && ($conditions === null || $conditions === [])) {
            throw new MailRuleRefusedException('conditions_missing', 'conditions');
        }
        $actions = $this->normalizeActions($actor, $account, $input->actions);

        return DB::transaction(function () use ($actor, $account, $rule, $input, $kind, $name, $conditions, $actions): MailRule {
            MailAccount::query()->withoutGlobalScopes()->whereKey($account->getKey())->lockForUpdate()->firstOrFail();
            $values = [
                'name' => $name,
                'priority' => max(1, min(999, $input->priority)),
                'is_active' => $input->isActive,
                'is_final' => $kind === MailRuleKind::Rule && $input->isFinal,
                'conditions' => $conditions,
                'actions' => $actions,
                'updated_by' => $actor->getKey(),
            ];
            if ($rule !== null) {
                $locked = MailRule::query()->withoutGlobalScopes()->whereKey($rule->getKey())->lockForUpdate()->firstOrFail();
                // Eingeschaltet wirkt ab jetzt, nicht rückwirkend auf das, was während der Pause kam.
                if ($input->isActive && ! $locked->is_active) {
                    $values['checked_message_id'] = $this->newestMessageId($account);
                }
                $locked->forceFill($values)->save();

                return $locked;
            }

            $count = MailRule::query()->withoutGlobalScopes()
                ->where('mail_account_id', $account->getKey())
                ->where('owner_user_id', $actor->getKey())
                ->count();
            if ($count >= self::MAX_PER_OWNER) {
                throw new MailRuleRefusedException('limit');
            }

            return MailRule::query()->withoutGlobalScopes()->create($values + [
                'organization_id' => (int) $account->organization_id,
                'mail_account_id' => (int) $account->getKey(),
                'owner_user_id' => (int) $actor->getKey(),
                'kind' => $kind,
                'checked_message_id' => $this->newestMessageId($account),
                'created_by' => $actor->getKey(),
            ]);
        });
    }

    /** @throws MailRuleRefusedException */
    public function setActive(User $actor, MailRule $rule, bool $active): MailRule {
        if (! $this->manageable($actor, $rule)) {
            throw new MailRuleRefusedException('forbidden');
        }

        return DB::transaction(function () use ($actor, $rule, $active): MailRule {
            $locked = MailRule::query()->withoutGlobalScopes()->whereKey($rule->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->is_active === $active) {
                return $locked;
            }
            // Fremde Regeln darf die Verwaltung nur abschalten, nicht in ihrem Namen einschalten.
            if ($active && (int) $locked->owner_user_id !== (int) $actor->getKey()) {
                throw new MailRuleRefusedException('not_owner');
            }
            $values = ['is_active' => $active, 'updated_by' => $actor->getKey()];
            if ($active) {
                $values['checked_message_id'] = $this->newestMessageId($this->accountOf($locked));
            }
            $locked->forceFill($values)->save();

            return $locked;
        });
    }

    /** @throws MailRuleRefusedException */
    public function delete(User $actor, MailRule $rule): void {
        if (! $this->manageable($actor, $rule)) {
            throw new MailRuleRefusedException('forbidden');
        }
        MailRule::query()->withoutGlobalScopes()->whereKey($rule->getKey())->delete();
    }

    /**
     * Probelauf ohne Wirkung: welche der jüngsten Nachrichten im Posteingang
     * träfe die Regel jetzt? Nur für die Eigentümerin, nichts wird
     * gespeichert oder protokolliert.
     *
     * @return Collection<int, MailMessage>
     *
     * @throws MailRuleRefusedException
     */
    public function preview(User $actor, MailRule $rule): Collection {
        if (! $this->editable($actor, $rule)) {
            throw new MailRuleRefusedException('not_owner');
        }

        return MailMessage::query()->withoutGlobalScopes()
            ->accessibleTo($actor, MailRight::Read)
            ->present()
            ->where('mail_messages.mail_account_id', $rule->mail_account_id)
            ->whereIn('mail_messages.mail_folder_id', $this->inboxIds((int) $rule->mail_account_id))
            ->orderByDesc('mail_messages.id')
            ->limit(self::PREVIEW_SCAN)
            ->get()
            ->filter(fn (MailMessage $message): bool => $this->conditions->matches($rule->conditions, $message))
            ->take(self::PREVIEW_HITS)
            ->values();
    }

    /**
     * Läufe je Regel für die Liste: Anzahl, Fehlschläge, letzter Lauf und
     * dessen Fehlercode.
     *
     * @param  iterable<MailRule>  $rules
     * @return array<int, array{runs: int, failures: int, last_at: string|null, last_error: string|null}>
     */
    public function results(iterable $rules): array {
        $ids = [];
        foreach ($rules as $rule) {
            $ids[] = (int) $rule->getKey();
        }
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach (DB::table(self::APPLICATIONS)
            ->whereIn('mail_rule_id', $ids)
            ->groupBy('mail_rule_id')
            ->selectRaw('mail_rule_id, COUNT(*) AS runs, SUM(CASE WHEN outcome = ? THEN 0 ELSE 1 END) AS failures, MAX(applied_at) AS last_at', ['applied'])
            ->get() as $row) {
            $out[(int) $row->mail_rule_id] = ['runs' => (int) $row->runs, 'failures' => (int) $row->failures, 'last_at' => $row->last_at !== null ? (string) $row->last_at : null, 'last_error' => null];
        }
        foreach (DB::table(self::APPLICATIONS)
            ->whereIn('mail_rule_id', array_keys($out))
            ->whereNotNull('error_code')
            ->orderByDesc('id')
            ->get(['mail_rule_id', 'error_code']) as $row) {
            $id = (int) $row->mail_rule_id;
            if (isset($out[$id]) && $out[$id]['last_error'] === null) {
                $out[$id]['last_error'] = (string) $row->error_code;
            }
        }

        return $out;
    }

    /** @return list<int> */
    public function inboxIds(int $accountId): array {
        return array_values(array_map('intval', MailFolder::query()->withoutGlobalScopes()
            ->where('mail_account_id', $accountId)
            ->where('role', MailFolderRole::Inbox->value)
            ->pluck('id')
            ->all()));
    }

    /**
     * Prüft die gesendeten Wirkungen gegen Rechte und Ziele der Eigentümerin
     * und bringt sie in die Ausführungsreihenfolge.
     *
     * @param  list<array<string, mixed>>  $raw
     * @return list<array<string, mixed>>
     *
     * @throws MailRuleRefusedException
     */
    private function normalizeActions(User $owner, MailAccount $account, array $raw): array {
        $allowed = $this->actionChoices($owner, $account);
        $out = [];
        foreach ($raw as $action) {
            $type = MailRuleActionType::tryFrom((string) ($action['type'] ?? ''));
            if ($type === null) {
                throw new MailRuleRefusedException('action', 'actions');
            }
            if (! in_array($type, $allowed, true)) {
                throw new MailRuleRefusedException($type === MailRuleActionType::Forward ? 'forward_right' : 'action_right', 'actions', $type->value);
            }
            $out[$type->value] = ['type' => $type->value] + $this->parameters($owner, $account, $type, $action);
        }
        if ($out === []) {
            throw new MailRuleRefusedException('actions_missing', 'actions');
        }
        if (isset($out[MailRuleActionType::Archive->value], $out[MailRuleActionType::Move->value])) {
            throw new MailRuleRefusedException('move_conflict', 'actions');
        }

        $ordered = [];
        foreach (MailRuleActionType::cases() as $type) {
            if (isset($out[$type->value])) {
                $ordered[] = $out[$type->value];
            }
        }

        return $ordered;
    }

    /**
     * @param  array<string, mixed>  $action
     * @return array<string, mixed>
     *
     * @throws MailRuleRefusedException
     */
    private function parameters(User $owner, MailAccount $account, MailRuleActionType $type, array $action): array {
        $orgId = (int) $account->organization_id;
        $gate = Gate::forUser($owner);

        switch ($type) {
            case MailRuleActionType::File:
                $kind = (string) ($action['target_kind'] ?? '');
                $target = $this->filing->target($orgId, $kind, (int) ($action['target_id'] ?? 0));
                if ($target === null || (Gate::getPolicyFor($target) !== null && ! $gate->allows('view', $target))) {
                    throw new MailRuleRefusedException('file_target', 'file_customer_id', $type->value);
                }

                return ['target_kind' => $kind, 'target_id' => (int) $target->getKey()];

            case MailRuleActionType::Task:
                $project = Project::query()->withoutGlobalScopes()->where('organization_id', $orgId)->whereKey((int) ($action['project_id'] ?? 0))->first();
                if (! $project instanceof Project || ! $gate->allows('view', $project)) {
                    throw new MailRuleRefusedException('task_project', 'task_project_id', $type->value);
                }
                $title = StringHelper::trimToNull(StringHelper::truncate(trim((string) ($action['title'] ?? '')), self::MAX_TITLE, ''));
                $takeSubject = (bool) ($action['take_subject'] ?? false);
                if ($title === null && ! $takeSubject) {
                    throw new MailRuleRefusedException('task_title', 'task_title', $type->value);
                }

                return [
                    'project_id' => (int) $project->getKey(),
                    'due_days' => max(0, min(self::MAX_DUE_DAYS, (int) ($action['due_days'] ?? 0))),
                    'title' => $title,
                    'take_subject' => $takeSubject,
                ];

            case MailRuleActionType::Forward:
                $to = mb_strtolower(trim((string) ($action['to'] ?? '')));
                if (! EmailHelper::isEmail($to)) {
                    throw new MailRuleRefusedException('forward_address', 'forward_to', $type->value);
                }
                // An das eigene Postfach weitergeleitet, löste die Regel sich selbst wieder aus.
                if ($to === mb_strtolower(trim((string) $account->email_address))) {
                    throw new MailRuleRefusedException('forward_loop', 'forward_to', $type->value);
                }

                return ['to' => $to];

            case MailRuleActionType::Category:
                $category = MailCategory::query()->withoutGlobalScopes()->where('mail_account_id', $account->getKey())->whereKey((int) ($action['category_id'] ?? 0))->first();
                if (! $category instanceof MailCategory) {
                    throw new MailRuleRefusedException('category', 'category_id', $type->value);
                }

                return ['category_id' => (int) $category->getKey()];

            case MailRuleActionType::Assign:
                $userId = (int) ($action['user_id'] ?? 0);
                if (! $this->handlings->assignees($account)->contains('id', $userId)) {
                    throw new MailRuleRefusedException('assignee', 'assign_user_id', $type->value);
                }

                return ['user_id' => $userId];

            case MailRuleActionType::Move:
                $folder = MailFolder::query()->withoutGlobalScopes()
                    ->where('mail_account_id', $account->getKey())
                    ->where('is_selectable', true)
                    ->whereKey((int) ($action['folder_id'] ?? 0))
                    ->first();
                if (! $folder instanceof MailFolder) {
                    throw new MailRuleRefusedException('move_folder', 'move_folder_id', $type->value);
                }
                if ($folder->role === MailFolderRole::Inbox) {
                    throw new MailRuleRefusedException('move_inbox', 'move_folder_id', $type->value);
                }

                return ['folder_id' => (int) $folder->getKey()];

            default:
                return [];
        }
    }

    private function newestMessageId(MailAccount $account): int {
        return (int) MailMessage::query()->withoutGlobalScopes()->where('mail_account_id', $account->getKey())->max('id');
    }

    private function accountOf(MailRule $rule): MailAccount {
        return MailAccount::query()->withoutGlobalScopes()->findOrFail($rule->mail_account_id);
    }
}
