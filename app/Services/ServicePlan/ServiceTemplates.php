<?php
/*
 * Created on   : Thu Nov 12 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ServiceTemplates.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\ServicePlan;

use App\Enums\Classification\ClassificationDomain;
use App\Enums\Period\PeriodKind;
use App\Models\Classification\EntryType;
use App\Models\Customer\{Customer, CustomerService};
use App\Models\Platform\{Organization, User};
use App\Models\Scopes\OrganizationScope;
use App\Models\ServicePlan\ServiceTemplate;
use App\Services\Classification\ClassificationResolver;
use App\Services\Customer\Deadlines\CustomerServiceManager;
use App\Services\ServicePlan\Dto\ServiceKey;
use App\Support\Period\PeriodKey;
use App\Support\Sqid;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Leistungsvorlagen (Feature 199, MVP-1674): aus dem Branchenprofil
 * installieren (ergänzt nur Fehlendes, Bestand bleibt), je Organisation
 * pflegen (anlegen, ändern, abschalten, löschen) und beim Anlegen eines
 * Kunden als Leistungsumfang übernehmen (nur fehlende Leistungen). Je
 * Leistung (Eintragsart + Produktgruppe) gibt es höchstens eine Vorlage; das
 * Profil legt auch eine abgeschaltete oder umbenannte nicht neu an.
 */
final class ServiceTemplates {
    public function __construct(
        private readonly ServicePlanCatalog $catalog,
        private readonly CustomerServiceManager $services,
        private readonly ClassificationResolver $classifications,
    ) {}

    /**
     * Profilzeilen `service_catalog` installieren: Leistung = Eintragsart (Slug)
     * + Produktgruppe (Code), Periodenart, Vorgabe Pflicht/Wahl, Bezeichnung
     * und Übersetzungen. Fehlt die Eintragsart oder Produktgruppe, oder gibt
     * es die Vorlage schon, zählt die Zeile als übersprungen.
     *
     * @param  array<int|string, mixed>  $rows
     * @return array{created: int, skipped: int}
     */
    public function install(Organization $organization, array $rows, ?User $actor): array {
        $created = 0;
        $skipped = 0;
        $sort = (int) ServiceTemplate::query()->withoutGlobalScope(OrganizationScope::class)->where('organization_id', $organization->id)->max('sort');
        foreach ($rows as $row) {
            $slug = is_array($row) && is_string($row['entry_type'] ?? null) ? $row['entry_type'] : '';
            $kind = is_array($row) && is_string($row['period_kind'] ?? null) ? PeriodKind::tryFrom($row['period_kind']) : null;
            $label = is_array($row) && is_string($row['label'] ?? null) ? trim($row['label']) : '';
            $group = is_array($row) && is_string($row['product_group'] ?? null) && $row['product_group'] !== '' ? $row['product_group'] : null;
            $type = $slug !== '' ? EntryType::query()->withoutGlobalScopes()->where('organization_id', $organization->id)->where('slug', $slug)->first() : null;
            if (! $type instanceof EntryType || $kind === null || $label === ''
                || ($group !== null && $this->classifications->resolveCode((int) $organization->id, ClassificationDomain::ProductGroup, $group) === null)) {
                $skipped++;

                continue;
            }
            $exists = ServiceTemplate::query()->withoutGlobalScope(OrganizationScope::class)
                ->where('organization_id', $organization->id)
                ->where('entry_type_id', $type->id)
                ->when($group === null, static fn ($q) => $q->whereNull('product_group_code'), static fn ($q) => $q->where('product_group_code', $group))
                ->exists();
            if ($exists) {
                $skipped++;

                continue;
            }
            $sort += 10;
            ServiceTemplate::query()->create([
                'organization_id' => $organization->id,
                'entry_type_id' => $type->id,
                'product_group_code' => $group,
                'period_kind' => $kind,
                'is_mandatory' => (bool) ($row['mandatory'] ?? true),
                'label' => mb_substr($label, 0, 150),
                'label_i18n' => ServiceTemplate::cleanTranslations($row['label_i18n'] ?? null),
                'sort' => $sort,
                'created_by' => $actor?->id,
            ]);
            $created++;
        }

        return ['created' => $created, 'skipped' => $skipped];
    }

