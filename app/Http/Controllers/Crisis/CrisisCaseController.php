<?php
/*
 * Created on   : Fri Jul 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CrisisCaseController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Crisis;

use App\Enums\Crisis\{CrisisActionStatus, CrisisCaseStatus, CrisisCommunicationStatus, CrisisContinuityImpactStatus};
use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Http\Requests\Crisis\{AddCrisisLinkRequest, AssignCrisisTeamRequest, DiscardCrisisCaseRequest, MarkCrisisCommunicationSentRequest, StoreCrisisActionRequest, StoreCrisisCaseRequest, StoreCrisisCommunicationRequest, StoreCrisisContinuityImpactRequest, StoreCrisisDecisionRequest, StoreCrisisReviewRequest, StoreCrisisRoleRequest, StoreCrisisSituationReportRequest, UpdateCrisisActionPredecessorRequest, UpdateCrisisActionRequest, UpdateCrisisCaseStatusRequest, UpdateCrisisContinuityImpactRequest};
use App\Models\Crisis\{CrisisCase, CrisisCommunication, CrisisRole, CrisisTeamAssignment};
use App\Models\Platform\User;
use App\Services\Crisis\{CrisisAlertService, CrisisDeadlineService, CrisisLinkTargets};
use App\Support\{ErrorText, Tz};
use App\Support\Query\DateRange;
use Illuminate\Contracts\View\View;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{Auth, Gate};

/**
 * Krisenakten (Feature 070, MVP-212–221, D9): Dashboard, Akte, Stab,
 * Entscheidungen/Maßnahmen, Kommunikation, BCM, Verknüpfungen, Nachbereitung.
 */
class CrisisCaseController extends Controller {
    use ResolvesCurrentOrganization;

    public function __construct(
        private readonly CrisisAlertService $alerts,
        private readonly CrisisDeadlineService $deadlines,
        private readonly CrisisLinkTargets $targets,
    ) {}

    public function index(Request $request): View {
        Gate::authorize('viewAny', CrisisCase::class);

        $statusFilter = CrisisCaseStatus::tryFrom($request->string('status')->toString());
        // Kachel „Aktive Krisen“ (ux-pattern-katalog §4): aktiv sind mehrere Status, die die Status-Auswahl einzeln kennt.
        $showActive = $request->string('show')->toString() === 'active';

        return view('crisis.index', [
            'showActive' => $showActive,
            'cases' => CrisisCase::query()
                ->with('responsible')
                ->when($statusFilter !== null, fn($q) => $q->where('status', $statusFilter))
                ->when($showActive, fn($q) => $q->whereIn('status', CrisisCaseStatus::active()))
                ->orderByDesc('id')
                ->paginate(25)
                ->withQueryString(),
            'activeCount' => CrisisCase::query()->whereIn('status', CrisisCaseStatus::active())->count(),
            'overdueActions' => \App\Models\Crisis\CrisisAction::query()
                ->whereIn('status', CrisisActionStatus::pending())
                ->whereNotNull('due_at')
                ->where('due_at', '<', now())
                ->count(),
            'openDecisionsExercises' => \App\Models\Crisis\CrisisExercise::query()
                ->whereNotNull('next_due_on')
                ->where('next_due_on', '<', DateRange::dayAfter(Tz::today()->addDays(30)))
                ->count(),
            'statuses' => CrisisCaseStatus::options(),
            'filters' => ['status' => $statusFilter->value ?? ''],
        ]);
    }

    /** Mit `from` und `source` eröffnet der Dialog die Krise aus einem Vorfall (MVP-1605). */
    public function create(Request $request): View {
        Gate::authorize('create', CrisisCase::class);

        $type = $request->string('from')->toString();
        $source = CrisisLinkTargets::isIncident($type) ? $this->targets->resolve($type, $request->string('source')->toString()) : null;

        return view('crisis._form_dialog', [
            'case' => new CrisisCase(),
            'source' => $source === null ? null : [
                'type' => $type,
                'sqid' => $request->string('source')->toString(),
                'label' => $this->targets->typeLabel($type) . ' ' . $this->targets->label($type, $source),
                'title' => (string) ($source->getAttribute('title') ?? ''),
                'category' => $this->targets->category($type),
            ],
        ]);
    }

