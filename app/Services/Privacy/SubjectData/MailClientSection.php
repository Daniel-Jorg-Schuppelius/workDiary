<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailClientSection.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Privacy\SubjectData;

use App\Enums\MailClient\{MailAccountKind, MailRight};
use App\Models\Invoicing\TextBlock;
use App\Models\MailClient\{MailAccount,
    MailAccountEvent,
    MailAccountMember,
    MailDispatch,
    MailDraft,
    MailMessage,
    MailMessageHandling,
    MailMigrationRun,
    MailRule,
    MailTemplateAttachment
};
use App\Models\Platform\User;
use Illuminate\Database\Eloquent\{Builder, Model};

/**
 * Mailclient einer beschäftigten Person (MVP-2093): Postfächer, Mitgliedschaften,
 * Zuständigkeiten, Regeln, persönliche Vorlagen, Entwürfe, Versandaufträge,
 * Umstiegsläufe und das Postfach-Protokoll — nur Metadaten. Texte von Vorlagen,
 * Entwürfen und Versandaufträgen, Bedingungen der Regeln und Zugangsdaten
 * stehen nicht darin (Entscheidung des Inhabers: alles außer Mailtexten).
 */
class MailClientSection extends AbstractSubjectSection {
    use NamesMailboxes;

    public function key(): string {
        return 'mailclient';
    }

    public function title(): string {
        return (string) __('mailclient.privacy.title');
    }

    public function portable(): bool {
        return false;
    }

    public function build(Model $subject): array {
        $this->expect($subject, User::class);
        /** @var User $subject */
        $organizationId = (int) $subject->organization_id;
        $userId = (int) $subject->id;

        return ['families' => [
            $this->family(
                'mail_accounts',
                (string) __('mailclient.privacy.family.accounts'),
                MailAccount::query()->withoutGlobalScopes()
                    ->where('organization_id', $organizationId)
                    ->where('kind', MailAccountKind::Personal->value)
                    ->where('owner_user_id', $userId),
                'created_at',
                columns: [
                    'created_at' => $this->column('created_at'),
                    'name' => $this->column('name'),
                    'email_address' => $this->column('address'),
                    'provider' => $this->column('provider'),
                    'status' => $this->column('status'),
                    'last_synced_at' => $this->column('last_synced_at'),
                    'disconnected_at' => $this->column('disconnected_at'),
                ],
            ),
            $this->memberships($organizationId, $userId),
            $this->handlings($organizationId, $userId),
            $this->accountEvents($organizationId, $userId),
            $this->rules($organizationId, $userId),
            $this->templates($organizationId, $userId),
            $this->drafts($organizationId, $userId),
            $this->dispatches($organizationId, $userId),
            $this->migrations($organizationId, $userId),
        ]];
    }

    private function column(string $key): string {
        return (string) __('mailclient.privacy.column.' . $key);
    }

    /** @return array{table: string, label: string, count: int, from: string|null, to: string|null, columns: array<string, string>, rows: list<list<string|null>>} */
    private function memberships(int $organizationId, int $userId): array {
        $members = MailAccountMember::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('user_id', $userId)
            ->with(['account' => static fn ($query) => $query->withoutGlobalScopes()])
            ->orderBy('created_at')->orderBy('id')
            ->get();

        return $this->rowFamily(
            'mail_account_members',
            (string) __('mailclient.privacy.family.memberships'),
            [
                'created_at' => $this->column('created_at'),
                'mailbox' => $this->column('mailbox'),
                'kind' => $this->column('kind'),
                'rights' => $this->column('rights'),
                'valid_until' => $this->column('valid_until'),
            ],
            $members,
            fn (MailAccountMember $member): array => [
                $this->str($member->created_at),
                $this->mailboxLabel($organizationId, (int) $member->mail_account_id),
                $this->str($member->account?->kind),
                $this->str(implode(', ', array_map(
                    static fn (MailRight $right): string => $right->label(),
                    array_values(array_filter(MailRight::cases(), static fn (MailRight $right): bool => $member->getAttribute($right->column()) === true)),
                ))),
                $this->str($member->valid_until),
            ],
            static fn (MailAccountMember $member): mixed => $member->created_at,
        );
    }

