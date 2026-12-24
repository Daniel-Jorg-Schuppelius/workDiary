<?php
/*
 * Created on   : Thu Nov 12 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CustomerDeadlineOverview.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Customer\Deadlines;

use App\Enums\Classification\ClassificationDomain;
use App\Enums\Customer\CustomerDeadlineStatus;
use App\Models\Customer\CustomerDeadline;
use App\Models\Platform\{Organization, User};
use App\Services\Classification\ClassificationResolver;
use App\Services\Delegation\ActsForResolver;
use App\Support\Query\DateRange;
use App\Support\Tz;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Übersicht aller Kundenfristen (Feature 197, MVP-1633): Filter nach
 * Regelsatz, Fristart, zuständiger Person („Meine“ schließt die heute
 * Vertretenen ein), Status und Kunde im Zeitraum der Kopfzeile; Zählkacheln
 * und Bezeichnungen. Liste, Export und Cockpit lesen dieselbe Abfrage.
 *
 * Der Zeitraum gilt für die Fälligkeit; offene Fristen von davor bleiben
 * stehen. „Überfällig“ und „Bald fällig“ zählen ab heute, unabhängig davon.
 *
 * @phpstan-type Filters array{rule_set: string|null, kind: string|null, responsible: string|null, responsible_id: int|null, range: array{0: CarbonImmutable, 1: CarbonImmutable}|null, status: string, customer_id: int|null}
 */
final class CustomerDeadlineOverview {
    /** Statusfilter: offen (offen + verlängert), überfällig, in der Vorwarnzeit, je Status, alle. */
    public const array STATUS_FILTERS = ['open', 'overdue', 'due_soon', 'completed', 'extended', 'waived', 'all'];

    public function __construct(
        private readonly CustomerDeadlineRuleSets $ruleSets,
        private readonly ActsForResolver $actsFor,
        private readonly ClassificationResolver $classifications,
    ) {}

    /**
     * @param  Filters  $filters
     * @return Builder<CustomerDeadline>
     */
    public function query(Organization $organization, User $viewer, array $filters, ?CarbonImmutable $today = null): Builder {
        $today ??= Tz::today();
        $query = CustomerDeadline::query()->where('customer_deadlines.organization_id', $organization->id);

        if ($filters['rule_set'] !== null) {
            $query->where('rule_set', $filters['rule_set']);
        }
        if ($filters['kind'] !== null) {
            // Jahreserklärungen tragen die Steuerart hinter dem Doppelpunkt.
            $query->where(static fn (Builder $q) => $q->where('kind', $filters['kind'])->orWhereLikeEscaped('kind', $filters['kind'] . ':', 'prefix'));
        }
        if ($filters['responsible'] === 'mine') {
            $query->whereIn('responsible_user_id', $this->actsFor->assigneeIds($viewer));
        } elseif ($filters['responsible'] === 'none') {
            $query->whereNull('responsible_user_id');
        } elseif ($filters['responsible_id'] !== null) {
            $query->where('responsible_user_id', $filters['responsible_id']);
        }
        if ($filters['range'] !== null && ! in_array($filters['status'], ['overdue', 'due_soon'], true)) {
            [$from, $to] = $filters['range'];
            $query->where('due_on', '<', DateRange::dayAfter($to))
                ->where(static fn (Builder $q) => $q->where('due_on', '>=', DateRange::day($from))->orWhere(static fn (Builder $open) => $open->open()));
        }
        if ($filters['customer_id'] !== null) {
            $query->where('customer_id', $filters['customer_id']);
        }

        match ($filters['status']) {
            'overdue' => $query->open()->where('due_on', '<', DateRange::day($today)),
            'due_soon' => $this->whereDueSoon($query, $organization, $today),
            'completed' => $query->where('status', CustomerDeadlineStatus::Completed->value),
            'extended' => $query->where('status', CustomerDeadlineStatus::Extended->value),
            'waived' => $query->where('status', CustomerDeadlineStatus::Waived->value),
            'all' => null,
            default => $query->open(),
        };

        return $query;
    }

    /**
     * Zählkacheln: überfällig, in der Vorwarnzeit fällig, offen — innerhalb der
     * übrigen Filter, unabhängig vom Statusfilter.
     *
     * @param  Filters  $filters
     * @return array{overdue: int, due_soon: int, open: int}
     */
    public function counts(Organization $organization, User $viewer, array $filters, ?CarbonImmutable $today = null): array {
        $today ??= Tz::today();
        $count = fn (string $status): int => $this->query($organization, $viewer, ['status' => $status] + $filters, $today)->count();

        return ['overdue' => $count('overdue'), 'due_soon' => $count('due_soon'), 'open' => $count('open')];
    }