    public function store(StoreCrisisCaseRequest $request): RedirectResponse {
        Gate::authorize('create', CrisisCase::class);
        $data = $request->safe()->except(['origin_type', 'origin_sqid']);
        $sourceType = $request->validated('origin_type');
        $source = is_string($sourceType) ? $this->targets->resolve($sourceType, (string) $request->validated('origin_sqid')) : null;
        if (is_string($sourceType) && $source === null) {
            return back()->withInput()->with('error', __('Zielobjekt nicht gefunden.'));
        }

        /** @var User $actor */
        $actor = Auth::user();
        $case = CrisisCase::query()->create([
            ...$data,
            'organization_id' => $this->currentOrganization()->id,
            'status' => CrisisCaseStatus::Reported,
            'responsible_user_id' => $actor->id,
            'created_by' => $actor->id,
        ]);
        $case->audit('crisis.reported', ['title' => $case->title, 'severity' => $case->severity]);
        if ($source !== null) {
            $case->links()->create([
                'organization_id' => $case->organization_id,
                'linkable_type' => $source->getMorphClass(),
                'linkable_id' => $source->getKey(),
                'note' => (string) __('crisis.link.opened_from'),
                'created_by' => $actor->id,
            ]);
            $case->audit('crisis.linked', ['type' => $sourceType, 'id' => $source->getKey()]);
        }

        return redirect()->route('crisis.show', $case)->with('status', __('Krisenakte eröffnet.'));
    }

    public function show(CrisisCase $case): View {
        Gate::authorize('view', $case);
        $case->load(['team.user', 'team.deputy', 'team.role', 'situationReports', 'decisions', 'actions.assignee', 'actions.dependsOn', 'communications', 'continuityImpacts', 'links.linkable', 'review', 'responsible']);

        return view('crisis.show', [
            'businessProcesses' => \App\Models\Crisis\CrisisBusinessProcess::query()->where('is_active', true)->orderBy('name')->get(),
            'case' => $case,
            'roles' => CrisisRole::query()->where('active', true)->orderBy('name')->get(),
            'users' => User::inCurrentOrganization()->orderBy('name')->get(['id', 'name']),
            'deadlines' => $this->deadlines->deadlinesFor($case),
            'canManage' => Gate::allows('update', $case),
            'roomMarkers' => app(\App\Services\Crisis\CrisisRoomService::class)->markers($case),
            'roomPresent' => app(\App\Services\Crisis\CrisisRoomService::class)->present($case),
            'roomPoints' => \App\Models\Crisis\CrisisMapPoint::query()->where('crisis_case_id', $case->id)->orderBy('id')->get(),
        ]);
    }

    // ── Lifecycle ────────────────────────────────────────────────────────

    public function activate(CrisisCase $case): RedirectResponse {
        Gate::authorize('approve', $case);
        if (! $case->canBeActivated()) {
            return back()->with('error', $case->activated_at !== null
                ? __('Die Akte wurde bereits aktiviert.')
                : __('Nur gemeldete/bewertete Krisen werden aktiviert.'));
        }
        $case->update(['status' => CrisisCaseStatus::Activated, 'activated_at' => now()]);
        $case->audit('crisis.activated', []);

        return back()->with('status', __('Krise aktiviert — Meldefristen laufen ab jetzt.'));
    }

    public function updateStatus(UpdateCrisisCaseStatusRequest $request, CrisisCase $case): RedirectResponse {
        Gate::authorize('update', $case);
        $target = CrisisCaseStatus::from($request->validated()['status']);

        // Gleicher Stand ist kein Übergang: ein doppelt gesendetes Formular bleibt ohne Wirkung.
        if ($target !== $case->status && ! $case->status->canTransitionTo($target)) {
            return back()->with('error', __('Statuswechsel von :from nach :to ist nicht zulässig.', ['from' => $case->status->label(), 'to' => $target->label()]));
        }
        $case->update(['status' => $target]);

        return back()->with('status', __('Status aktualisiert.'));
    }

    public function allClear(CrisisCase $case): RedirectResponse {
        Gate::authorize('approve', $case);
        if (! $case->status->canTransitionTo(CrisisCaseStatus::AllClear)) {
            return back()->with('error', __('Nur aktive Krisen werden entwarnt.'));
        }
        $case->update(['status' => CrisisCaseStatus::AllClear, 'all_clear_at' => now()]);
        $case->audit('crisis.all_clear', []);

        return back()->with('status', __('Entwarnung dokumentiert.'));
    }

    /** Fehlmeldung verwerfen (MVP-1517): nur aus „gemeldet“, mit Begründung im Auditverlauf. */
    public function discardForm(CrisisCase $case): View {
        Gate::authorize('approve', $case);
        abort_unless($case->status->canTransitionTo(CrisisCaseStatus::Discarded), 404);

        return view('crisis._discard_dialog', ['case' => $case]);
    }

