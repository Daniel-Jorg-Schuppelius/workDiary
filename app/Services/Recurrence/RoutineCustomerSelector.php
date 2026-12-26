<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RoutineCustomerSelector.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Recurrence;

use App\Enums\Fields\FieldType;
use App\Enums\Recurrence\RoutineCustomerSelection;
use App\Models\Customer\{Customer, CustomerDeadlineProfile, CustomerService};
use App\Models\Platform\{Organization, User, UserFilterPreset};
use App\Models\Project\RecurrenceRule;
use App\Models\ServicePlan\ServiceTemplate;
use App\Services\Customer\Deadlines\CustomerDeadlineRuleSets;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Kundenauswahl einer Routine (Feature 210, MVP-2048): wer zu einem Termin
 * einen Auftrag bekommt und wer ihn bearbeitet. Archivierte Kunden fallen
 * immer heraus; zuständig ist die Person aus dem am Tag gültigen
 * Fristenprofil des Kunden, sonst die an der Regel genannte.
 */
final class RoutineCustomerSelector {
    /** Scope der Filtervorlagen der Kundenliste ({@see UserFilterPreset}). */
    public const string FILTER_SCOPE = 'customers.index';

    /** Trenner der Optionswerte im Dialog (`regelsatz|merkmal|wert`, `eintragsart|produktgruppe`). */
    public const string VALUE_SEPARATOR = '|';

    public function __construct(private readonly CustomerDeadlineRuleSets $ruleSets) {}

    /**
     * Kunden der Auswahl am Tag, nach Name.
     *
     * @return Collection<int, Customer>
     */
    public function customersFor(RecurrenceRule $rule, CarbonInterface $day): Collection {
        $query = Customer::query()
            ->where('customers.organization_id', $rule->organization_id)
            ->whereNull('customers.archived_at');

        match ($rule->customer_selection_kind) {
            RoutineCustomerSelection::Filter => $this->applyFilter($query, $rule),
            RoutineCustomerSelection::DeadlineTrait => $query->whereKey($this->traitCustomerIds($rule, $day)),
            RoutineCustomerSelection::Service => $this->applyService($query, $rule, $day),
            null => $query->whereRaw('1 = 0'),
        };

        return $query->orderBy('customers.name')->orderBy('customers.id')->get(['customers.id', 'customers.organization_id', 'customers.name']);
    }

    /**
     * Zuständige Person je Kunde: Fristenprofil am Tag (bei Merkmalsauswahl
     * zuerst der Regelsatz der Auswahl), sonst die Person der Regel, sonst
     * niemand — der Auftrag liegt dann im Stapel „Zu vergeben“.
     *
     * @param  Collection<int, Customer>  $customers
     * @return array<int, int|null> Kunden-ID → Personen-ID
     */
    public function assigneesFor(RecurrenceRule $rule, Collection $customers, CarbonInterface $day): array {
        $ids = $customers->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
        if ($ids === []) {
            return [];
        }
        $preferredRuleSet = $rule->customer_selection_kind === RoutineCustomerSelection::DeadlineTrait ? (string) $rule->selectionValue('rule_set') : null;
        $profiles = CustomerDeadlineProfile::query()
            ->where('organization_id', $rule->organization_id)
            ->whereIn('customer_id', $ids)
            ->whereNotNull('responsible_user_id')
            ->validOn($day)
            ->orderByDesc('valid_from')
            ->orderByDesc('id')
            ->get(['id', 'customer_id', 'rule_set', 'responsible_user_id']);
        $active = User::query()
            ->where('organization_id', $rule->organization_id)
            ->whereNull('deactivated_at')
            ->whereIn('id', $profiles->pluck('responsible_user_id')->push($rule->assigned_user_id)->filter()->unique()->all())
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        $fallback = $rule->assigned_user_id !== null && in_array((int) $rule->assigned_user_id, $active, true) ? (int) $rule->assigned_user_id : null;
        $out = [];
        foreach ($ids as $customerId) {
            $own = $profiles->where('customer_id', $customerId)
                ->filter(static fn (CustomerDeadlineProfile $profile): bool => in_array((int) $profile->responsible_user_id, $active, true))
                ->sortBy(static fn (CustomerDeadlineProfile $profile): int => $profile->rule_set === $preferredRuleSet ? 0 : 1)
                ->first();
            $out[$customerId] = $own instanceof CustomerDeadlineProfile ? (int) $own->responsible_user_id : $fallback;
        }

        return $out;
    }

    /**
     * Wählbare Merkmale der eingeschalteten Regelsätze: Ja/Nein-Merkmale und
     * Merkmale mit fester Auswahl, je Wert eine Option.
     *
     * @return array<string, array<string, string>> Regelsatz-Bezeichnung → Optionswert → Bezeichnung
     */
    public function traitOptions(Organization $organization): array {
        $out = [];
        foreach ($this->ruleSets->enabled($organization) as $key => $ruleSet) {
            $options = [];
            foreach ($ruleSet->traitSchema()->all() as $field) {
                if ($field->type === FieldType::Boolean) {
                    $options[$key . self::VALUE_SEPARATOR . $field->key . self::VALUE_SEPARATOR . '1'] = $field->label . ': ' . __('order_routines.selection.yes');

                    continue;
                }
                foreach ($field->options as $option) {
                    $options[$key . self::VALUE_SEPARATOR . $field->key . self::VALUE_SEPARATOR . $option] = $field->label . ': ' . $field->optionLabel((string) $option);
                }
            }
            if ($options !== []) {
                $out[$ruleSet->label()] = $options;
            }
        }

        return $out;
    }

