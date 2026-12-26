<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WorkQuestionController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\WorkQueue;

use App\Enums\WorkQueue\WorkQuestionAnswer;
use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Http\Requests\WorkQueue\{AnswerWorkQuestionRequest, ForwardWorkQuestionRequest, StoreWorkQuestionRequest};
use App\Models\Platform\User;
use App\Models\WorkQueue\WorkQuestion;
use App\Services\WorkQueue\Questions\WorkQuestionService;
use App\Services\WorkQueue\WorkQueue;
use Illuminate\Database\Eloquent\{Collection, Model};
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Fragen an eine Person am Vorgang (Feature 179, MVP-2057): Dialog am
 * Vorgang, Seite der Frage mit Schnellantworten, Weitergeben, Später,
 * Zurückziehen. Wer was darf, entscheidet {@see \App\Policies\WorkQueue\WorkQuestionPolicy}.
 */
class WorkQuestionController extends Controller {
    use ResolvesCurrentOrganization;

    public function __construct(private readonly WorkQuestionService $questions) {}

    public function create(Request $request): View {
        Gate::authorize('create', WorkQuestion::class);
        $subject = $this->subjectFrom((string) $request->query('subject', ''));

        return view('work-questions._ask_dialog', [
            'subject' => $subject,
            'reference' => WorkQuestionService::reference($subject),
            'members' => $this->members((int) $this->authUser()->id),
        ]);
    }

    public function store(StoreWorkQuestionRequest $request): RedirectResponse {
        Gate::authorize('create', WorkQuestion::class);
        $data = $request->validated();
        $subject = $this->subjectFrom((string) $data['subject']);
        $addressee = User::query()->where('organization_id', $this->currentOrganization()->id)->findOrFail((int) $data['addressee_user_id']);

        $this->questions->ask($subject, $this->authUser(), $addressee, (string) $data['question']);

        return $this->backToSubject($subject)->with('success', __('work_questions.flash.asked', ['name' => (string) $addressee->name]));
    }

    public function show(WorkQuestion $workQuestion): View {
        $this->assertSameOrganization($workQuestion);
        Gate::authorize('view', $workQuestion);
        $workQuestion->load(['addressee:id,name', 'asker:id,name', 'answerer:id,name', 'journal.actor:id,name']);
        $subject = $workQuestion->subject;

        return view('work-questions.show', [
            'question' => $workQuestion,
            'subject' => $subject,
            'subjectUrl' => $subject instanceof Model ? WorkQuestionService::subjectUrl($subject) : null,
            'answers' => WorkQuestionAnswer::cases(),
        ]);
    }

    public function answer(AnswerWorkQuestionRequest $request, WorkQuestion $workQuestion): RedirectResponse {
        $this->assertSameOrganization($workQuestion);
        Gate::authorize('answer', $workQuestion);
        $data = $request->validated();
        $actor = $this->authUser();

        $this->questions->answer($workQuestion, $actor, WorkQuestionAnswer::from((string) $data['answer_kind']), $data['answer'] ?? null);
        app(WorkQueue::class)->forget($actor, $this->currentOrganization());

        return redirect()->route('work-questions.show', $workQuestion)->with('success', __('work_questions.flash.answered'));
    }

    public function forwardDialog(WorkQuestion $workQuestion): View {
        $this->assertSameOrganization($workQuestion);
        Gate::authorize('answer', $workQuestion);

        return view('work-questions._forward_dialog', [
            'question' => $workQuestion,
            'members' => $this->members((int) $workQuestion->addressee_user_id),
        ]);
    }

    public function forward(ForwardWorkQuestionRequest $request, WorkQuestion $workQuestion): RedirectResponse {
        $this->assertSameOrganization($workQuestion);
        Gate::authorize('answer', $workQuestion);
        $to = User::query()->where('organization_id', $this->currentOrganization()->id)->findOrFail((int) $request->validated('forward_to'));
        $actor = $this->authUser();

        $this->questions->forward($workQuestion, $actor, $to);
        app(WorkQueue::class)->forget($actor, $this->currentOrganization());

        // Danach darf die bisherige Person die Frage nur noch sehen, wenn sie beteiligt bleibt.
        return Gate::forUser($actor)->allows('view', $workQuestion->refresh())
            ? redirect()->route('work-questions.show', $workQuestion)->with('success', __('work_questions.flash.forwarded', ['name' => (string) $to->name]))
            : redirect()->toList('work-queue.index')->with('success', __('work_questions.flash.forwarded', ['name' => (string) $to->name]));
    }

    public function snooze(WorkQuestion $workQuestion): RedirectResponse {
        $this->assertSameOrganization($workQuestion);
        Gate::authorize('answer', $workQuestion);
        $actor = $this->authUser();

        $this->questions->snooze($workQuestion, $actor);
        app(WorkQueue::class)->forget($actor, $this->currentOrganization());

        return redirect()->toList('work-queue.index')->with('success', __('work_questions.flash.snoozed'));
    }

    public function withdraw(WorkQuestion $workQuestion): RedirectResponse {
        $this->assertSameOrganization($workQuestion);
        Gate::authorize('withdraw', $workQuestion);

        $this->questions->withdraw($workQuestion, $this->authUser());

        return redirect()->route('work-questions.show', $workQuestion)->with('success', __('work_questions.flash.withdrawn'));
    }

    private function subjectFrom(string $reference): Model {
        $subject = $this->questions->resolveSubject($reference, $this->authUser(), (int) $this->currentOrganization()->id);
        abort_if($subject === null, 404);

        return $subject;
    }

    private function backToSubject(Model $subject): RedirectResponse {
        $url = WorkQuestionService::subjectUrl($subject);

        return $url !== null ? redirect()->to($url) : redirect()->toList('work-queue.index');
    }

    /** @return Collection<int, User> aktive interne Mitglieder der Organisation ohne die genannte Person */
    private function members(int $exceptUserId): Collection {
        return User::query()
            ->where('organization_id', $this->currentOrganization()->id)
            ->whereNull('deactivated_at')
            ->whereNull('customer_id')
            ->whereKeyNot($exceptUserId)
            ->orderBy('name')
            ->get(['id', 'name']);
    }
}