    public function discard(DiscardCrisisCaseRequest $request, CrisisCase $case): RedirectResponse {
        Gate::authorize('approve', $case);
        if (! $case->status->canTransitionTo(CrisisCaseStatus::Discarded)) {
            return back()->with('error', __('Nur gemeldete, noch nicht bewertete Krisen werden verworfen.'));
        }
        $case->update(['status' => CrisisCaseStatus::Discarded]);
        $case->audit('crisis.discarded', ['reason' => $request->validated()['reason']]);

        return back()->with('status', __('Krisenfall verworfen.'));
    }

    public function close(CrisisCase $case): RedirectResponse {
        Gate::authorize('approve', $case);
        if ($case->review()->doesntExist()) {
            return back()->with('error', __('Vor dem Abschluss braucht die Krise eine Nachbereitung.'));
        }
        if (! $case->status->canTransitionTo(CrisisCaseStatus::Closed)) {
            return back()->with('error', __('Statuswechsel von :from nach :to ist nicht zulässig.', ['from' => $case->status->label(), 'to' => CrisisCaseStatus::Closed->label()]));
        }
        $case->update(['status' => CrisisCaseStatus::Closed, 'closed_at' => now()]);
        $case->audit('crisis.closed', []);

        return back()->with('status', __('Krisenakte geschlossen.'));
    }

    // ── Krisenstab + Alarmierung (MVP-213) ───────────────────────────────

    public function storeRole(StoreCrisisRoleRequest $request): RedirectResponse {
        Gate::authorize('create', CrisisCase::class);
        $data = $request->validated();

        CrisisRole::query()->firstOrCreate(
            ['organization_id' => $this->currentOrganization()->id, 'name' => $data['name']],
            ['description' => $data['description'] ?? null, 'active' => true],
        );

        return back()->with('status', __('Stabsrolle angelegt.'));
    }

    public function assignTeam(AssignCrisisTeamRequest $request, CrisisCase $case): RedirectResponse {
        Gate::authorize('update', $case);
        $data = $request->validated();

        $assignment = $case->team()->firstOrCreate([
            'organization_id' => $case->organization_id,
            'crisis_role_id' => $data['crisis_role_id'],
            'user_id' => $data['user_id'],
        ], [
            'deputy_user_id' => $data['deputy_user_id'] ?? null,
            'contact_note' => $data['contact_note'] ?? null,
        ]);
        // Notfallzugriff: die Benennung ist der auditierten Zugriffsgrund.
        $case->audit('crisis.team_assigned', ['assignment_id' => $assignment->id, 'user_id' => $data['user_id']]);

        return back()->with('status', __('Stabsmitglied benannt (Notfallzugriff auf die Akte aktiv).'));
    }

    public function removeTeam(CrisisCase $case, CrisisTeamAssignment $assignment): RedirectResponse {
        Gate::authorize('update', $case);
        abort_unless($assignment->crisis_case_id === $case->id, 404);
        $assignment->delete();
        $case->audit('crisis.team_removed', ['user_id' => $assignment->user_id]);

        return back()->with('status', __('Benennung entfernt.'));
    }

    public function alert(CrisisCase $case): RedirectResponse {
        Gate::authorize('update', $case);
        $count = $this->alerts->alert($case, $this->authUser());

        return back()->with('status', __(':count Stabsmitglieder alarmiert (Ruhezeiten überstimmt).', ['count' => $count]));
    }

    public function escalateAlert(CrisisCase $case): RedirectResponse {
        Gate::authorize('update', $case);
        $count = $this->alerts->escalate($case, $this->authUser());

        return back()->with('status', __(':count unquittierte Alarme eskaliert (inkl. Stellvertretung).', ['count' => $count]));
    }

    public function acknowledge(CrisisCase $case, CrisisTeamAssignment $assignment): RedirectResponse {
        Gate::authorize('acknowledge', $case);
        abort_unless($assignment->crisis_case_id === $case->id, 404);

        try {
            $this->alerts->acknowledge($assignment, $this->authUser());
        } catch (\RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }

        return back()->with('status', __('Alarm quittiert.'));
    }

    // ── Lagebild + Entscheidungen (MVP-214) ──────────────────────────────

    public function storeSituationReport(StoreCrisisSituationReportRequest $request, CrisisCase $case): RedirectResponse {
        Gate::authorize('update', $case);
        $data = $request->validated();

        $case->situationReports()->create([
            'organization_id' => $case->organization_id,
            'version' => (int) $case->situationReports()->max('version') + 1,
            ...$data,
            'created_by' => (int) Auth::id(),
        ]);

        return back()->with('status', __('Lagebericht (neue Version) dokumentiert.'));
    }