    /**
     * Vorlage von Hand anlegen. `sort` leer hängt sie ans Ende.
     *
     * @param  array{entry_type: EntryType, product_group_code: ?string, period_kind: PeriodKind, is_mandatory: bool, label: string, label_i18n?: mixed, sort?: ?int, is_active?: bool}  $data
     *
     * @throws ValidationException
     */
    public function create(Organization $organization, array $data, User $actor): ServiceTemplate {
        $group = $data['product_group_code'];
        $this->assertService($organization, $data['entry_type'], $group, null);
        $sort = $data['sort'] ?? null;

        return ServiceTemplate::query()->create([
            'organization_id' => $organization->id,
            'entry_type_id' => $data['entry_type']->id,
            'product_group_code' => $group,
            'period_kind' => $data['period_kind'],
            'is_mandatory' => $data['is_mandatory'],
            'label' => $data['label'],
            'label_i18n' => ServiceTemplate::cleanTranslations($data['label_i18n'] ?? null),
            'sort' => $sort ?? 10 + (int) ServiceTemplate::query()->withoutGlobalScope(OrganizationScope::class)->where('organization_id', $organization->id)->max('sort'),
            'is_active' => $data['is_active'] ?? true,
            'created_by' => $actor->id,
        ]);
    }

    /**
     * Vorlage ändern; nur genannte Schlüssel (`entry_type`, `product_group_code`,
     * `period_kind`, `is_mandatory`, `label`, `label_i18n`, `sort`, `is_active`).
     * Die Leistung selbst (Eintragsart, Produktgruppe) steht fest, sobald
     * Kunden sie im Leistungsumfang führen: die Vorlage ist ihr Name im Plan.
     *
     * @param  array<string, mixed>  $changes
     *
     * @throws ValidationException
     */
    public function update(ServiceTemplate $template, array $changes): ServiceTemplate {
        $type = ($changes['entry_type'] ?? null) instanceof EntryType ? $changes['entry_type'] : null;
        $typeId = $type !== null ? (int) $type->id : (int) $template->entry_type_id;
        $group = array_key_exists('product_group_code', $changes) ? $changes['product_group_code'] : $template->product_group_code;
        if ($typeId !== (int) $template->entry_type_id || $group !== $template->product_group_code) {
            if ($this->usage($template) > 0) {
                throw ValidationException::withMessages(['entry_type_id' => __('service_plan.templates.error.service_locked')]);
            }
            $organization = Organization::query()->findOrFail($template->organization_id);
            $this->assertService($organization, $type ?? $template->entryType()->withoutGlobalScopes()->firstOrFail(), $group, (int) $template->id);
            $template->entry_type_id = $typeId;
            $template->product_group_code = $group;
        }
        $template->fill(array_intersect_key($changes, array_flip(['period_kind', 'is_mandatory', 'label', 'sort', 'is_active'])));
        if (array_key_exists('label_i18n', $changes)) {
            $template->label_i18n = ServiceTemplate::cleanTranslations($changes['label_i18n']);
        }
        $template->save();

        return $template;
    }

    /**
     * Vorlage löschen — nur, solange kein Kunde ihre Leistung im
     * Leistungsumfang führt; sonst abschalten.
     *
     * @throws ValidationException
     */
    public function delete(ServiceTemplate $template): void {
        if ($this->usage($template) > 0) {
            throw ValidationException::withMessages(['template' => __('service_plan.templates.error.in_use')]);
        }
        $template->delete();
    }

    /**
     * Einträge im Leistungsumfang (auch beendete), die diese Leistung führen.
     * `customer_services` kennt keine Vorlage; die Zuordnung ist Eintragsart +
     * Produktgruppe, wie im Leistungsplan.
     */
    public function usage(ServiceTemplate $template): int {
        return $this->usageByTemplate(new Collection([$template]))[(int) $template->id] ?? 0;
    }

