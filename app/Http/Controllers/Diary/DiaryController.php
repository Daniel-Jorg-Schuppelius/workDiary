<?php
/*
 * Created on   : Wed Apr 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DiaryController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Http\Controllers\Diary;

use App\Enums\Classification\ClassificationRequirementPhase;
use App\Enums\User\Permission;
use App\Exceptions\ClassificationRequirementException;
use App\Http\Controllers\Concerns\{FiltersDiaryEntries, ResolvesGlobalDateRange};
use App\Http\Controllers\Concerns\SavesCustomFields;
use App\Http\Controllers\Controller;
use App\Http\Requests\Diary\SaveDiaryEntryRequest;
use App\Jobs\Diary\ResolveEntryCoordinates;
use App\Legacy\LegacyBridge;
use App\Models\Classification\{EntryType, Tag};
use App\Models\Customer\Customer;
use App\Models\Diary\{DiaryEntry, OpenIssue, Tour};
use App\Models\Platform\User;
use App\Models\Project\Project;
use App\Services\Archive\ArchiveService;
use App\Services\Classification\ClassificationRequirementValidator;
use App\Services\Diary\FollowUpOrderService;
use App\Services\OpenIssue\OpenIssueService;
use App\Services\Timeline\{DiaryEntryTimelineService, TimelineFilter};
use App\Services\UI\DateRangeContext;
use App\Support\{LookupCache, Sqid, Tz};
use App\Support\SqidEncoder;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{Auth, Gate};
use Illuminate\View\View;

class DiaryController extends Controller {
    use FiltersDiaryEntries, ResolvesGlobalDateRange;

    use SavesCustomFields;

    public function __construct(
        private readonly SqidEncoder $sqids,
        private readonly ClassificationRequirementValidator $requirements,
    ) {}

    public function index(Request $request): View|RedirectResponse {
        // Backward-Compat: alte Bookmarks mit ?from=&to= setzen den globalen
        // Range einmalig auf Custom und leiten dann auf die saubere URL um.
        if ($request->filled('from') || $request->filled('to')) {
            app(DateRangeContext::class)->set(
                DateRangeContext::PRESET_CUSTOM,
                (string) $request->query('from', ''),
                (string) $request->query('to', ''),
            );

            return redirect()->route('diary.index', $request->except(['from', 'to']));
        }

        [$query, $filters] = $this->buildIndexQuery($request);
        $entries = $query->paginate(20)->withQueryString();

        $row = DiaryEntry::query()->selectRaw(
            'COUNT(CASE WHEN is_archived = 0 THEN 1 END) as cnt_all,' .
                'COUNT(CASE WHEN is_archived = 0 AND status = 2 THEN 1 END) as cnt_planned,' .
                // 9–11: Prüfzustände (Feature 198) zählen zu „In Bearbeitung“.
                'COUNT(CASE WHEN is_archived = 0 AND status IN (1,3,4,5,9,10,11) THEN 1 END) as cnt_active,' .
                'COUNT(CASE WHEN is_archived = 0 AND status IN (-1,6,7) THEN 1 END) as cnt_done,' .
                'COUNT(CASE WHEN is_archived = 0 AND status = 8 THEN 1 END) as cnt_cancelled,' .
                'COUNT(CASE WHEN is_archived = 1 THEN 1 END) as cnt_archived'
        )->first()?->getAttributes() ?? [];

        $counts = [
            'all' => (int) ($row['cnt_all'] ?? 0),
            'planned' => (int) ($row['cnt_planned'] ?? 0),
            'active' => (int) ($row['cnt_active'] ?? 0),
            'done' => (int) ($row['cnt_done'] ?? 0),
            'cancelled' => (int) ($row['cnt_cancelled'] ?? 0),
            'archived' => (int) ($row['cnt_archived'] ?? 0),
        ];

        return view('diary.index', [
            'entries' => $entries,
            'counts' => $counts,
            'filters' => $filters,
            'allTags' => $this->allTags(),
            'entryTypes' => EntryType::query()->active()->ordered()->get(),
            'customColumns' => app(\App\Services\Fields\CustomFieldService::class)->listColumnsFor($entries->getCollection(), DiaryEntry::class, (int) Auth::user()?->organization_id),
            // Mehrfachauswahl „Zuständigkeit ändern“ (Feature 202, MVP-1648): aktive Mitglieder als Ziel.
            'assigneeOptions' => User::inCurrentOrganization()->whereNull('deactivated_at')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Baut die gefilterte Query und gibt zusätzlich das normalisierte Filter-Array zurück.
     *
     * @return array{0: Builder<DiaryEntry>, 1: array<string,mixed>}
     */
    private function buildIndexQuery(Request $request): array {
        $query = DiaryEntry::query()
            ->select($this->diaryListColumns())
            ->with(['user:id,name', 'customer:id,name', 'tags:id,name,color,slug'])
            ->orderByDesc('start_at');

        $range = $this->globalDateRange();
        $filters = $this->applyDiaryFilters($query, $request, $range['from']->toDateString(), $range['to']->toDateString());

        return [$query, $filters];
    }

    public function create(Request $request): View {
        /** @var User $auth */
        $auth = Auth::user();
        $canCreateForOthers = $auth->can(Permission::DiaryCreateForOthers->value);

        // Prefills (z. B. aus der Wochenansicht)
        $prefillDate = $this->parsePrefillDate($request->query('date'));
        $prefillUserId = (int) $request->query('user_id', 0);
        if ($prefillUserId > 0 && ! $canCreateForOthers) {
            $prefillUserId = 0;
        }
        $prefillEntryTypeId = (int) $request->query('entry_type_id', 0);

        // Fachliche Prefills (Sqids; fremde/ungültige IDs fallen still auf null).
        $q = static fn(string $key): ?string => is_string($v = $request->query($key)) ? $v : null;
        $prefill = [
            'customerId' => Sqid::decode(Customer::class, $q('customer_id')),
            'projectId' => Sqid::decode(Project::class, $q('project_id')),
            'title' => (string) $q('title'),
            'content' => (string) $q('content'),
            'openIssueSqid' => null,
        ];

        // Folgeauftrag aus offenem Punkt (Feature 139): Kunde/Projekt aus dem
        // Subjekt, Titel/Inhalt aus dem Punkt, Rückverknüpfung über das
        // Hidden-Feld open_issue_id — der Nutzer speichert selbst.
        $openIssueId = Sqid::decode(OpenIssue::class, $q('open_issue'));
        if ($openIssueId !== null) {
            $issue = OpenIssue::query()->with('subject')->findOrFail($openIssueId);
            Gate::authorize('update', $issue);
            $prefill = array_merge($prefill, app(FollowUpOrderService::class)->prefillForOpenIssue($issue), ['openIssueSqid' => $issue->sqid]);
            $prefillDate ??= Tz::now()->format('Y-m-d\TH:i');
        }

        return view('diary._form_dialog', [
            'entry' => null,
            'isEdit' => false,
            'isDialog' => true,
            'allTags' => $this->allTags(),
            'selectedTagIds' => [],
            'recentTagIds' => $this->recentTagIds((int) $auth->id),
            'canCreateForOthers' => $canCreateForOthers,
            'assignableUsers' => $canCreateForOthers ? LookupCache::userDropdown() : collect(),
            'prefillStartAt' => $prefillDate,
            'prefillUserId' => $prefillUserId,
            'prefillEntryTypeId' => $prefillEntryTypeId,
            'prefillCustomerId' => $prefill['customerId'],
            'prefillProjectId' => $prefill['projectId'],
            'prefillTitle' => $prefill['title'],
            'prefillContent' => $prefill['content'],
            'prefillOpenIssueSqid' => $prefill['openIssueSqid'],
            'prefillDueDate' => $prefill['dueDate'] ?? null,
        ] + $this->entryTypeFormData());
    }

    private function parsePrefillDate(?string $value): ?string {
        if (! $value) {
            return null;
        }
        try {
            return CarbonImmutable::parse($value)->format('Y-m-d\TH:i');
        } catch (\Exception) {
            return null;
        }
    }

    public function store(SaveDiaryEntryRequest $request): RedirectResponse {
        $data = $request->validated();
        $custom = $this->validatedCustomFields($request, DiaryEntry::class);
        unset($data['custom'], $data['planned_duration']); // Eingabeform von planned_minutes
        $data['status'] = \App\Enums\Diary\Status::Planned->value;
        // Produktgruppe (Feature 198) hängt als Klassifikation am Auftrag, nicht als Spalte.
        $productGroup = isset($data['product_group']) && is_string($data['product_group']) ? $data['product_group'] : null;
        unset($data['product_group']);
        $tagIds = $this->extractTagIds($request);
        $newTagNames = $this->extractNewTagNames($request);

        /** @var User $auth */
        $auth = Auth::user();

        $owner = $auth;
        $requestedUserId = (int) ($data['user_id'] ?? 0);
        if ($requestedUserId > 0 && $requestedUserId !== $auth->id && $auth->can(Permission::DiaryCreateForOthers->value)) {
            // Mandantengrenze explizit: fremde User-ID darf keinen Eintrag für
            // einen Benutzer einer anderen Organisation anlegen (User trägt
            // keinen globalen OrganizationScope; kanonischer Scope-Helfer).
            $owner = User::forOrganization($auth->organization_id)->findOrFail($requestedUserId);
        }
        unset($data['user_id']);

        // Folgeauftrag (Feature 139): Punkt-ID ist kein Eintragsfeld —
        // Verknüpfung erst nach dem Anlegen, nur mit Bearbeitungsrecht am Punkt.
        $openIssueId = (int) ($data['open_issue_id'] ?? 0);
        unset($data['open_issue_id']);
        $issue = $openIssueId > 0 ? OpenIssue::query()->findOrFail($openIssueId) : null;
        if ($issue !== null) {
            Gate::authorize('update', $issue);
        }

        // Pflichtklassifikationen bei der Anlage (MVP-795): blockierend VOR
        // dem Speichern — ein abgewiesener Auftrag darf gar nicht entstehen.
        $ownerOrganizationId = $owner->organization_id;
        if ($ownerOrganizationId === null) {
            // Org-los heisst fail-closed: ohne Mandant liesse sich keine
            // Pflichtklassifikation ermitteln, die Pruefung liefe ins Leere.
            abort(403);
        }
        $candidate = new DiaryEntry($data);
        $candidate->organization_id = $ownerOrganizationId;
        $values = $this->requirements->valuesFor($candidate);
        if ($productGroup !== null) {
            $values[\App\Enums\Classification\ClassificationDomain::ProductGroup->value] = [$productGroup];
        }
        try {
            $this->requirements->assertSatisfied($candidate, ClassificationRequirementPhase::OnCreate, $values);
        } catch (ClassificationRequirementException $exception) {
            return back()->withErrors(['classification' => $exception->getMessage()])->withInput();
        }

        /** @var DiaryEntry $entry */
        $entry = $owner->diaryEntries()->create($data);
        $entry->syncTagsFromInput($tagIds, $newTagNames);
        $entry->syncCustomFields($custom);
        if ($productGroup !== null) {
            $entry->assignProductGroup($productGroup);
        }

        if ($issue !== null) {
            app(OpenIssueService::class)->linkFollowUp($issue, $entry, $auth);
            app(FollowUpOrderService::class)->copyAttachments($issue, $entry, $auth);
        }
        ResolveEntryCoordinates::queueIfMissing($entry);

        return redirect()->route('diary.show', $entry)->with('success', __('Eintrag gespeichert.'));
    }

    public function show(Request $request, DiaryEntry $diary): View {
        Gate::authorize('view', $diary);

        $diary->load([
            'user:id,name',
            'assignedUser:id,name',
            'tags:id,name,color,slug',
            'comments.user:id,name',
            'attachments.uploader:id,name',
            'journal.actor:id,name',
            'protocols',
            'entryType:id,slug,label',
            'reviewer:id,name',
            'reviewSubmitter:id,name',
            'classifications',
        ]);

        // Datenqualität (Feature 024): rein lesende Hinweise auf fehlende
        // Pflichtklassifikationen — abgeleitet aus den am Auftrag bereits
        // persistierten Werten (Auftragsart, Priorität).
        $dataQualityGaps = app(\App\Services\Classification\DataQualityInspector::class)
            ->diaryEntryGaps($diary);

        // Falls der Eintrag aus einem Legacy-Import stammt, auch die Legacy-Daten laden
        $legacyEntry = LegacyBridge::findDiaryEntryWithAuthor($diary->legacy_id);

        if ($request->boolean('dialog')) {
            return view('diary._show_dialog', compact('diary', 'legacyEntry', 'dataQualityGaps'));
        }

        // Auftrags-Timeline „Verlauf" (MVP-010): serverseitiger Typ-Filter +
        // einfaches „mehr laden" über wachsendes Limit.
        /** @var User $viewer */
        $viewer = Auth::user();
        // Filter (MVP-1596): Typen mehrfach, Zeitraum, Person, „nur kundenrelevant“.
        // `timeline_type` (einzeln) bleibt für alte Links.
        $timelineQuery = $request->validate([
            'timeline_type' => ['nullable', 'string'],
            'timeline_types' => ['nullable', 'array'],
            'timeline_types.*' => ['string'],
            'timeline_from' => ['nullable', 'date'],
            'timeline_to' => ['nullable', 'date'],
            'timeline_actor' => ['nullable', 'string'],
            'timeline_customer' => ['nullable', 'boolean'],
        ]);
        $timelineTypes = array_values(array_intersect(
            array_filter([...($timelineQuery['timeline_types'] ?? []), (string) ($timelineQuery['timeline_type'] ?? '')]),
            DiaryEntryTimelineService::TYPES,
        ));
        $timelineActorId = filled($timelineQuery['timeline_actor'] ?? null)
            ? Sqid::decodeOrNumeric(User::class, (string) $timelineQuery['timeline_actor'])
            : null;
        $timelineFilter = new TimelineFilter(
            from: filled($timelineQuery['timeline_from'] ?? null) ? Tz::parse((string) $timelineQuery['timeline_from']) : null,
            to: filled($timelineQuery['timeline_to'] ?? null) ? Tz::parse((string) $timelineQuery['timeline_to'] . ' 23:59:59') : null,
            actorId: $timelineActorId !== null && $timelineActorId > 0 ? $timelineActorId : null,
            customerOnly: (bool) ($timelineQuery['timeline_customer'] ?? false),
        );
        $timelineLimit = max(1, min(500, (int) $request->query('timeline_limit', 50)));
        $timeline = app(DiaryEntryTimelineService::class)->forDiaryEntry(
            $diary,
            $viewer,
            $timelineTypes !== [] ? $timelineTypes : null,
            $timelineLimit,
            filter: $timelineFilter,
        );

        // Prozeduren (Feature 026): laufende Läufe + vorgeschlagene, noch nicht
        // gestartete Vorlagen.
        $procedureRuns = collect();
        $suggestedProcedures = collect();
        if (Gate::allows(\App\Enums\User\Permission::ProcedureRunView->value)) {
            $procedureRuns = \App\Models\Procedure\ProcedureRun::query()
                ->where('subject_type', $diary->getMorphClass())
                ->where('subject_id', $diary->getKey())
                ->with('templateVersion.template')
                ->orderByDesc('id')
                ->get();

            if (Gate::allows(\App\Enums\User\Permission::ProcedureRunStart->value)) {
                $startedTemplateIds = $procedureRuns
                    ->map(fn($run) => $run->templateVersion?->procedure_template_id)
                    ->filter()
                    ->all();
                $suggestedProcedures = app(\App\Services\Procedure\ProcedureApplicabilityResolver::class)
                    ->suggestFor($diary)
                    ->reject(fn($tpl) => in_array($tpl->id, $startedTemplateIds, true))
                    ->values();
            }
        }

        return view('diary.show', compact('diary', 'legacyEntry', 'dataQualityGaps') + [
            'timelineItems' => $timeline['items'],
            'timelineHasMore' => $timeline['hasMore'],
            'timelineTypes' => $timelineTypes,
            'timelineFilter' => $timelineFilter,
            'timelineActors' => $timeline['actors'] ?? [],
            'timelineQuery' => array_filter([
                'timeline_types' => $timelineTypes,
                'timeline_from' => $timelineQuery['timeline_from'] ?? null,
                'timeline_to' => $timelineQuery['timeline_to'] ?? null,
                'timeline_actor' => $timelineQuery['timeline_actor'] ?? null,
                'timeline_customer' => $timelineFilter->customerOnly ? 1 : null,
            ]),
            'timelineLimit' => $timelineLimit,
            'procedureRuns' => $procedureRuns,
            'suggestedProcedures' => $suggestedProcedures,
        ]);
    }

    public function edit(Request $request, DiaryEntry $diary): View {
        Gate::authorize('update', $diary);

        $diary->load(['tags:id,name,color', 'classifications']);

        /** @var User $auth */
        $auth = Auth::user();
        $canCreateForOthers = $auth->can(Permission::DiaryCreateForOthers->value);

        return view('diary._form_dialog', [
            'entry' => $diary,
            'isEdit' => true,
            'isDialog' => true,
            'allTags' => $this->allTags(),
            'selectedTagIds' => $diary->tags->map(fn(Tag $t) => $t->sqid)->all(),
            'recentTagIds' => $this->recentTagIds((int) $auth->id),
            'canCreateForOthers' => $canCreateForOthers,
            'assignableUsers' => $canCreateForOthers ? LookupCache::userDropdown() : collect(),
            // MVP-1184: Erfahrungswert der Servicedauer aus Ist-Verweildauern (Vorschlag, kein Überschreiben).
            'serviceDurationHint' => app(\App\Services\Diary\Contracts\ServiceDurationSource::class)->suggest($diary->entry_type_id !== null ? (int) $diary->entry_type_id : null, $diary->customer_id !== null ? (int) $diary->customer_id : null),
        ] + $this->entryTypeFormData($diary));
    }

    public function update(SaveDiaryEntryRequest $request, DiaryEntry $diary): RedirectResponse {
        Gate::authorize('update', $diary);

        $data = $request->validated();
        $custom = $this->validatedCustomFields($request, DiaryEntry::class);
        unset($data['user_id'], $data['status'], $data['custom'], $data['planned_duration']); // Eigentümer und Lebenszyklus werden separat gesteuert
        $hasProductGroup = $request->has('product_group');
        $productGroup = isset($data['product_group']) && is_string($data['product_group']) ? $data['product_group'] : null;
        unset($data['product_group']);
        // Neue Eintragsart vor der Vorlage: die Prüfpflicht folgt ihr (Feature 198); in der Prüfung bleibt sie.
        if (array_key_exists('entry_type_id', $data) && (int) $data['entry_type_id'] !== (int) $diary->entry_type_id && ! $diary->status->isReview()) {
            $data['requires_review'] = (bool) EntryType::query()->whereKey($data['entry_type_id'])->value('requires_review');
        }
        $tagIds = $this->extractTagIds($request);
        $newTagNames = $this->extractNewTagNames($request);

        // Qualifikationssperre (MVP-1514) für eine neue Zuweisung, Stichtag ist der geplante Beginn.
        $assignee = $data['assigned_user_id'] ?? null;
        if ($assignee !== null && (int) $assignee !== (int) $diary->assigned_user_id) {
            app(\App\Services\Diary\Contracts\AssignmentQualificationGuard::class)->assertEntryAssignable(
                $diary,
                (int) $assignee,
                ! empty($data['start_at']) ? \Carbon\CarbonImmutable::parse((string) $data['start_at']) : null,
            );
        }

        $diary->update($data);
        $diary->syncTagsFromInput($tagIds, $newTagNames);
        $diary->syncCustomFields($custom);
        if ($hasProductGroup) {
            $diary->assignProductGroup($productGroup);
        }
        // Neue prüfende Person während der Prüfung: die Stufe im Genehmigungs-Eingang folgt ihr (Feature 198).
        if ($diary->wasChanged('reviewer_user_id') && $diary->status === \App\Enums\Diary\Status::InReview) {
            app(\App\Services\Diary\Review\OrderReviewChain::class)->open($diary);
        }
        ResolveEntryCoordinates::queueIfMissing($diary);

        return redirect()->route('diary.show', $diary)->with('success', __('Eintrag aktualisiert.'));
    }

    public function destroy(DiaryEntry $diary): RedirectResponse {
        Gate::authorize('delete', $diary);

        $diary->delete();

        return redirect()->toList('diary.index')->with('success', __('Eintrag gelöscht.'));
    }

    /**
     * Kanonische Tag-Normalisierung (Vollaudit 2026-07, M40) — die frühere
     * Diary-Semantik (Split auf Komma/Semikolon/Zeilenumbruch, Deckel 20)
     * ist jetzt die projektweite in {@see \App\Support\TagInput}.
     *
     * @return array<int>
     */
    private function extractTagIds(Request $request): array {
        return \App\Support\TagInput::ids($request->input('tag_ids', []));
    }

    /** @return array<string> */
    private function extractNewTagNames(Request $request): array {
        return \App\Support\TagInput::names($request->input('new_tags', ''));
    }

    public function archive(DiaryEntry $diary, ArchiveService $service): RedirectResponse {
        Gate::authorize('archive', $diary);

        $service->archiveEntry($diary);

        return redirect()->route('diary.show', $diary)->with('success', __('Eintrag archiviert.'));
    }

    public function restore(DiaryEntry $diary, ArchiveService $service): RedirectResponse {
        Gate::authorize('archive', $diary);

        $service->restoreEntry($diary);

        return redirect()->route('diary.show', $diary)->with('success', __('Eintrag wiederhergestellt.'));
    }

    /** @return Collection<int, Tag> */
    private function allTags(): Collection {
        return LookupCache::tagOptions();
    }

    /**
     * Zuletzt vom Nutzer vergebene Tags (für die Schnellauswahl im Formular).
     * Die Pivot `taggables` hat keine Timestamps, daher wird die Reihenfolge
     * über die jüngsten Diary-Einträge des Nutzers abgeleitet.
     *
     * @return array<string> Opake Tag-Sqids (passend zum Formular-Tag-Picker).
     */
    private function recentTagIds(int $userId, int $limit = 8): array {
        return Tag::query()
            ->select('tags.id')
            ->join('taggables', 'taggables.tag_id', '=', 'tags.id')
            ->join('diary_entries', function ($join): void {
                $join->on('diary_entries.id', '=', 'taggables.taggable_id')
                    ->where('taggables.taggable_type', '=', (new DiaryEntry())->getMorphClass());
            })
            ->where('diary_entries.user_id', $userId)
            ->orderByDesc('diary_entries.id')
            ->pluck('tags.id')
            ->map(fn($id) => (int) $id)
            ->unique()
            ->take($limit)
            ->map(fn(int $id) => $this->sqids->encode(Tag::class, $id))
            ->values()
            ->all();
    }

    /**
     * Vorschläge für die Periode (Feature 198): je verlangter Art die
     * vorige, laufende und nächste Periode.
     *
     * @return list<array{key: string, label: string}>
     */
    private function periodSuggestions(EntryType $type): array {
        $now = Tz::today();
        $rows = [];
        foreach ($type->requiredPeriodKinds() as $kind) {
            $current = \App\Support\Period\PeriodKey::containing($kind, $now);
            foreach ([$current->previous(), $current, $current->next()] as $period) {
                $rows[] = ['key' => $period->key(), 'label' => $period->label()];
            }
        }

        return $rows;
    }

    /**
     * Liefert EntryTypes + Flags-Map + Kunden- & Tour-Optionen für die Formularansicht.
     *
     * @return array{entryTypes: Collection<int, EntryType>, entryTypeFlags: array<string, array<string, mixed>>, customerOptions: Collection<int, Customer>, tourOptions: Collection<int, Tour>, periodSuggestions: array<string, list<array{key: string, label: string}>>, productGroupOptions: \Illuminate\Database\Eloquent\Collection<int, \App\Models\Classification\Classification>, reviewerOptions: Collection<int, mixed>}
     */
    private function entryTypeFormData(?DiaryEntry $entry = null): array {
        /** @var Collection<int, EntryType> $types */
        $types = EntryType::query()->active()->ordered()->get();

        // Edit-Fall: der Ist-Typ bleibt wählbar, auch wenn inzwischen
        // deaktiviert — sonst droht Typverlust beim Speichern bzw. der Server
        // erzwingt Pflichtfelder, die das Formular gar nicht anzeigt.
        if ($entry?->entry_type_id !== null && ! $types->contains('id', $entry->entry_type_id)) {
            $current = EntryType::query()->find($entry->entry_type_id);
            if ($current instanceof EntryType) {
                $current->label .= ' (' . __('inaktiv') . ')';
                $types->push($current);
            }
        }

        $flagsMap = $types->mapWithKeys(fn(EntryType $t) => [$t->sqid => $t->flagsArray()])->all();

        /** @var Collection<int, Customer> $customers */
        // Anschrift und Koordinaten belegen den Einsatzort eines fordernden Typs vor (Pilot 2026-11-03).
        $customers = Customer::query()->orderBy('name')->limit(500)
            ->get(['id', 'name', 'company', 'address_street', 'address_zip', 'address_city', 'country', 'address_lat', 'address_lng']);

        /** @var Collection<int, Tour> $tours */
        $tours = Tour::query()
            ->orderByDesc('tour_date')
            ->limit(100)
            ->get(['id', 'tour_date', 'name']);

        // Periode und Prüfung (Feature 198): Vorschläge je Eintragsart, Produktgruppen, prüfende Personen.
        $periodSuggestions = $types->mapWithKeys(fn (EntryType $t): array => [$t->sqid => $this->periodSuggestions($t)])->all();
        $organizationId = $entry->organization_id ?? \App\Support\OrganizationContext::currentId();
        $productGroups = app(\App\Services\Classification\ClassificationResolver::class)
            ->list($organizationId !== null ? (int) $organizationId : null, \App\Enums\Classification\ClassificationDomain::ProductGroup);
        $reviewNeeded = $types->contains(static fn (EntryType $t): bool => (bool) $t->requires_review);

        return [
            'entryTypes' => $types,
            'entryTypeFlags' => $flagsMap,
            'customerOptions' => $customers,
            'tourOptions' => $tours,
            'periodSuggestions' => $periodSuggestions,
            'productGroupOptions' => $productGroups,
            'reviewerOptions' => $reviewNeeded || $entry?->reviewer_user_id !== null ? LookupCache::userDropdown() : collect(),
        ];
    }
}
