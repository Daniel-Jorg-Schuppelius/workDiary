<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailRuleRunner.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Rules;

use App\Enums\MailClient\{MailRight, MailRuleKind, MailRuleOutcome};
use App\Enums\User\Permission as P;
use App\Models\MailClient\{MailAccount, MailDispatch, MailMessage, MailRule};
use App\Models\Platform\{Organization, User};
use App\Services\MailClient\MailAccountAccess;
use App\Support\OrganizationContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Lässt Regeln nach dem Abruf und Schnellaktionen auf Knopfdruck wirken
 * (MVP-2089).
 *
 * Schleifenschutz: Regeln sehen nur den Posteingang und nur Nachrichten nach
 * ihrem Stand (`checked_message_id`); je Regel und Nachricht (stabiler
 * Schlüssel) gibt es höchstens eine Ausführung, beansprucht vor der Wirkung.
 * Was workDiary selbst versandt hat und was vom eigenen Postfach kommt, löst
 * keine Regel aus. Eine Regel, die verschiebt oder als letzte gilt, beendet
 * die Auswertung der Nachricht.
 */
final class MailRuleRunner {
    private const int BATCH = 200;

    private const int MAX_BATCHES = 10;

    /** Ausführungen werden nach dieser Frist vergessen; ältere Nachrichten liegen hinter jedem Stand. */
    private const int KEEP_DAYS = 180;

    private const string APPLICATIONS = 'mail_rule_applications';

    /** Platzhalter der Beanspruchung, bis das Ergebnis feststeht; bleibt er stehen, wird nicht wiederholt. */
    private const string RUNNING = 'running';

    public function __construct(
        private readonly MailAccountAccess $access,
        private readonly MailRuleConditions $conditions,
        private readonly MailRuleEffects $effects,
        private readonly MailRules $rules,
        private readonly PermissionRegistrar $permissions,
    ) {}

    /** @return int Ausführungen */
    public function runAccount(int $accountId): int {
        $account = MailAccount::query()->withoutGlobalScopes()->find($accountId);
        $organization = $account !== null ? Organization::query()->find($account->organization_id) : null;
        if ($account === null || $organization === null || ! $account->status->allowsSync()) {
            return 0;
        }

        // Im Worker fehlt der Rechte-Kontext der Anfrage; ohne ihn hätte keine Eigentümerin ihre Rechte.
        $team = $this->permissions->getPermissionsTeamId();
        $this->permissions->setPermissionsTeamId((int) $organization->getKey());

        try {
            return OrganizationContext::run($organization, fn (): int => $this->runIn($account));
        } finally {
            $this->permissions->setPermissionsTeamId($team);
        }
    }

    private function runIn(MailAccount $account): int {
        DB::table(self::APPLICATIONS)->where('mail_account_id', $account->getKey())->where('applied_at', '<', now()->subDays(self::KEEP_DAYS))->delete();
        $total = 0;
        for ($batch = 0; $batch < self::MAX_BATCHES; $batch++) {
            [$count, $more] = $this->runBatch($account);
            $total += $count;
            if (! $more) {
                break;
            }
        }

        return $total;
    }

    /**
     * Schnellaktion an einer Nachricht. Schon einmal ausgeführt heißt: nichts
     * geschieht noch einmal (`null`); eine gescheiterte darf erneut laufen.
     *
     * @return array{0: MailRuleOutcome, 1: string|null}|null
     */
    public function runQuickAction(User $actor, MailRule $rule, MailMessage $message): ?array {
        if ($rule->kind !== MailRuleKind::QuickAction || ! $rule->is_active
            || (int) $rule->owner_user_id !== (int) $actor->getKey()
            || (int) $rule->mail_account_id !== (int) $message->mail_account_id
            || ! $this->access->allowsMessage($actor, $message, MailRight::Read)) {
            return [MailRuleOutcome::Failed, 'forbidden'];
        }
        DB::table(self::APPLICATIONS)
            ->where('mail_rule_id', $rule->getKey())
            ->where('stable_key', (string) $message->stable_key)
            ->where('outcome', MailRuleOutcome::Failed->value)
            ->where('error_code', '!=', self::RUNNING)
            ->delete();
        if (! $this->claim($rule, $message)) {
            return null;
        }

        return $this->finish($rule, $message, $this->effects->apply($actor, $rule, $message));
    }

