<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrderRoutineController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Diary;

use App\Enums\Recurrence\RoutineCustomerSelection;
use App\Enums\User\Permission;
use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Http\Requests\Diary\SaveOrderRoutineRequest;
use App\Models\Classification\EntryType;
use App\Models\Customer\Customer;
use App\Models\Platform\{Organization, User};
use App\Models\Procedure\ProcedureTemplate;
use App\Models\Project\RecurrenceRule;
use App\Models\Recurrence\RecurrenceRuleOccurrence;
use App\Services\Recurrence\{RecurrenceGenerator, RoutineCustomerSelector};
use App\Support\Tz;
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\DateHelper;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Routinen (Feature 210, MVP-2048): Wiederholungsregeln ohne Projekt, mit
 * festem Kunden oder einer Kundenauswahl. Die Auswahl wird beim Speichern
 * aus dem übernommen, was der Dialog angeboten hat.
 */
class OrderRoutineController extends Controller {
    use ResolvesCurrentOrganization;

    /** Gespeicherten Filter einer Routine beibehalten, auch wenn er einer anderen Person gehört. */
    private const string KEEP_FILTER = 'keep';

    private const int RUN_LOOKAHEAD_DAYS = 28;

    public function index(RoutineCustomerSelector $selector, RecurrenceGenerator $generator): View {
        Gate::authorize(Permission::OrderRoutinesManage->value);
        $organization = $this->currentOrganization();

        $routines = RecurrenceRule::query()
            ->where('organization_id', $organization->id)
            ->routines()
            ->with(['customer:id,name', 'entryType:id,label', 'assignedUser:id,name', 'procedureTemplate:id,name,name_i18n'])
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        $today = Tz::today($organization);
        $next = [];
        $descriptions = [];
        foreach ($routines as $routine) {
            $next[$routine->id] = $routine->is_active ? $generator->nextOccurrence($routine, $today) : null;
            $descriptions[$routine->id] = $routine->hasCustomerSelection() ? $selector->describe($routine) : null;
        }

        return view('diary.routines.index', [
            'routines' => $routines,
            'next' => $next,
            'descriptions' => $descriptions,
            'canConfigureStack' => Gate::allows(Permission::OrganizationUpdate->value),
        ]);
    }

    public function create(RoutineCustomerSelector $selector): View {
        Gate::authorize(Permission::OrderRoutinesManage->value);

        return view('diary.routines._form_dialog', $this->formData(new RecurrenceRule, $selector));
    }

    public function store(SaveOrderRoutineRequest $request, RoutineCustomerSelector $selector): RedirectResponse {
        Gate::authorize(Permission::OrderRoutinesManage->value);
        $organization = $this->currentOrganization();

        $data = [
            ...$this->ruleAttributes($request),
            ...$this->selectionFromRequest($request, $organization, $selector, null),
            'organization_id' => $organization->id,
            'project_id' => null,
            'created_by' => $this->authUser()->id,
        ];
        RecurrenceRule::create($data);

        return redirect()->route('diary.routines.index')->with('success', __('order_routines.flash.created'));
    }

    public function edit(RecurrenceRule $routine, RoutineCustomerSelector $selector): View {
        Gate::authorize(Permission::OrderRoutinesManage->value);
        $this->assertRoutine($routine);

        return view('diary.routines._form_dialog', $this->formData($routine, $selector));
    }

    public function update(SaveOrderRoutineRequest $request, RecurrenceRule $routine, RoutineCustomerSelector $selector): RedirectResponse {
        Gate::authorize(Permission::OrderRoutinesManage->value);
        $this->assertRoutine($routine);
        $organization = $this->currentOrganization();

        $data = [
            ...$this->ruleAttributes($request),
            ...$this->selectionFromRequest($request, $organization, $selector, $routine),
        ];
        // Vorschläge aus dem Branchenprofil haben keinen Ersteller; wer sie übernimmt, wird es.
        if ($routine->created_by === null) {
            $data['created_by'] = $this->authUser()->id;
        }
        $routine->fill($data);
        // Geänderte Auswahl wirkt ab heute: Termine im schon geplanten Vorlauf
        // werden für neu hinzugekommene Kunden nachgezogen, der Schlüssel je
        // Kunde und Periode verhindert Doppelte.
        if ($routine->hasCustomerSelection() && $routine->isDirty(['customer_selection_kind', 'customer_selection'])) {
            $yesterday = Tz::today($organization)->subDay();
            if ($routine->last_generated_until !== null && CarbonImmutable::parse($routine->last_generated_until)->greaterThan($yesterday)) {
                $routine->fill(['last_generated_until' => $yesterday->toDateString()]);
            }
        }
        $routine->save();

        return redirect()->route('diary.routines.index')->with('success', __('order_routines.flash.updated'));
    }