    /**
     * Zuständig, erledigt oder zuletzt geantwortet — mit dem Betreff der Nachricht,
     * solange sie im Zwischenspeicher liegt.
     *
     * @return array{table: string, label: string, count: int, from: string|null, to: string|null, columns: array<string, string>, rows: list<list<string|null>>}
     */
    private function handlings(int $organizationId, int $userId): array {
        $handlings = MailMessageHandling::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where(static fn (Builder $query): Builder => $query->where('assigned_user_id', $userId)
                ->orWhere('handled_by', $userId)
                ->orWhere('last_reply_user_id', $userId))
            ->orderBy('created_at')->orderBy('id')
            ->get();
        $subjects = [];
        if ($handlings->isNotEmpty()) {
            MailMessage::query()->withoutGlobalScopes()
                ->where('organization_id', $organizationId)
                ->whereIn('mail_account_id', $handlings->pluck('mail_account_id')->unique()->all())
                ->whereIn('stable_key', $handlings->pluck('stable_key')->unique()->all())
                ->orderBy('id')
                ->get(['mail_account_id', 'stable_key', 'subject'])
                ->each(static function (MailMessage $message) use (&$subjects): void {
                    $subjects[$message->mail_account_id . '|' . $message->stable_key] ??= $message->subject;
                });
        }

        return $this->rowFamily(
            'mail_message_handlings',
            (string) __('mailclient.privacy.family.handlings'),
            [
                'assigned_at' => $this->column('assigned_at'),
                'mailbox' => $this->column('mailbox'),
                'subject' => $this->column('subject'),
                'relation' => $this->column('relation'),
                'status' => $this->column('status'),
                'handled_at' => $this->column('handled_at'),
                'last_reply_at' => $this->column('last_reply_at'),
            ],
            $handlings,
            function (MailMessageHandling $handling) use ($organizationId, $userId, $subjects): array {
                $relation = array_keys(array_filter([
                    'assigned' => (int) $handling->assigned_user_id === $userId,
                    'handled' => (int) $handling->handled_by === $userId,
                    'replied' => (int) $handling->last_reply_user_id === $userId,
                ]));

                return [
                    $this->str($handling->assigned_at),
                    $this->mailboxLabel($organizationId, (int) $handling->mail_account_id),
                    $this->str($subjects[$handling->mail_account_id . '|' . $handling->stable_key] ?? null),
                    $this->str(implode(', ', array_map(static fn (string $key): string => (string) __('mailclient.privacy.relation.' . $key), $relation))),
                    $this->str($handling->handling_status),
                    $this->str($handling->handled_at),
                    $this->str($handling->last_reply_at),
                ];
            },
            static fn (MailMessageHandling $handling): mixed => $handling->assigned_at ?? $handling->handled_at ?? $handling->last_reply_at,
        );
    }

    /**
     * Protokoll der Postfächer: Einträge, die die Person ausgelöst hat oder die
     * ihre Mitgliedschaft betreffen. Das Journal trägt nie Mailinhalt.
     *
     * @return array{table: string, label: string, count: int, from: string|null, to: string|null, columns: array<string, string>, rows: list<list<string|null>>}
     */
    private function accountEvents(int $organizationId, int $userId): array {
        $events = MailAccountEvent::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where(static fn (Builder $query): Builder => $query->where('actor_user_id', $userId)->orWhere('payload->user_id', $userId))
            ->orderBy('occurred_at')->orderBy('id')
            ->get();

        return $this->rowFamily(
            'mail_account_events',
            (string) __('mailclient.privacy.family.account_events'),
            [
                'occurred_at' => $this->column('occurred_at'),
                'mailbox' => $this->column('mailbox'),
                'event' => $this->column('event'),
            ],
            $events,
            fn (MailAccountEvent $event): array => [
                $this->str($event->getAttribute('occurred_at')),
                $this->mailboxLabel($organizationId, (int) $event->getAttribute('mail_account_id')),
                $this->str($event->label()),
            ],
            static fn (MailAccountEvent $event): mixed => $event->getAttribute('occurred_at'),
        );
    }

    /** @return array{table: string, label: string, count: int, from: string|null, to: string|null, columns: array<string, string>, rows: list<list<string|null>>} */
    private function rules(int $organizationId, int $userId): array {
        $rules = MailRule::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('owner_user_id', $userId)
            ->orderBy('created_at')->orderBy('id')
            ->get(['id', 'mail_account_id', 'kind', 'name', 'priority', 'is_active', 'created_at']);

        return $this->rowFamily(
            'mail_rules',
            (string) __('mailclient.privacy.family.rules'),
            [
                'created_at' => $this->column('created_at'),
                'name' => $this->column('name'),
                'kind' => $this->column('kind'),
                'mailbox' => $this->column('mailbox'),
                'active' => $this->column('active'),
            ],
            $rules,
            fn (MailRule $rule): array => [
                $this->str($rule->created_at),
                $this->str($rule->name),
                $this->str($rule->kind),
                $this->mailboxLabel($organizationId, (int) $rule->mail_account_id),
                $this->str($rule->is_active),
            ],
            static fn (MailRule $rule): mixed => $rule->created_at,
        );
    }

