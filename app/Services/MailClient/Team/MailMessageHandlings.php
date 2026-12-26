<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMessageHandlings.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Team;

use App\Enums\MailClient\{MailHandlingStatus, MailRight};
use App\Enums\Notification\NotificationEvent;
use App\Enums\User\Permission as P;
use App\Models\MailClient\{MailAccount, MailAccountMember, MailMessage, MailMessageHandling};
use App\Models\Platform\{Organization, User};
use App\Services\Concerns\AssertsValidatedTransition;
use App\Services\MailClient\MailAccountAccess;
use App\Services\Notification\NotificationDispatcher;
use App\Services\WorkQueue\WorkQueue;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\{DB, Gate};
use Illuminate\Validation\ValidationException;

/**
 * Bearbeitung einer Nachricht im Team (Feature 209, MVP-2043): Zuständigkeit,
 * Stand offen/erledigt und letzte Antwort. Die Zeile hängt am stabilen
 * Schlüssel und entsteht erst bei der ersten Änderung. Ändern darf nur, wer
 * das Postfach bearbeiten darf; zuständig werden nur Mitglieder mit Lesen.
 * Der Stand ist unabhängig von gelesen/ungelesen.
 */
final class MailMessageHandlings {
    use AssertsValidatedTransition;

    public function __construct(
        private readonly MailAccountAccess $access,
        private readonly NotificationDispatcher $notifications,
        private readonly WorkQueue $workQueue,
    ) {}

    public function for(MailMessage $message): ?MailMessageHandling {
        return MailMessageHandling::query()->withoutGlobalScopes()
            ->where('mail_account_id', $message->mail_account_id)
            ->where('stable_key', $message->stable_key)
            ->first();
    }

    /**
     * Mitglieder mit Lesen, die das Modul nutzen dürfen — mögliche Zuständige.
     *
     * @return Collection<int, User>
     */
    public function assignees(MailAccount $account): Collection {
        return User::query()->forOrganization((int) $account->organization_id)
            ->whereNull('users.deactivated_at')
            ->whereNull('users.customer_id')
            ->whereIn('users.id', MailAccountMember::query()->withoutGlobalScopes()
                ->where('mail_account_id', $account->getKey())
                ->where('can_read', true)
                ->inForce()
                ->select('user_id'))
            ->orderBy('users.name')
            ->get()
            ->filter(static fn (User $user): bool => $user->can(P::MailClientUse->value))
            ->values();
    }

    /**
     * Zuständigkeit setzen oder lösen (`$assignee` null). `$expectedAssigneeId`
     * ist der Stand, den die Person gesehen hat; weicht er ab, hat inzwischen
     * jemand anderes zugewiesen und nichts wird geändert. `false` prüft nicht.
     *
     * @throws AuthorizationException ohne Recht „Bearbeiten“
     * @throws ValidationException bei unzulässiger Person oder überholtem Stand
     */
    public function assign(User $actor, MailMessage $message, ?User $assignee, int|false|null $expectedAssigneeId = false): MailMessageHandling {
        $this->authorizeEdit($actor, $message);
        if ($assignee !== null && ($assignee->isCustomer() || ! Gate::forUser($assignee)->allows('view', $message))) {
            throw ValidationException::withMessages(['assignee' => __('mailclient_team.error.assignee')]);
        }

        [$handling, $previous] = DB::transaction(function () use ($actor, $message, $assignee, $expectedAssigneeId): array {
            $handling = MailMessageHandling::query()->withoutGlobalScopes()->whereKey($this->ensure($message))->lockForUpdate()->firstOrFail();
            $previous = $handling->assigned_user_id !== null ? (int) $handling->assigned_user_id : null;
            if ($expectedAssigneeId !== false && $previous !== $expectedAssigneeId) {
                throw ValidationException::withMessages(['assignee' => __('mailclient_team.error.stale_assignee', [
                    'name' => $previous !== null ? (string) User::query()->withoutGlobalScopes()->whereKey($previous)->value('name') : __('mailclient_team.nobody'),
                ])]);
            }
            if ($previous !== ($assignee !== null ? (int) $assignee->id : null)) {
                $handling->forceFill([
                    'assigned_user_id' => $assignee?->id,
                    'assigner_user_id' => $actor->id,
                    'assigned_at' => now(),
                ])->save();
            }

            return [$handling, $previous];
        });

        $current = $handling->assigned_user_id !== null ? (int) $handling->assigned_user_id : null;
        if ($previous !== $current) {
            $this->forgetQueues($message, $previous, $current);
            if ($assignee !== null && (int) $assignee->id !== (int) $actor->id) {
                $this->notifyAssigned($handling, $message, $assignee, $actor);
            }
        }

        return $handling;
    }