    public function destroy(RecurrenceRule $routine): RedirectResponse {
        Gate::authorize(Permission::OrderRoutinesManage->value);
        $this->assertRoutine($routine);

        $routine->delete();

        return redirect()->route('diary.routines.index')->with('success', __('order_routines.flash.deleted'));
    }

    /** Wer beim nächsten Termin betroffen ist — vor dem ersten Lauf und bei jeder Änderung. */
    public function preview(Request $request, RecurrenceRule $routine, RoutineCustomerSelector $selector, RecurrenceGenerator $generator): View {
        Gate::authorize(Permission::OrderRoutinesManage->value);
        $this->assertRoutine($routine);
        $organization = $this->currentOrganization();

        $today = Tz::today($organization);
        $requested = $request->query('on');
        $from = is_string($requested) && DateHelper::isValidDate($requested, ['Y-m-d'])
            ? CarbonImmutable::parse($requested, 'UTC')->startOfDay()
            : $today;
        if ($from->lessThan($today)) {
            $from = $today;
        }
        $date = $generator->nextOccurrence($routine, $from);

        $rows = [];
        if ($date !== null && $routine->hasCustomerSelection()) {
            $customers = $selector->customersFor($routine, $date);
            $assignees = $selector->assigneesFor($routine, $customers, $date);
            $periodKey = $generator->periodKeyFor($routine, $date);
            $existing = RecurrenceRuleOccurrence::query()
                ->where('recurrence_rule_id', $routine->id)
                ->where('period_key', $periodKey)
                ->whereIn('customer_id', $customers->pluck('id')->all())
                ->pluck('customer_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
            $names = User::query()->whereIn('id', array_filter($assignees))->pluck('name', 'id');
            foreach ($customers as $customer) {
                $assigneeId = $assignees[(int) $customer->id] ?? null;
                $rows[] = [
                    'customer' => $customer,
                    'assignee' => $assigneeId !== null ? $names->get($assigneeId) : null,
                    'exists' => in_array((int) $customer->id, $existing, true),
                ];
            }
        }

        return view('diary.routines._preview_dialog', [
            'routine' => $routine,
            'date' => $date,
            'period' => $date !== null ? $generator->periodKeyFor($routine, $date) : null,
            'rows' => $rows,
            'description' => $routine->hasCustomerSelection() ? $selector->describe($routine) : null,
        ]);
    }

    public function run(RecurrenceRule $routine, RecurrenceGenerator $generator): RedirectResponse {
        Gate::authorize(Permission::OrderRoutinesManage->value);
        $this->assertRoutine($routine);
        if (! $routine->is_active) {
            return redirect()->route('diary.routines.index')->with('error', __('order_routines.preview.inactive'));
        }

        $routine->refresh();
        $created = $generator->generateForRule($routine, Tz::today($this->currentOrganization()), self::RUN_LOOKAHEAD_DAYS);

        return redirect()->route('diary.routines.index')->with('success', trans_choice('order_routines.flash.run', $created, ['count' => $created]));
    }

    private function assertRoutine(RecurrenceRule $routine): void {
        $this->assertSameOrganization($routine);
        abort_if($routine->project_id !== null, 404);
    }

    /** @return array<string, mixed> */
    private function ruleAttributes(SaveOrderRoutineRequest $request): array {
        $data = $request->safe()->except(['customer_selection_kind', 'selection_filter', 'selection_trait', 'selection_service']);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }

    /**
     * Übernimmt die Kundenauswahl aus der gewählten Option; nur Optionen,
     * die der Dialog dieser Person angeboten hat.
     *
     * @return array{customer_selection_kind: ?RoutineCustomerSelection, customer_selection: ?array<string, mixed>}
     */
    private function selectionFromRequest(SaveOrderRoutineRequest $request, Organization $organization, RoutineCustomerSelector $selector, ?RecurrenceRule $current): array {
        $kind = RoutineCustomerSelection::tryFrom((string) $request->validated('customer_selection_kind'));

        $selection = match ($kind) {
            null => null,
            RoutineCustomerSelection::Filter => $this->filterSelection((string) $request->validated('selection_filter'), $selector, $current),
            RoutineCustomerSelection::DeadlineTrait => $this->traitSelection((string) $request->validated('selection_trait'), $organization, $selector),
            RoutineCustomerSelection::Service => $this->serviceSelection((string) $request->validated('selection_service'), $organization, $selector),
        };

        return ['customer_selection_kind' => $kind, 'customer_selection' => $selection];
    }

    /** @return array<string, mixed> */
    private function filterSelection(string $value, RoutineCustomerSelector $selector, ?RecurrenceRule $current): array {
        if ($value === '') {
            return ['query' => [], 'name' => null];
        }
        if ($value === self::KEEP_FILTER && $current?->customer_selection_kind === RoutineCustomerSelection::Filter) {
            return (array) $current->customer_selection;
        }
        $preset = $selector->filterPresets($this->authUser())->first(static fn ($p): bool => $p->sqid === $value);
        if ($preset === null) {
            throw ValidationException::withMessages(['selection_filter' => __('order_routines.selection.invalid')]);
        }
        $query = (array) $preset->query;

        return [
            'query' => array_filter(['q' => $query['q'] ?? null, 'status' => $query['status'] ?? null], static fn ($v): bool => is_string($v) && $v !== ''),
            'name' => $preset->name,
        ];
    }

    /** @return array<string, mixed> */
    private function traitSelection(string $value, Organization $organization, RoutineCustomerSelector $selector): array {
        $options = array_merge(...array_values($selector->traitOptions($organization)) ?: [[]]);
        if (! isset($options[$value])) {
            throw ValidationException::withMessages(['selection_trait' => __('order_routines.selection.invalid')]);
        }
        [$ruleSet, $trait, $traitValue] = explode(RoutineCustomerSelector::VALUE_SEPARATOR, $value, 3);

        return ['rule_set' => $ruleSet, 'trait' => $trait, 'value' => $traitValue, 'label' => $options[$value]];
    }

    /** @return array<string, mixed> */
    private function serviceSelection(string $value, Organization $organization, RoutineCustomerSelector $selector): array {
        $options = $selector->serviceOptions($organization);
        if (! isset($options[$value])) {
            throw ValidationException::withMessages(['selection_service' => __('order_routines.selection.invalid')]);
        }
        [$entryTypeId, $group] = explode(RoutineCustomerSelector::VALUE_SEPARATOR, $value, 2);

        return ['entry_type_id' => (int) $entryTypeId, 'product_group_code' => $group !== '' ? $group : null, 'label' => $options[$value]];
    }

    /** @return array<string, mixed> */
    private function formData(RecurrenceRule $routine, RoutineCustomerSelector $selector): array {
        $organization = $this->currentOrganization();

        return [
            'routine' => $routine,
            'entryTypes' => EntryType::query()->active()->ordered()->get(['id', 'label']),
            'customers' => Customer::query()->whereNull('archived_at')->orderBy('name')->get(['id', 'name']),
            'users' => User::inCurrentOrganization()->orderBy('name')->get(['id', 'name']),
            'procedureTemplates' => ProcedureTemplate::query()->where('active', true)->orderBy('name')->get(['id', 'name', 'name_i18n']),
            'filterPresets' => $selector->filterPresets($this->authUser()),
            'traitOptions' => $selector->traitOptions($organization),
            'serviceOptions' => $selector->serviceOptions($organization),
            'currentFilter' => $routine->customer_selection_kind === RoutineCustomerSelection::Filter ? $selector->describe($routine) : null,
            'currentTrait' => $routine->customer_selection_kind === RoutineCustomerSelection::DeadlineTrait
                ? implode(RoutineCustomerSelector::VALUE_SEPARATOR, [(string) $routine->selectionValue('rule_set'), (string) $routine->selectionValue('trait'), (string) $routine->selectionValue('value')])
                : null,
            'currentService' => $routine->customer_selection_kind === RoutineCustomerSelection::Service
                ? $routine->selectionValue('entry_type_id') . RoutineCustomerSelector::VALUE_SEPARATOR . ($routine->selectionValue('product_group_code') ?? '')
                : null,
            'keepFilter' => self::KEEP_FILTER,
        ];
    }
}