    /**
     * Offen und in der Vorwarnzeit des eigenen Regelsatzes fällig (ab heute);
     * eine eigene Vorwarnung der Frist (`lead_days`) geht vor.
     *
     * @param  Builder<CustomerDeadline>  $query
     */
    private function whereDueSoon(Builder $query, Organization $organization, CarbonImmutable $today): void {
        $limits = [];
        foreach (array_keys($this->ruleSets->available($organization)) as $key) {
            $limits[$key] = DateRange::dayAfter($today->addDays($this->ruleSets->warnDays($organization, $key)));
        }
        $fallback = DateRange::dayAfter($today->addDays($this->ruleSets->defaultWarnDays($organization)));
        $leads = [];
        foreach (CustomerDeadline::query()->where('organization_id', $organization->id)->whereNotNull('lead_days')->distinct()->pluck('lead_days') as $days) {
            $leads[(int) $days] = DateRange::dayAfter($today->addDays((int) $days));
        }
        $query->open()
            ->where('due_on', '>=', DateRange::day($today))
            ->where(static function (Builder $outer) use ($limits, $fallback, $leads): void {
                $outer->where(static function (Builder $byRuleSet) use ($limits, $fallback): void {
                    $byRuleSet->whereNull('lead_days')->where(static function (Builder $inner) use ($limits, $fallback): void {
                        foreach ($limits as $key => $limit) {
                            $inner->orWhere(static fn (Builder $q) => $q->where('rule_set', $key)->where('due_on', '<', $limit));
                        }
                        $inner->orWhere(static fn (Builder $q) => $q->whereNotIn('rule_set', array_keys($limits))->where('due_on', '<', $fallback));
                    });
                });
                foreach ($leads as $days => $limit) {
                    $outer->orWhere(static fn (Builder $q) => $q->where('lead_days', $days)->where('due_on', '<', $limit));
                }
            });
    }

    /**
     * Fälligkeitsmonat als Zeitraum für den Sprung in die Übersicht.
     *
     * @return array{from: string, to: string}
     */
    public static function monthOf(CustomerDeadline $deadline): array {
        $due = CarbonImmutable::instance($deadline->due_on);

        return ['from' => $due->startOfMonth()->toDateString(), 'to' => $due->endOfMonth()->toDateString()];
    }

    /**
     * Bezeichnung der Fristart über den Regelsatz; ohne aktives Modul der Schlüssel.
     * Einspruchsfrist mit Steuerart, freie Frist mit ihrem Titel. Nach dem
     * Löschen des Bescheids trägt die Einspruchsfrist ihre Bezeichnung als Titel (MVP-2111).
     */
    public function kindLabel(Organization $organization, CustomerDeadline $deadline): string {
        return match ($deadline->rule_set) {
            CustomerDeadline::RULE_SET_CUSTOM => (string) ($deadline->title ?? __('customer_deadline.kind.custom')),
            CustomerDeadline::RULE_SET_TAX_NOTICE => $deadline->customer_tax_notice_id === null && $deadline->title !== null
                ? $deadline->title
                : (string) __('customer_deadline.kind.objection_of', ['tax' => $this->taxLabel($organization, $deadline->taxNotice?->product_group_code)]),
            default => $this->ruleSets->get($organization, $deadline->rule_set)?->kindLabel($deadline->kind) ?? $deadline->kind,
        };
    }

    /** Titel einer Frist in Listen, Kalender und Arbeitsvorrat: Art und Periode; eine freie Frist nur mit ihrem Titel. */
    public function title(Organization $organization, CustomerDeadline $deadline): string {
        $label = $this->kindLabel($organization, $deadline);

        return $deadline->rule_set === CustomerDeadline::RULE_SET_CUSTOM ? $label : $label . ' · ' . $deadline->period_key->label();
    }

    public function ruleSetLabel(Organization $organization, string $ruleSet): string {
        if (in_array($ruleSet, CustomerDeadline::MANUAL_RULE_SETS, true)) {
            return (string) __('customer_deadline.rule_set.' . $ruleSet);
        }

        return $this->ruleSets->get($organization, $ruleSet)?->label() ?? $ruleSet;
    }

    /**
     * Regelsätze und die Herkunft ohne Regelsatz (Bescheide, eigene Fristen) für den Filter.
     *
     * @return array<string, string>
     */
    public function ruleSetOptions(Organization $organization): array {
        $options = array_map(static fn ($ruleSet): string => $ruleSet->label(), $this->ruleSets->available($organization));
        foreach (CustomerDeadline::MANUAL_RULE_SETS as $key) {
            $options[$key] = $this->ruleSetLabel($organization, $key);
        }

        return $options;
    }

    /** Steuerart eines Bescheids (Code der Produktgruppe) als Bezeichnung; unbekannt der Code. */
    public function taxLabel(Organization $organization, ?string $code): string {
        if ($code === null || $code === '') {
            return '—';
        }

        return $this->classifications->resolveCode((int) $organization->id, ClassificationDomain::ProductGroup, $code)?->displayLabel() ?? $code;
    }
}