    /**
     * Stand setzen. Derselbe Stand ändert nichts — zwei Personen, die
     * gleichzeitig „erledigt“ wählen, kommen zum selben Ergebnis.
     *
     * @throws AuthorizationException ohne Recht „Bearbeiten“
     */
    public function setStatus(User $actor, MailMessage $message, MailHandlingStatus $status): MailMessageHandling {
        $this->authorizeEdit($actor, $message);

        $handling = DB::transaction(function () use ($actor, $message, $status): MailMessageHandling {
            $handling = MailMessageHandling::query()->withoutGlobalScopes()->whereKey($this->ensure($message))->lockForUpdate()->firstOrFail();
            if ($handling->handling_status === $status) {
                return $handling;
            }
            $this->assertValidatedTransition($handling->handling_status, $status, 'mailclient_team.error.invalid_transition');
            $done = $status === MailHandlingStatus::Done;
            $handling->forceFill([
                'handling_status' => $status,
                'handled_by' => $done ? $actor->id : null,
                'handled_at' => $done ? now() : null,
            ])->save();

            return $handling;
        });
        if ($handling->wasChanged('handling_status') && $handling->assigned_user_id !== null) {
            $this->forgetQueues($message, (int) $handling->assigned_user_id);
        }

        return $handling;
    }

    /**
     * Letzte Antwort festhalten — Anschluss für den Versand (MVP-2041), nach
     * angenommener Zustellung. Prüft keine Rechte: die Antwort ist geschehen.
     */
    public function recordReply(MailMessage $source, User $by, ?CarbonInterface $at = null): MailMessageHandling {
        return DB::transaction(function () use ($source, $by, $at): MailMessageHandling {
            $handling = MailMessageHandling::query()->withoutGlobalScopes()->whereKey($this->ensure($source))->lockForUpdate()->firstOrFail();
            $handling->forceFill(['last_reply_at' => $at ?? now(), 'last_reply_user_id' => $by->id])->save();

            return $handling;
        });
    }

    /** Die Nachricht der Bearbeitung, wie sie jetzt im Cache steht — auch nach dem Verschieben. */
    public function currentMessage(User $user, MailMessageHandling $handling): ?MailMessage {
        return MailMessage::query()->withoutGlobalScopes()
            ->accessibleTo($user, MailRight::Read)
            ->present()
            ->where('mail_messages.mail_account_id', $handling->mail_account_id)
            ->where('mail_messages.stable_key', $handling->stable_key)
            ->orderByDesc('mail_messages.id')
            ->first();
    }

    /**
     * Zuständigkeiten einer Person freigeben — in einem Postfach (Lesen
     * entzogen) oder in allen ihrer Organisation (Austritt).
     */
    public function releaseAssignments(User $user, ?MailAccount $account = null): int {
        $released = MailMessageHandling::query()->withoutGlobalScopes()
            ->where('organization_id', $account !== null ? $account->organization_id : $user->organization_id)
            ->where('assigned_user_id', $user->id)
            ->when($account !== null, static fn ($q) => $q->where('mail_account_id', $account?->getKey()))
            ->update(['assigned_user_id' => null, 'assigner_user_id' => null, 'assigned_at' => now(), 'updated_at' => now()]);
        if ($released > 0) {
            $this->forgetQueue($user);
        }

        return $released;
    }

    /** Vorrat der Person sofort neu lesen; er liegt sonst eine Minute im Cache. */
    public function forgetQueue(User $user): void {
        $organization = Organization::query()->find($user->organization_id);
        if ($organization instanceof Organization) {
            $this->workQueue->forget($user, $organization);
        }
    }

    private function forgetQueues(MailMessage $message, ?int ...$userIds): void {
        $ids = array_values(array_unique(array_filter($userIds, static fn (?int $id): bool => $id !== null)));
        if ($ids === []) {
            return;
        }
        User::query()->forOrganization((int) $message->organization_id)->whereKey($ids)->get()
            ->each(fn (User $user) => $this->forgetQueue($user));
    }

    /** Ohne Mailinhalt: nur Postfach, zuweisende Person und Link. Kein Webhook, keine Vertretung. */
    private function notifyAssigned(MailMessageHandling $handling, MailMessage $message, User $assignee, User $actor): void {
        $account = MailAccount::query()->withoutGlobalScopes()->find($message->mail_account_id);
        $params = ['account' => (string) $account?->name, 'name' => (string) $actor->name];
        $this->notifications->notify(NotificationEvent::MailClientAssigned, $handling, $assignee, [
            'title' => (string) __('mailclient_team.notification.assigned_title'),
            'title_key' => 'mailclient_team.notification.assigned_title',
            'message' => (string) __('mailclient_team.notification.assigned', $params),
            'message_key' => 'mailclient_team.notification.assigned',
            'message_params' => $params,
            'url' => route('mailclient.handlings.show', $handling),
            'icon' => 'mail',
            'required_ability' => P::MailClientUse->value,
        ]);
    }

    /** @throws AuthorizationException */
    private function authorizeEdit(User $actor, MailMessage $message): void {
        if (! $actor->can(P::MailClientUse->value) || ! $this->access->allowsMessage($actor, $message, MailRight::Edit)) {
            throw new AuthorizationException((string) __('mailclient_team.error.edit_forbidden'));
        }
    }

    /** Kennung der Bearbeitung; die erste Änderung legt sie an. Sperren muss der Aufrufer in seiner Transaktion. */
    private function ensure(MailMessage $message): int {
        $key = ['mail_account_id' => (int) $message->mail_account_id, 'stable_key' => (string) $message->stable_key];
        $id = MailMessageHandling::query()->withoutGlobalScopes()->where($key)->value('id');

        return (int) ($id ?? MailMessageHandling::query()->withoutGlobalScopes()->createOrFirst($key, [
            'organization_id' => (int) $message->organization_id,
            'handling_status' => MailHandlingStatus::Open,
        ])->getKey());
    }
}