    /**
     * Wählbare Leistungen: Vorlagen der Organisation und Leistungen, die
     * Kunden schon im Umfang haben.
     *
     * @return array<string, string> Optionswert → Bezeichnung
     */
    public function serviceOptions(Organization $organization): array {
        $out = [];
        foreach (ServiceTemplate::query()->where('organization_id', $organization->id)->where('is_active', true)->with('entryType:id,label')->orderBy('sort')->orderBy('label')->get() as $template) {
            $out[$template->entry_type_id . self::VALUE_SEPARATOR . ($template->product_group_code ?? '')] = $template->displayLabel();
        }
        $used = CustomerService::query()
            ->where('customer_services.organization_id', $organization->id)
            ->join('entry_types', 'entry_types.id', '=', 'customer_services.entry_type_id')
            ->select(['customer_services.entry_type_id', 'customer_services.product_group_code', 'entry_types.label'])
            ->distinct()
            ->get();
        foreach ($used as $row) {
            $value = $row->entry_type_id . self::VALUE_SEPARATOR . ($row->product_group_code ?? '');
            $out[$value] ??= trim((string) $row->getAttribute('label') . ($row->product_group_code !== null ? ' · ' . $row->product_group_code : ''));
        }
        asort($out, SORT_NATURAL | SORT_FLAG_CASE);

        return $out;
    }

    /**
     * Gespeicherte Filter der Kundenliste der Person.
     *
     * @return Collection<int, UserFilterPreset>
     */
    public function filterPresets(User $user): Collection {
        return $user->filterPresets()->where('scope', self::FILTER_SCOPE)->orderBy('sort_order')->orderBy('name')->get(['id', 'user_id', 'name', 'query']);
    }

    /** Kurzbeschreibung der Auswahl für Liste und Vorschau. */
    public function describe(RecurrenceRule $rule): string {
        return match ($rule->customer_selection_kind) {
            RoutineCustomerSelection::Filter => __('order_routines.selection.describe.filter', ['name' => (string) ($rule->selectionValue('name') ?? __('order_routines.selection.filter_all'))]),
            RoutineCustomerSelection::DeadlineTrait => __('order_routines.selection.describe.trait', ['label' => (string) ($rule->selectionValue('label') ?? $rule->selectionValue('trait') ?? '—')]),
            RoutineCustomerSelection::Service => __('order_routines.selection.describe.service', ['label' => (string) ($rule->selectionValue('label') ?? '—')]),
            null => (string) __('order_routines.selection.none'),
        };
    }

    /** @param Builder<Customer> $query */
    private function applyFilter(Builder $query, RecurrenceRule $rule): void {
        $filter = $rule->selectionValue('query');
        $filter = is_array($filter) ? $filter : [];
        $query->search(is_string($filter['q'] ?? null) ? $filter['q'] : null);
        if (($filter['status'] ?? null) === 'archived') {
            // Archivierte Kunden bekommen nie einen Auftrag aus einer Routine.
            $query->whereRaw('1 = 0');
        } elseif (($filter['status'] ?? null) === 'billable_pending') {
            $query->withUnexportedBillable();
        }
    }

    /** @param Builder<Customer> $query */
    private function applyService(Builder $query, RecurrenceRule $rule, CarbonInterface $day): void {
        $entryTypeId = (int) $rule->selectionValue('entry_type_id');
        $group = $rule->selectionValue('product_group_code');
        $group = is_string($group) && $group !== '' ? $group : null;
        $query->whereIn('customers.id', CustomerService::query()
            ->select('customer_id')
            ->where('organization_id', $rule->organization_id)
            ->where('entry_type_id', $entryTypeId)
            ->when($group !== null, static fn (Builder $q) => $q->where('product_group_code', $group), static fn (Builder $q) => $q->whereNull('product_group_code'))
            ->validBetween($day, $day));
    }

    /** @return list<int> */
    private function traitCustomerIds(RecurrenceRule $rule, CarbonInterface $day): array {
        $ruleSet = (string) $rule->selectionValue('rule_set');
        $trait = (string) $rule->selectionValue('trait');
        $expected = (string) ($rule->selectionValue('value') ?? '');
        if ($ruleSet === '' || $trait === '') {
            return [];
        }

        $ids = [];
        CustomerDeadlineProfile::query()
            ->where('organization_id', $rule->organization_id)
            ->where('rule_set', $ruleSet)
            ->validOn($day)
            ->orderBy('id')
            ->chunkById(200, function (Collection $profiles) use ($trait, $expected, &$ids): void {
                /** @var CustomerDeadlineProfile $profile */
                foreach ($profiles as $profile) {
                    if (self::matches($profile->traitValues()->get($trait), $expected)) {
                        $ids[(int) $profile->customer_id] = (int) $profile->customer_id;
                    }
                }
            });

        return array_values($ids);
    }

    /** Ja/Nein-Merkmale gelten bei Wert `1` als gesetzt, Mehrfachauswahl, wenn sie den Wert enthält. */
    private static function matches(mixed $actual, string $expected): bool {
        if (is_bool($actual)) {
            return $actual === in_array($expected, ['1', 'true'], true);
        }
        if (is_array($actual)) {
            return in_array($expected, array_map(static fn (mixed $value): string => is_scalar($value) ? (string) $value : '', $actual), true);
        }

        return is_scalar($actual) && (string) $actual === $expected;
    }
}