    public function storeDecision(StoreCrisisDecisionRequest $request, CrisisCase $case): RedirectResponse {
        Gate::authorize('update', $case);
        $data = $request->validated();

        $case->decisions()->create([
            'organization_id' => $case->organization_id,
            'decided_at' => now(),
            'decision' => $data['decision'],
            'rationale' => $data['rationale'] ?? null,
            'decided_by' => (int) Auth::id(),
        ]);

        return back()->with('status', __('Entscheidung protokolliert.'));
    }

    // ── Maßnahmen (MVP-216) ──────────────────────────────────────────────

    public function storeAction(StoreCrisisActionRequest $request, CrisisCase $case): RedirectResponse {
        Gate::authorize('update', $case);
        $data = $request->validated();
        if (($data['depends_on_id'] ?? null) !== null && ! $case->actions()->whereKey($data['depends_on_id'])->exists()) {
            return back()->withInput()->withErrors(['depends_on_id' => __('crisis.action.depends_foreign')]);
        }

        // Eingabe ist Ortszeit, gespeichert wird UTC (MVP-1950).
        $data['due_at'] = Tz::toUtcString($data['due_at'] ?? null);
        $case->actions()->create([
            'organization_id' => $case->organization_id,
            ...$data,
            'status' => CrisisActionStatus::Open,
        ]);

        return back()->with('status', __('Maßnahme erfasst.'));
    }

    public function updateAction(UpdateCrisisActionRequest $request, CrisisCase $case, \App\Models\Crisis\CrisisAction $action): RedirectResponse {
        Gate::authorize('update', $case);
        abort_unless($action->crisis_case_id === $case->id, 404);
        $data = $request->validated();

        $status = CrisisActionStatus::from($data['status']);
        // Abhängigkeit (MVP-1605): erledigt wird erst nach dem Vorgänger; ein abgebrochener Vorgänger gibt frei.
        $predecessor = $action->dependsOn;
        if ($status === CrisisActionStatus::Done && $predecessor !== null && ! $predecessor->status->isSettled()) {
            return back()->with('error', __('crisis.action.blocked_by', ['title' => $predecessor->title]));
        }
        $action->update([
            'status' => $status,
            'evidence_note' => $data['evidence_note'] ?? $action->evidence_note,
            'escalated_at' => $status === CrisisActionStatus::Open && $action->due_at !== null && $action->due_at->isPast() ? now() : $action->escalated_at,
        ]);

        return back()->with('status', __('Maßnahme aktualisiert.'));
    }

    /**
     * Vorgänger nachträglich setzen oder lösen (MVP-1628): nur Maßnahmen derselben
     * Akte, nie die Maßnahme selbst und nie eine, die schon auf sie wartet (Zyklus).
     */
    public function updateActionPredecessor(UpdateCrisisActionPredecessorRequest $request, CrisisCase $case, \App\Models\Crisis\CrisisAction $action): RedirectResponse {
        Gate::authorize('update', $case);
        abort_unless($action->crisis_case_id === $case->id, 404);
        $predecessorId = $request->validated()['depends_on_id'] ?? null;

        if ($predecessorId !== null) {
            $predecessor = $case->actions()->whereKey($predecessorId)->first();
            if ($predecessor === null) {
                return back()->withErrors(['depends_on_id' => __('crisis.action.depends_foreign')]);
            }
            // Zyklus: die Kette ab dem neuen Vorgänger führt zurück zur Maßnahme.
            for ($cursor = $predecessor, $seen = []; $cursor !== null && ! isset($seen[$cursor->id]); $cursor = $cursor->dependsOn) {
                if ((int) $cursor->id === (int) $action->id) {
                    return back()->withErrors(['depends_on_id' => __('crisis.action.depends_cycle')]);
                }
                $seen[$cursor->id] = true;
            }
        }

        // Auditable hält den alten und den neuen Vorgänger fest.
        $action->update(['depends_on_id' => $predecessorId]);

        return back()->with('status', __('crisis.action.predecessor_saved'));
    }

    // ── Kommunikation (MVP-217) ──────────────────────────────────────────

    public function storeCommunication(StoreCrisisCommunicationRequest $request, CrisisCase $case): RedirectResponse {
        Gate::authorize('update', $case);
        $data = $request->validated();

        $case->communications()->create([
            'organization_id' => $case->organization_id,
            ...$data,
            'status' => CrisisCommunicationStatus::Draft,
            'created_by' => (int) Auth::id(),
        ]);

        return back()->with('status', __('Kommunikationsentwurf angelegt.'));
    }

