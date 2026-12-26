<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailFollowUpService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\FollowUp;

use App\Enums\Communication\{CommunicationDirection, CommunicationNoteType, CommunicationVisibility};
use App\Enums\MailClient\MailMessageAction;
use App\Enums\Task\TaskStatus;
use App\Models\Communication\CommunicationNote;
use App\Models\MailClient\{MailAccount, MailFollowUpLink, MailMessage};
use App\Models\Platform\{Organization, User};
use App\Models\Project\{Project, Task};
use App\Services\Communication\CommunicationNoteService;
use App\Services\MailClient\Actions\MailMessageActions;
use App\Services\MailClient\MailAccountAccess;
use App\Services\MailClient\Reading\MailReader;
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\{Carbon, Collection};
use Illuminate\Support\Facades\{DB, Gate};
use Illuminate\Validation\ValidationException;

/**
 * Nachverfolgung aus Mails (Feature 209, MVP-2087) über die vorhandenen Objekte:
 * Aufgabe im Projekt (Zuständigkeit, Fälligkeit, Arbeitsvorrat, To-Do-Abgleich)
 * oder private Wiedervorlage als Notiz der Verfasserin. Verknüpft wird über Konto
 * und stabilen Schlüssel. Aus der Mail gelangt nur, was die Person ausdrücklich
 * freigibt (Betreff, Text); den Merker setzt nur, wer ihn mit anlegt — eine
 * Markierung allein legt nichts an.
 */
final class MailFollowUpService {
    public const string KIND_TASK = 'task';

    public const string KIND_NOTE = 'note';

    public const array KINDS = [self::KIND_TASK, self::KIND_NOTE];

    public const int TITLE_MAX = 180;

    public const int TEXT_MAX = 8000;

    public function __construct(
        private readonly MailAccountAccess $access,
        private readonly MailReader $reader,
        private readonly MailMessageActions $actions,
        private readonly CommunicationNoteService $notes,
    ) {}

    /**
     * Verknüpft ein vorhandenes Objekt mit der Nachricht — auch für andere
     * Bereiche, etwa einen Termin aus der Mail. Wer die Mail nicht lesen darf,
     * bekommt 404; doppelte Verknüpfungen entstehen nicht.
     */
    public function link(User $actor, MailMessage $message, Model $linkable): MailFollowUpLink {
        $this->assertReadable($actor, $message);

        return MailFollowUpLink::query()->withoutGlobalScopes()->firstOrCreate([
            'mail_account_id' => (int) $message->mail_account_id,
            'stable_key' => (string) $message->stable_key,
            'linkable_type' => $linkable->getMorphClass(),
            'linkable_id' => (int) $linkable->getKey(),
        ], [
            'organization_id' => (int) $message->organization_id,
            'created_by' => (int) $actor->getKey(),
        ]);
    }

    /**
     * Verknüpfte Objekte, soweit die Person sie sehen darf; ohne Leserecht an
     * der Mail keine. Gelöschte Objekte fallen heraus.
     *
     * @return Collection<int, MailFollowUpLink>
     */
    public function linked(User $viewer, MailMessage $message): Collection {
        if (! $this->access->allowsMessage($viewer, $message)) {
            return collect();
        }
        $gate = Gate::forUser($viewer);

        return MailFollowUpLink::query()->withoutGlobalScopes()
            ->where('mail_account_id', $message->mail_account_id)
            ->where('stable_key', $message->stable_key)
            ->with('linkable')
            ->orderBy('id')
            ->get()
            ->filter(static fn (MailFollowUpLink $link): bool => $link->linkable instanceof Model && $gate->allows('view', $link->linkable))
            ->values();
    }

    /** Merker anbieten: nur mit Bearbeitungsrecht am Postfach und wenn er noch fehlt. */
    public function canFlag(User $user, MailMessage $message): bool {
        $account = MailAccount::query()->withoutGlobalScopes()->find($message->mail_account_id);

        return $account instanceof MailAccount && ! $message->is_flagged && $this->actions->options($user, $account)->canFlag;
    }

    /**
     * Bearbeiter wie im Aufgabendialog: dem Projekt zugeordnete Personen, ohne
     * Zuordnung alle der Organisation des Projekts.
     *
     * @return Collection<int, User>
     */
    public function assignableUsers(Project $project): Collection {
        $assignable = $project->assignableUsers();

        return $assignable->isNotEmpty()
            ? $assignable->values()
            : User::query()->where('organization_id', $project->organization_id)->orderBy('name')->get(['id', 'name']);
    }

