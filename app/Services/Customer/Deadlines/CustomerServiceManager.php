<?php
/*
 * Created on   : Thu Nov 12 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CustomerServiceManager.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Customer\Deadlines;

use App\Enums\Diary\Status;
use App\Enums\Period\PeriodKind;
use App\Models\Classification\EntryType;
use App\Models\Customer\{Customer, CustomerDeadline, CustomerService};
use App\Models\Diary\DiaryEntry;
use App\Models\Platform\{Organization, User};
use App\Models\Scopes\OrganizationScope;
use App\Models\ServicePlan\{CustomerServicePeriodNote, CustomerServiceWaiver};
use App\Services\ServicePlan\Dto\ServiceKey;
use App\Support\OrganizationContext;
use App\Support\Period\PeriodKey;
use Carbon\{CarbonImmutable, CarbonInterface};
use Illuminate\Database\Eloquent\{Builder, Collection};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Leistungsumfang eines Kunden pflegen (Feature 197, MVP-1630): Leistung
 * anlegen, ändern, beenden und löschen. Eine gelebte Leistung wird mit
 * `valid_until` beendet — Leistungsplan (Feature 199) und Fristen vergangener
 * Perioden lesen den Stand von damals. Löschen und der Wechsel der
 * Eintragsart sind für Tippfehler da und nur möglich, solange nichts am
 * Eintrag hängt ({@see usage()}). Nach jeder Änderung rechnet der Jahreslauf
 * die Fristen des Kunden für die eingeschalteten Regelsätze neu.
 */
final class CustomerServiceManager {
    public function __construct(
        private readonly CustomerDeadlineGenerator $generator,
        private readonly CustomerDeadlineRuleSets $ruleSets,
    ) {}

    /**
     * Leistungen des Kunden, die am Tag gelten (Vorgabe: alle, auch beendete).
     *
     * @return Collection<int, CustomerService>
     */
    public function forCustomer(Customer $customer, ?CarbonInterface $activeOn = null): Collection {
        $query = CustomerService::query()->withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $customer->organization_id)
            ->where('customer_id', $customer->id);
        if ($activeOn !== null) {
            $query->validBetween($activeOn, $activeOn);
        }

