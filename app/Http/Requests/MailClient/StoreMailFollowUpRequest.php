<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : StoreMailFollowUpRequest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Requests\MailClient;

use App\Enums\Task\TaskPriority;
use App\Http\Requests\BaseFormRequest;
use App\Http\Requests\Concerns\DecodesSqidInputs;
use App\Models\MailClient\{MailAccount, MailMessage};
use App\Models\Platform\User;
use App\Models\Project\Project;
use App\Rules\TimestampRange;
use App\Services\MailClient\FollowUp\{MailFollowUpInput, MailFollowUpService};
use App\Services\MailClient\MailAccountAccess;
use App\Support\Tz;
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\NumberHelper;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Nachverfolgung aus einer Mail (MVP-2087). Ohne Leserecht am Postfach antwortet
 * die Route wie bei einer unbekannten Nachricht, noch vor der Prüfung der
 * Eingaben. Projekt und Bearbeiter prüft der Controller bzw. der Dienst.
 */
final class StoreMailFollowUpRequest extends BaseFormRequest {
    use DecodesSqidInputs;

    /** @var array<string, class-string> */
    protected array $sqidFields = [
        'project_id' => Project::class,
        'assigned_user_id' => User::class,
    ];

    public function authorize(): bool {
        Gate::authorize('viewAny', MailAccount::class);
        $message = $this->route('message');
        $user = $this->user();
        abort_unless(
            $user instanceof User && $message instanceof MailMessage && $message->remote_deleted_at === null
                && app(MailAccountAccess::class)->allowsMessage($user, $message),
            404,
        );

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array {
        $common = [
            'title' => ['nullable', 'required_unless:take_subject,1', 'string', 'max:' . MailFollowUpService::TITLE_MAX],
            'take_subject' => ['nullable', 'boolean'],
            'take_text' => ['nullable', 'boolean'],
            'flag' => ['nullable', 'boolean'],
        ];

        return $this->kind() === MailFollowUpService::KIND_TASK
            ? [
                ...$common,
                'project_id' => ['required', 'integer', 'min:1'],
                'due_date' => ['required', 'date_format:Y-m-d'],
                'priority' => ['required', Rule::enum(TaskPriority::class)],
                'assigned_user_id' => ['required', 'integer', 'min:1'],
            ]
            : [
                ...$common,
                'next_action_due_at' => ['required', 'date', new TimestampRange()],
                'note' => ['nullable', 'string', 'max:' . MailFollowUpService::TEXT_MAX],
            ];
    }

    public function kind(): string {
        return (string) $this->route('kind');
    }

    public function followUp(): MailFollowUpInput {
        $data = $this->validated();
        $task = $this->kind() === MailFollowUpService::KIND_TASK;

        return new MailFollowUpInput(
            title: is_string($data['title'] ?? null) ? $data['title'] : null,
            // Fälligkeit einer Aufgabe ist ein Tag (Mitternacht UTC wie der Cast `date`), die Wiedervorlage ein Zeitpunkt in Ortszeit.
            dueAt: $task
                ? CarbonImmutable::parse((string) $data['due_date'], 'UTC')
                : CarbonImmutable::parse((string) Tz::toUtcString((string) $data['next_action_due_at']), 'UTC'),
            takeSubject: (bool) ($data['take_subject'] ?? false),
            takeText: (bool) ($data['take_text'] ?? false),
            flag: (bool) ($data['flag'] ?? false),
            priority: $task ? TaskPriority::from((string) $data['priority']) : TaskPriority::Medium,
            assigneeId: $task ? NumberHelper::toIntOrNull($data['assigned_user_id'] ?? null) : null,
            note: $task ? null : (is_string($data['note'] ?? null) ? $data['note'] : null),
        );
    }
}
