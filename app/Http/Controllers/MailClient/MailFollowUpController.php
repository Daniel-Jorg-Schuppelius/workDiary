<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailFollowUpController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\MailClient;

use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Http\Requests\MailClient\StoreMailFollowUpRequest;
use App\Models\Communication\CommunicationNote;
use App\Models\MailClient\{MailAccount, MailMessage};
use App\Models\Platform\User;
use App\Models\Project\{Project, Task};
use App\Services\MailClient\FollowUp\MailFollowUpService;
use App\Services\MailClient\MailAccountAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Nachverfolgung aus einer Mail (Feature 209, MVP-2087): Aufgabe im Projekt oder
 * private Wiedervorlage. Ohne Leserecht am Postfach antwortet jede Route mit 404,
 * ohne Recht am Zielobjekt mit 403; ein Projekt eines anderen Mandanten gibt es nicht.
 */
class MailFollowUpController extends Controller {
    use ResolvesCurrentOrganization;

    private const int PROJECT_CHOICES = 500;

    public function __construct(
        private readonly MailAccountAccess $access,
        private readonly MailFollowUpService $followUps,
    ) {}

    public function create(MailMessage $message, string $kind): View {
        Gate::authorize('viewAny', MailAccount::class);
        $user = $this->authUser();
        abort_unless($message->remote_deleted_at === null && $this->access->allowsMessage($user, $message), 404);
        $this->authorizeKind($kind);

        $projects = $kind === MailFollowUpService::KIND_TASK
            ? Project::query()->orderBy('name')->limit(self::PROJECT_CHOICES)->get(['id', 'name', 'customer_id', 'foreign_customer_id', 'organization_id'])
                ->filter(static fn (Project $p): bool => Gate::allows('view', $p))->values()
            : collect();

        return view('mailclient.followup._dialog', [
            'message' => $message,
            'kind' => $kind,
            'projects' => $projects,
            'users' => $kind === MailFollowUpService::KIND_TASK
                ? User::query()->where('organization_id', $this->currentOrganization()->id)->orderBy('name')->get(['id', 'name'])
                : collect(),
            'canFlag' => $this->followUps->canFlag($user, $message),
            'links' => $this->followUps->linked($user, $message),
        ]);
    }

    public function store(StoreMailFollowUpRequest $request, MailMessage $message, string $kind): RedirectResponse {
        $this->authorizeKind($kind);
        $user = $this->authUser();
        $input = $request->followUp();

        if ($kind === MailFollowUpService::KIND_TASK) {
            $project = Project::query()->find((int) $request->validated('project_id'));
            abort_unless($project instanceof Project, 404);
            Gate::authorize('view', $project);
            $result = $this->followUps->createTask($user, $message, $project, $input);
            $flash = __('mailclient_followup.flash.task_created');
        } else {
            $result = $this->followUps->createNote($user, $message, $this->currentOrganization(), $input);
            $flash = __('mailclient_followup.flash.note_created');
        }

        $redirect = redirect()->route('mailclient.messages.show', $message)->with('success', $flash);

        return $result->flagged === false ? $redirect->with('warning', __('mailclient_followup.flash.flag_failed')) : $redirect;
    }

    /** Aufgabe braucht das Aufgabenrecht, die Wiedervorlage das Notizrecht — wie die Dialoge der Zielmodule. */
    private function authorizeKind(string $kind): void {
        abort_unless(in_array($kind, MailFollowUpService::KINDS, true), 404);
        Gate::authorize('create', $kind === MailFollowUpService::KIND_TASK ? Task::class : CommunicationNote::class);
    }
}