        return $query->with('entryType:id,slug,label')
            ->orderByRaw('valid_until is not null')
            ->orderBy('entry_type_id')
            ->orderBy('valid_from')
            ->get();
    }

    public function add(
        Customer $customer,
        EntryType $entryType,
        ?string $productGroup,
        bool $mandatory,
        PeriodKind $periodKind,
        CarbonImmutable $validFrom,
        ?CarbonImmutable $validUntil,
        ?string $note,
        User $actor,
    ): CustomerService {
        if ((int) $entryType->organization_id !== (int) $customer->organization_id) {
            throw ValidationException::withMessages(['entry_type_id' => (string) __('validation.exists', ['attribute' => 'entry_type_id'])]);
        }
        if ($validUntil !== null && $validUntil->lessThan($validFrom)) {
            throw ValidationException::withMessages(['valid_until' => (string) __('customer_deadline.error.until_before_from')]);
        }

        $service = CustomerService::query()->create([
            'organization_id' => $customer->organization_id,
            'customer_id' => $customer->id,
            'entry_type_id' => $entryType->id,
            'product_group_code' => $productGroup,
            'is_mandatory' => $mandatory,
            'period_kind' => $periodKind,
            'valid_from' => $validFrom->toDateString(),
            'valid_until' => $validUntil?->toDateString(),
            'note' => $note,
            'created_by' => $actor->id,
        ]);
        $this->resync($customer);

        return $service;
    }

    /** Leistung zum Stichtag beenden (einschließlich). */
    public function end(CustomerService $service, CarbonImmutable $validUntil): CustomerService {
        if ($validUntil->toDateString() < $service->valid_from->toDateString()) {
            throw ValidationException::withMessages(['valid_until' => (string) __('customer_deadline.error.until_before_from')]);
        }
        $service->update(['valid_until' => $validUntil->toDateString()]);
        $this->resyncFor($service);

        return $service->refresh();
    }

    /**
     * Angaben einer Leistung ändern — nur die genannten Schlüssel
     * (`entry_type`, `product_group_code`, `is_mandatory`, `period_kind`,
     * `valid_from`, `valid_until`, `note`). Die Eintragsart wechselt nur,
     * solange nichts am Eintrag hängt.
     *
     * @param  array{entry_type?: EntryType, product_group_code?: ?string, is_mandatory?: bool, period_kind?: PeriodKind, valid_from?: CarbonImmutable, valid_until?: ?CarbonImmutable, note?: ?string}  $changes
     *
     * @throws ValidationException
     */
    public function update(CustomerService $service, array $changes): CustomerService {
        $attributes = [];
        if (isset($changes['entry_type']) && (int) $changes['entry_type']->id !== (int) $service->entry_type_id) {
            if ((int) $changes['entry_type']->organization_id !== (int) $service->organization_id) {
                throw ValidationException::withMessages(['entry_type_id' => (string) __('validation.exists', ['attribute' => 'entry_type_id'])]);
            }
            if ($this->isInUse($service)) {
                throw ValidationException::withMessages(['entry_type_id' => (string) __('customer_deadline.error.entry_type_locked')]);
            }
            $attributes['entry_type_id'] = $changes['entry_type']->id;
        }
        foreach (['product_group_code', 'note'] as $key) {
            if (array_key_exists($key, $changes)) {
                $attributes[$key] = $changes[$key];
            }
        }
        if (isset($changes['is_mandatory'])) {
            $attributes['is_mandatory'] = $changes['is_mandatory'];
        }
        if (isset($changes['period_kind'])) {
            $attributes['period_kind'] = $changes['period_kind'];
        }
        if (isset($changes['valid_from'])) {
            $attributes['valid_from'] = $changes['valid_from']->toDateString();
        }
        if (array_key_exists('valid_until', $changes)) {
            $attributes['valid_until'] = $changes['valid_until']?->toDateString();
        }
        $from = $attributes['valid_from'] ?? $service->valid_from->toDateString();
        $until = array_key_exists('valid_until', $attributes) ? $attributes['valid_until'] : $service->valid_until?->toDateString();
        if ($until !== null && $until < $from) {
            throw ValidationException::withMessages(['valid_until' => (string) __('customer_deadline.error.until_before_from')]);
        }

        $service->update($attributes);
        $this->resyncFor($service);

        return $service->refresh();
    }

    /**
     * Leistung löschen — nur, solange nichts an ihr hängt; sonst bleibt
     * „Beenden“ der Weg.
     *
     * @throws ValidationException
     */
    public function delete(CustomerService $service): void {
        if ($this->isInUse($service)) {
            throw ValidationException::withMessages(['service' => (string) __('customer_deadline.error.service_in_use')]);
        }
        $customer = $service->customer()->withoutGlobalScope(OrganizationScope::class)->first();
        $service->delete();
        if ($customer instanceof Customer) {
            $this->resync($customer);
        }
    }

    public function isInUse(CustomerService $service): bool {
        return array_sum($this->usage($service)) > 0;
    }

    /**
     * Was an der Leistung hängt. Eine Fremdschlüssel-Beziehung gibt es nicht;
     * Leistungsplan und Fristen ordnen über Eintragsart, Produktgruppe,
     * Periodenart und Zeitraum zu — hier dieselbe Zuordnung:
     *
     * - `orders`: nicht stornierte Aufträge des Kunden mit Periode dieser
     *   Periodenart im Gültigkeitszeitraum, deren Eintragsart und Produktgruppe
     *   die Leistung trifft (Zelle des Leistungsplans).
     * - `annotations`: „entfällt“ und „Unterlagen da am“/Bemerkung solcher Zellen.
     * - `deadlines`: Fristen, die der Regelsatz ohne diese Leistung nicht
     *   erwartet und die erledigt oder bearbeitet sind (Status, Handtermin,
     *   Notiz, Auftrag). Unberührte offene Fristen zählen nicht — sie räumt
     *   der Jahreslauf ab.
     *
     * @return array{orders: int, annotations: int, deadlines: int}
     */
    public function usage(CustomerService $service): array {
        $key = new ServiceKey((int) $service->entry_type_id, $service->product_group_code);
        $inScope = static fn (?PeriodKey $period): bool => $period !== null && $period->kind === $service->period_kind && $service->coversPeriod($period);

        $orders = DiaryEntry::query()->withoutGlobalScopes()
            ->where('organization_id', $service->organization_id)
            ->where('customer_id', $service->customer_id)
            ->where('entry_type_id', $service->entry_type_id)
            ->whereNotNull('period_key')
            ->where('status', '!=', Status::Cancelled->value)
            ->with('classifications')
            ->get()
            ->filter(static fn (DiaryEntry $entry): bool => $inScope($entry->period_key) && $key->covers((int) $entry->entry_type_id, $entry->productGroupCode()))
            ->count();

        $annotations = 0;
        foreach ([CustomerServiceWaiver::query(), CustomerServicePeriodNote::query()] as $query) {
            $annotations += $query->withoutGlobalScope(OrganizationScope::class)
                ->where('organization_id', $service->organization_id)
                ->where('customer_id', $service->customer_id)
                ->where('entry_type_id', $service->entry_type_id)
                ->when($key->productGroup === null, static fn (Builder $q) => $q->whereNull('product_group_code'), static fn (Builder $q) => $q->where('product_group_code', $key->productGroup))
                ->get()
                ->filter(static fn (CustomerServiceWaiver|CustomerServicePeriodNote $row): bool => $inScope($row->period_key))
                ->count();
        }

        return ['orders' => $orders, 'annotations' => $annotations, 'deadlines' => $this->touchedDeadlines($service)];
    }

    /** Erledigte oder bearbeitete Fristen, die es ohne die Leistung nicht gäbe. */
    private function touchedDeadlines(CustomerService $service): int {
        $customer = $service->customer()->withoutGlobalScope(OrganizationScope::class)->first();
        $organization = Organization::query()->find($service->organization_id);
        if (! $customer instanceof Customer || ! $organization instanceof Organization) {
            return 0;
        }

        return OrganizationContext::run($organization, function () use ($organization, $customer, $service): int {
            $count = 0;
            foreach ($this->ruleSets->enabled($organization) as $ruleSet) {
                $touched = CustomerDeadline::query()->withoutGlobalScope(OrganizationScope::class)
                    ->where('organization_id', $customer->organization_id)
                    ->where('customer_id', $customer->id)
                    ->where('rule_set', $ruleSet->key())
                    ->get()
                    ->reject(fn (CustomerDeadline $deadline): bool => $this->generator->isUntouched($deadline));
                if ($touched->isEmpty()) {
                    continue;
                }
                $years = array_values(array_unique($touched->map(static fn (CustomerDeadline $deadline): int => $deadline->period_key->year)->all()));
                $with = $this->generator->expectedKeys($customer, $ruleSet, $years);
                // Die Regelsätze lesen den Leistungsumfang aus der Datenbank: Gegenprobe ohne die Zeile, dann zurückrollen.
                DB::beginTransaction();
                try {
                    DB::table($service->getTable())->where('id', $service->id)->delete();
                    $without = $this->generator->expectedKeys($customer, $ruleSet, $years);
                } finally {
                    DB::rollBack();
                }
                $owned = array_diff($with, $without);
                $count += $touched->filter(static fn (CustomerDeadline $deadline): bool => in_array($deadline->kind . '|' . $deadline->period_key->key(), $owned, true))->count();
            }

            return $count;
        });
    }

    private function resyncFor(CustomerService $service): void {
        $customer = $service->customer()->withoutGlobalScope(OrganizationScope::class)->first();
        if ($customer instanceof Customer) {
            $this->resync($customer);
        }
    }

    private function resync(Customer $customer): void {
        $organization = Organization::query()->find($customer->organization_id);
        if (! $organization instanceof Organization) {
            return;
        }
        OrganizationContext::run($organization, function () use ($organization, $customer): void {
            foreach ($this->ruleSets->enabled($organization) as $ruleSet) {
                $this->generator->syncCustomer($customer, $ruleSet);
            }
        });
    }
}