    /** @return array{0: int, 1: bool} Ausführungen, weitere Nachrichten offen */
    private function runBatch(MailAccount $account): array {
        $rules = MailRule::query()->withoutGlobalScopes()
            ->where('mail_account_id', $account->getKey())
            ->where('kind', MailRuleKind::Rule->value)
            ->where('is_active', true)
            ->orderBy('priority')
            ->orderBy('id')
            ->get();
        if ($rules->isEmpty()) {
            return [0, false];
        }
        $owners = $this->eligibleOwners($account, $rules);
        $inbox = $this->rules->inboxIds((int) $account->getKey());
        $from = (int) $rules->min('checked_message_id');
        $messages = $inbox === [] ? new Collection : MailMessage::query()->withoutGlobalScopes()
            ->where('mail_account_id', $account->getKey())
            ->whereIn('mail_folder_id', $inbox)
            ->whereNull('remote_deleted_at')
            ->where('id', '>', $from)
            ->orderBy('id')
            ->limit(self::BATCH)
            ->get();
        if ($messages->isEmpty()) {
            return [0, false];
        }
        $ownMail = $this->ownDispatches((int) $account->organization_id, $messages);
        $ownAddress = mb_strtolower(trim((string) $account->email_address));

        $count = 0;
        foreach ($messages as $message) {
            if (isset($ownMail[self::messageIdCore($message->internet_message_id)]) || mb_strtolower(trim((string) $message->from_address)) === $ownAddress) {
                continue;
            }
            foreach ($rules as $rule) {
                $owner = $owners[(int) $rule->owner_user_id] ?? null;
                if ($owner === null || (int) $message->getKey() <= (int) $rule->checked_message_id || ! $this->conditions->matches($rule->conditions, $message)) {
                    continue;
                }
                if (! $this->claim($rule, $message)) {
                    continue;
                }
                $this->finish($rule, $message, $this->effects->apply($owner, $rule, $message));
                $count++;
                if ($rule->is_final || $this->moves($rule)) {
                    break;
                }
            }
        }

        $last = (int) $messages->max('id');
        MailRule::query()->withoutGlobalScopes()->whereKey($rules->modelKeys())->where('checked_message_id', '<', $last)->update(['checked_message_id' => $last]);

        return [$count, $messages->count() === self::BATCH];
    }

    /**
     * Eigentümerinnen, deren Regeln jetzt wirken dürfen: aktiv, mit Modulrecht
     * und Leserecht am Postfach. Wer es verloren hat, dessen Regeln ruhen.
     *
     * @param  Collection<int, MailRule>  $rules
     * @return array<int, User>
     */
    private function eligibleOwners(MailAccount $account, Collection $rules): array {
        $out = [];
        foreach (User::query()->withoutGlobalScopes()->whereKey($rules->pluck('owner_user_id')->unique()->all())->get() as $user) {
            if ($user->can(P::MailClientUse->value) && $this->access->allows($user, $account, MailRight::Read)) {
                $out[(int) $user->getKey()] = $user;
            }
        }

        return $out;
    }

    /**
     * Message-IDs eigener Versandaufträge der Organisation unter den Nachrichten.
     *
     * @param  Collection<int, MailMessage>  $messages
     * @return array<string, true>
     */
    private function ownDispatches(int $organizationId, Collection $messages): array {
        $cores = [];
        foreach ($messages as $message) {
            $core = self::messageIdCore($message->internet_message_id);
            if ($core !== '') {
                $cores[$core] = true;
            }
        }
        if ($cores === []) {
            return [];
        }
        $variants = [];
        foreach (array_keys($cores) as $core) {
            $variants[] = $core;
            $variants[] = '<' . $core . '>';
        }
        $out = [];
        foreach (MailDispatch::query()->withoutGlobalScopes()->where('organization_id', $organizationId)->whereIn('internet_message_id', $variants)->pluck('internet_message_id') as $id) {
            $out[self::messageIdCore((string) $id)] = true;
        }

        return $out;
    }

    private static function messageIdCore(?string $id): string {
        return mb_strtolower(trim((string) $id, "<> \t"));
    }

    private function moves(MailRule $rule): bool {
        foreach ((array) $rule->actions as $action) {
            if (in_array($action['type'] ?? null, ['archive', 'move'], true)) {
                return true;
            }
        }

        return false;
    }

    /** Beansprucht die Ausführung; false, wenn es sie schon gibt. */
    private function claim(MailRule $rule, MailMessage $message): bool {
        return DB::table(self::APPLICATIONS)->insertOrIgnore([
            'organization_id' => (int) $rule->organization_id,
            'mail_rule_id' => (int) $rule->getKey(),
            'mail_account_id' => (int) $rule->mail_account_id,
            'stable_key' => (string) $message->stable_key,
            'outcome' => MailRuleOutcome::Failed->value,
            'error_code' => self::RUNNING,
            'applied_at' => now(),
        ]) === 1;
    }

    /**
     * @param  array{0: MailRuleOutcome, 1: string|null}  $result
     * @return array{0: MailRuleOutcome, 1: string|null}
     */
    private function finish(MailRule $rule, MailMessage $message, array $result): array {
        DB::table(self::APPLICATIONS)
            ->where('mail_rule_id', $rule->getKey())
            ->where('stable_key', (string) $message->stable_key)
            ->update(['outcome' => $result[0]->value, 'error_code' => $result[1] !== null ? mb_substr($result[1], 0, 64) : null, 'applied_at' => now()]);

        return $result;
    }
}