    public function approveCommunication(CrisisCase $case, CrisisCommunication $communication): RedirectResponse {
        Gate::authorize('approve', $case);
        abort_unless($communication->crisis_case_id === $case->id, 404);
        if (! $communication->status->canTransitionTo(CrisisCommunicationStatus::Approved)) {
            return back()->with('error', __('Nur Entwürfe werden freigegeben.'));
        }
        if ((int) $communication->created_by === (int) Auth::id()) {
            return back()->with('error', __('Selbstfreigabe ist nicht zulässig.'));
        }

        $communication->update(['status' => CrisisCommunicationStatus::Approved, 'approved_by' => (int) Auth::id(), 'approved_at' => now()]);
        $case->audit('crisis.communication_approved', ['audience' => $communication->audience]);

        return back()->with('status', __('Kommunikation freigegeben.'));
    }

    public function markCommunicationSent(MarkCrisisCommunicationSentRequest $request, CrisisCase $case, CrisisCommunication $communication): RedirectResponse {
        Gate::authorize('update', $case);
        abort_unless($communication->crisis_case_id === $case->id, 404);
        if (! $communication->status->canTransitionTo(CrisisCommunicationStatus::Sent)) {
            return back()->with('error', __('Aussendung erst nach Freigabe.'));
        }
        $data = $request->validated();

        $communication->update(['status' => CrisisCommunicationStatus::Sent, 'channel' => $data['channel'], 'sent_at' => now()]);
        $case->audit('crisis.communication_sent', ['audience' => $communication->audience, 'channel' => $data['channel']]);

        return back()->with('status', __('Aussendung dokumentiert.'));
    }

    // ── BCM (MVP-219), Verknüpfung (MVP-218), Nachbereitung (MVP-221) ────

    public function storeContinuityImpact(StoreCrisisContinuityImpactRequest $request, CrisisCase $case): RedirectResponse {
        Gate::authorize('update', $case);
        $data = $request->validated();

        $case->continuityImpacts()->create([
            'organization_id' => $case->organization_id,
            ...$data,
            'status' => CrisisContinuityImpactStatus::Down,
        ]);

        return back()->with('status', __('Kritischen Prozess erfasst.'));
    }

    public function updateContinuityImpact(UpdateCrisisContinuityImpactRequest $request, CrisisCase $case, \App\Models\Crisis\CrisisContinuityImpact $impact): RedirectResponse {
        Gate::authorize('update', $case);
        abort_unless($impact->crisis_case_id === $case->id, 404);
        $data = $request->validated();
        $impact->update($data);

        return back()->with('status', __('Wiederanlaufstatus aktualisiert.'));
    }

    /** Dialog „Vorgang verknüpfen“ (MVP-1605): Auswahl statt Sqid-Eingabe. */
    public function linkForm(CrisisCase $case): View {
        Gate::authorize('update', $case);

        return view('crisis._link_dialog', ['case' => $case, 'groups' => $this->targets->options()]);
    }

    public function addLink(AddCrisisLinkRequest $request, CrisisCase $case): RedirectResponse {
        Gate::authorize('update', $case);
        $data = $request->validated();

        $target = $this->targets->resolve($data['linkable_type'], $data['linkable_sqid']);
        if ($target === null) {
            return back()->with('error', __('Zielobjekt nicht gefunden.'));
        }

        $case->links()->firstOrCreate([
            'organization_id' => $case->organization_id,
            'linkable_type' => $target->getMorphClass(),
            'linkable_id' => $target->getKey(),
        ], [
            'note' => $data['note'] ?? null,
            'created_by' => (int) Auth::id(),
        ]);
        $case->audit('crisis.linked', ['type' => $data['linkable_type'], 'id' => $target->getKey()]);

        return back()->with('status', __('Vorgang verknüpft — das Fachmodul bleibt führend.'));
    }

    public function storeReview(StoreCrisisReviewRequest $request, CrisisCase $case): RedirectResponse {
        Gate::authorize('update', $case);
        if ($case->status !== CrisisCaseStatus::PostReview && ! $case->status->canTransitionTo(CrisisCaseStatus::PostReview)) {
            return back()->with('error', __('Nachbereitung erst nach der Entwarnung.'));
        }
        if ($case->review()->exists()) {
            return back()->with('error', __('Es existiert bereits eine Nachbereitung.'));
        }

        $data = $request->validated();

        $case->review()->create([
            'organization_id' => $case->organization_id,
            ...$data,
            'reviewed_by' => (int) Auth::id(),
            'reviewed_at' => now(),
        ]);
        $case->update(['status' => CrisisCaseStatus::PostReview]);
        $case->audit('crisis.reviewed', []);

        return back()->with('status', __('Nachbereitung dokumentiert.'));
    }
}