    /**
     * @param  Collection<int, ServiceTemplate>  $templates  einer Organisation
     * @return array<int, int> Vorlagen-ID → Einträge im Leistungsumfang
     */
    public function usageByTemplate(Collection $templates): array {
        $first = $templates->first();
        if (! $first instanceof ServiceTemplate) {
            return [];
        }
        $counts = [];
        $rows = CustomerService::query()->withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $first->organization_id)
            ->whereIn('entry_type_id', $templates->pluck('entry_type_id')->unique()->all())
            ->toBase()
            ->selectRaw('entry_type_id, product_group_code, count(*) as total')
            ->groupBy('entry_type_id', 'product_group_code')
            ->get();
        foreach ($rows as $row) {
            $counts[(new ServiceKey((int) $row->entry_type_id, $row->product_group_code))->key()] = (int) $row->total;
        }
        $usage = [];
        foreach ($templates as $template) {
            $usage[(int) $template->id] = $counts[$template->serviceKey()->key()] ?? 0;
        }

        return $usage;
    }

    /** Eintragsart der Organisation, bekannte Produktgruppe und noch keine andere Vorlage dieser Leistung. */
    private function assertService(Organization $organization, EntryType $type, ?string $group, ?int $exceptId): void {
        if ((int) $type->organization_id !== (int) $organization->id) {
            throw ValidationException::withMessages(['entry_type_id' => __('validation.exists', ['attribute' => __('service_plan.templates.field.entry_type')])]);
        }
        if ($group !== null && $this->classifications->resolveCode((int) $organization->id, ClassificationDomain::ProductGroup, $group) === null) {
            throw ValidationException::withMessages(['product_group_code' => __('validation.exists', ['attribute' => __('service_plan.templates.field.product_group')])]);
        }
        $taken = ServiceTemplate::query()->withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $organization->id)
            ->where('entry_type_id', $type->id)
            ->when($group === null, static fn ($q) => $q->whereNull('product_group_code'), static fn ($q) => $q->where('product_group_code', $group))
            ->when($exceptId !== null, static fn ($q) => $q->whereKeyNot($exceptId))
            ->exists();
        if ($taken) {
            throw ValidationException::withMessages(['entry_type_id' => __('service_plan.templates.error.duplicate')]);
        }
    }

    /**
     * Aktive Vorlagen mit aktiver Eintragsart — Angebot im Dialog „Kunde anlegen“.
     *
     * @return Collection<int, ServiceTemplate>
     */
    public function offered(int $organizationId): Collection {
        return $this->catalog->templates($organizationId)
            ->filter(static fn (ServiceTemplate $template): bool => $template->is_active && (bool) ($template->entryType->is_active ?? false))
            ->values();
    }

    /**
     * Gewählte Vorlagen als Leistungsumfang des Kunden übernehmen, ab Beginn
     * der laufenden Periode der Vorlage; vorhandene Leistungen bleiben.
     *
     * @param  list<string>  $templateSqids
     * @return int Anzahl neu angelegter Leistungen
     */
    public function applyToCustomer(Customer $customer, array $templateSqids, User $actor, ?CarbonImmutable $today = null): int {
        $ids = array_values(array_filter(array_map(static fn (string $sqid): ?int => Sqid::decode(ServiceTemplate::class, $sqid), $templateSqids)));
        if ($ids === []) {
            return 0;
        }
        $today ??= CarbonImmutable::today();
        $added = 0;
        $templates = ServiceTemplate::query()->withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $customer->organization_id)
            ->whereIn('id', $ids)
            ->where('is_active', true)
            ->with('entryType')
            ->get();
        $existing = $this->services->forCustomer($customer, $today);
        foreach ($templates as $template) {
            $key = $template->serviceKey();
            $present = $existing->contains(static fn (CustomerService $service): bool => (int) $service->entry_type_id === $key->entryTypeId && $service->product_group_code === $key->productGroup);
            if ($present || ! $template->entryType instanceof EntryType) {
                continue;
            }
            $from = PeriodKey::containing($template->period_kind, $today)->start();
            $this->services->add($customer, $template->entryType, $key->productGroup, $template->is_mandatory, $template->period_kind, $from, null, null, $actor);
            $added++;
        }

        return $added;
    }
}