    /** @return array{table: string, label: string, count: int, from: string|null, to: string|null, columns: array<string, string>, rows: list<list<string|null>>} */
    private function templates(int $organizationId, int $userId): array {
        $templates = TextBlock::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('owner_user_id', $userId)
            ->orderBy('created_at')->orderBy('id')
            ->get();
        $attachments = MailTemplateAttachment::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->whereIn('text_block_id', $templates->modelKeys())
            ->toBase()->groupBy('text_block_id')->selectRaw('text_block_id, COUNT(*) as cnt')
            ->pluck('cnt', 'text_block_id');

        return $this->rowFamily(
            'mail_templates',
            (string) __('mailclient.privacy.family.templates'),
            [
                'created_at' => $this->column('created_at'),
                'name' => $this->column('name'),
                'languages' => $this->column('languages'),
                'attachments' => $this->column('attachments'),
                'active' => $this->column('active'),
                'updated_at' => $this->column('updated_at'),
            ],
            $templates,
            fn (TextBlock $template): array => [
                $this->str($template->created_at),
                $this->str($template->name),
                $this->str(implode(', ', array_keys(array_filter((array) $template->texts, static fn (mixed $text): bool => trim((string) $text) !== '')))),
                $this->str((int) ($attachments[$template->id] ?? 0)),
                $this->str($template->is_active),
                $this->str($template->updated_at),
            ],
            static fn (TextBlock $template): mixed => $template->created_at,
        );
    }

    /** @return array{table: string, label: string, count: int, from: string|null, to: string|null, columns: array<string, string>, rows: list<list<string|null>>} */
    private function drafts(int $organizationId, int $userId): array {
        $drafts = MailDraft::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('author_user_id', $userId)
            ->orderBy('created_at')->orderBy('id')
            ->get(['id', 'mail_account_id', 'mode', 'subject', 'saved_at', 'created_at']);

        return $this->rowFamily(
            'mail_drafts',
            (string) __('mailclient.privacy.family.drafts'),
            [
                'created_at' => $this->column('created_at'),
                'mailbox' => $this->column('mailbox'),
                'mode' => $this->column('mode'),
                'subject' => $this->column('subject'),
                'saved_at' => $this->column('saved_at'),
            ],
            $drafts,
            fn (MailDraft $draft): array => [
                $this->str($draft->created_at),
                $this->mailboxLabel($organizationId, (int) $draft->mail_account_id),
                $this->str($draft->mode),
                $this->str($draft->subject),
                $this->str($draft->saved_at),
            ],
            static fn (MailDraft $draft): mixed => $draft->created_at,
        );
    }

    /** @return array{table: string, label: string, count: int, from: string|null, to: string|null, columns: array<string, string>, rows: list<list<string|null>>} */
    private function dispatches(int $organizationId, int $userId): array {
        $dispatches = MailDispatch::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('user_id', $userId)
            ->orderBy('created_at')->orderBy('id')
            ->get(['id', 'mail_account_id', 'status', 'scheduled_at', 'accepted_at', 'cancelled_at', 'created_at']);

        return $this->rowFamily(
            'mail_dispatches',
            (string) __('mailclient.privacy.family.dispatches'),
            [
                'created_at' => $this->column('created_at'),
                'mailbox' => $this->column('mailbox'),
                'status' => $this->column('status'),
                'scheduled_at' => $this->column('scheduled_at'),
                'accepted_at' => $this->column('accepted_at'),
                'cancelled_at' => $this->column('cancelled_at'),
            ],
            $dispatches,
            fn (MailDispatch $dispatch): array => [
                $this->str($dispatch->created_at),
                $this->mailboxLabel($organizationId, (int) $dispatch->mail_account_id),
                $this->str($dispatch->status),
                $this->str($dispatch->scheduled_at),
                $this->str($dispatch->accepted_at),
                $this->str($dispatch->cancelled_at),
            ],
            static fn (MailDispatch $dispatch): mixed => $dispatch->created_at,
        );
    }

    /** @return array{table: string, label: string, count: int, from: string|null, to: string|null, columns: array<string, string>, rows: list<list<string|null>>} */
    private function migrations(int $organizationId, int $userId): array {
        $runs = MailMigrationRun::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('owner_user_id', $userId)
            ->withCount(['items' => static fn ($query) => $query->withoutGlobalScopes()])
            ->orderBy('created_at')->orderBy('id')
            ->get();

        return $this->rowFamily(
            'mail_migration_runs',
            (string) __('mailclient.privacy.family.migrations'),
            [
                'created_at' => $this->column('created_at'),
                'kind' => $this->column('kind'),
                'direction' => $this->column('direction'),
                'format' => $this->column('format'),
                'mailbox' => $this->column('mailbox'),
                'items' => $this->column('items'),
                'status' => $this->column('status'),
                'finished_at' => $this->column('finished_at'),
            ],
            $runs,
            fn (MailMigrationRun $run): array => [
                $this->str($run->created_at),
                $this->str($run->kind),
                $this->str($run->direction),
                $this->str($run->source_format),
                $this->mailboxLabel($organizationId, $run->mail_account_id),
                $this->str((int) $run->getAttribute('items_count')),
                $this->str($run->status),
                $this->str($run->finished_at),
            ],
            static fn (MailMigrationRun $run): mixed => $run->created_at,
        );
    }
}