    public function createTask(User $actor, MailMessage $message, Project $project, MailFollowUpInput $input): MailFollowUpResult {
        $this->assertReadable($actor, $message);
        $assigneeId = $input->assigneeId ?? (int) $actor->getKey();
        if (! $this->assignableUsers($project)->contains('id', $assigneeId)) {
            throw ValidationException::withMessages(['assigned_user_id' => (string) __('mailclient_followup.error.assignee')]);
        }
        $title = $this->title($message, $input);
        $text = $input->takeText ? $this->mailText($actor, $message) : null;

        $task = DB::transaction(function () use ($actor, $message, $project, $input, $assigneeId, $title, $text): Task {
            /** @var Task $task */
            $task = $project->tasks()->create([
                'organization_id' => $project->organization_id,
                'title' => StringHelper::truncate($title, 200, '…'),
                'description' => $text,
                'status' => TaskStatus::Open,
                'priority' => $input->priority,
                'due_date' => $input->dueAt->toDateString(),
                'created_by' => (int) $actor->getKey(),
            ]);
            $task->syncAssignees([$assigneeId]);
            $this->link($actor, $message, $task);

            return $task;
        });

        return new MailFollowUpResult($task, $this->flag($actor, $message, $input));
    }

    /**
     * Private Wiedervorlage der Verfasserin, abgelegt bei der Organisation:
     * zuständig ist nur sie, der Frist-Scan stellt sie nicht zu, der Arbeitsvorrat
     * zeigt sie ihr allein.
     */
    public function createNote(User $actor, MailMessage $message, Organization $organization, MailFollowUpInput $input): MailFollowUpResult {
        $this->assertReadable($actor, $message);
        $title = StringHelper::truncate($this->title($message, $input), self::TITLE_MAX, '…');
        $own = StringHelper::trimToNull($input->note);
        $text = $input->takeText ? $this->mailText($actor, $message) : null;
        $body = implode("\n\n", array_filter([$own, $text], static fn (?string $part): bool => $part !== null && $part !== ''));

        $note = DB::transaction(function () use ($actor, $message, $organization, $input, $title, $body): CommunicationNote {
            $note = $this->notes->create($organization, $actor, [
                'type' => CommunicationNoteType::Internal->value,
                'direction' => CommunicationDirection::Internal->value,
                'occurred_at' => Carbon::now()->toDateTimeString(),
                'subject' => $title,
                'body' => StringHelper::truncate($body !== '' ? $body : $title, self::TEXT_MAX, '…'),
                'next_action' => $title,
                'next_action_due_at' => $input->dueAt->utc()->toDateTimeString(),
                'next_action_user_id' => (int) $actor->getKey(),
                'visibility' => CommunicationVisibility::Private->value,
            ]);
            $this->link($actor, $message, $note);

            return $note;
        });

        return new MailFollowUpResult($note, $this->flag($actor, $message, $input));
    }

    /** Titel aus der Eingabe; der Betreff nur auf ausdrückliche Wahl. */
    private function title(MailMessage $message, MailFollowUpInput $input): string {
        $title = StringHelper::trimToNull($input->title);
        if ($title === null && $input->takeSubject) {
            $title = StringHelper::trimToNull($message->subject) ?? (string) __('mailclient.mailbox.no_subject');
        }
        if ($title === null) {
            throw ValidationException::withMessages(['title' => (string) __('mailclient_followup.error.title_required')]);
        }

        return $title;
    }

    /** Text der Mail; kann der Anbieter ihn nicht liefern, wird nichts angelegt statt still ohne Text. */
    private function mailText(User $actor, MailMessage $message): string {
        $reading = $this->reader->open($actor, $message);
        $text = StringHelper::trimToNull($reading->body?->body_text);
        if ($text === null) {
            throw ValidationException::withMessages(['take_text' => (string) __('mailclient_followup.error.text_unavailable', [
                'reason' => $reading->failureText() ?? (string) __('mailclient_followup.error.text_empty'),
            ])]);
        }

        return StringHelper::truncate($text, self::TEXT_MAX, '…');
    }

    /** Merker nach dem Anlegen; scheitert der Anbieter, bleibt das Objekt und der Aufrufer meldet es. */
    private function flag(User $actor, MailMessage $message, MailFollowUpInput $input): ?bool {
        if (! $input->flag || ! $this->canFlag($actor, $message)) {
            return null;
        }
        $report = $this->actions->apply($actor, [(int) $message->getKey()], MailMessageAction::Flag, (int) $message->mail_folder_id);

        return $report->succeeded() > 0;
    }

    private function assertReadable(User $user, MailMessage $message): void {
        if ($message->remote_deleted_at !== null || ! $this->access->allowsMessage($user, $message)) {
            throw (new AuthorizationException)->withStatus(404);
        }
    }
}
