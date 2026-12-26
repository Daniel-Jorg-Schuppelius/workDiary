<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CustomerManualDeadlineService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Customer\Deadlines;

use App\Enums\Classification\{ClassificationDomain, ClassificationRequirementPhase};
use App\Enums\Customer\CustomerDeadlineStatus;
use App\Enums\Diary\{Mode, Status};
use App\Enums\Period\PeriodKind;
use App\Exceptions\ClassificationRequirementException;
use App\Models\Customer\{Customer, CustomerDeadline, CustomerTaxNotice};
use App\Models\Diary\DiaryEntry;
use App\Models\Platform\{Organization, User};
use App\Models\Scopes\OrganizationScope;
use App\Services\Calendar\Filing\{FilingDeadlineCalculator, ObjectionDeadline};
use App\Services\Classification\ClassificationRequirementValidator;
use App\Services\Customer\Deadlines\RuleSets\TaxAdvisoryDeadlineRuleSet;
use App\Support\{Formats, Tz};
use App\Support\Period\PeriodKey;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Fristen ohne Regelsatz (Feature 197, MVP-2070): die Einspruchsfrist eines
 * erfassten Bescheids und die frei angelegte Kundenfrist. Beide stehen im
 * Register `customer_deadlines` mit festem Termin; Kalender, Arbeitsvorrat,
 * Fristscan und Frühwarnung lesen sie dort. Schritte danach (erledigt,
 * verlängert, entfällt) laufen wie bei jeder Frist über
 * {@see CustomerDeadlineService}. Einen Bescheid bearbeiten und löschen
 * (MVP-2111) gehört hierher, weil sich die Frist aus ihm errechnet.
 */
final class CustomerManualDeadlineService {
    public function __construct(
        private readonly FilingDeadlineCalculator $calculator,
        private readonly TaxAdvisoryDeadlineRuleSet $taxAdvisory,
        private readonly CustomerDeadlineProfileService $profiles,
        private readonly CustomerDeadlineRuleSets $ruleSets,
        private readonly ClassificationRequirementValidator $requirements,
        private readonly CustomerDeadlineOverview $overview,
        private readonly CustomerDeadlineService $deadlines,
    ) {}

    /** Rechenweg eines erfassten Bescheids mit der beim Erfassen festgehaltenen Region. */
    public function objection(CustomerTaxNotice $notice): ObjectionDeadline {
        return $this->calculator->objection($notice->holiday_region, CarbonImmutable::instance($notice->posted_on));
    }

    /** Rechenweg in einer Zeile: „Aufgabe 27.11.2025 · Bekanntgabe 01.12.2025 (Viertagesregel) · Ende 02.01.2026 statt 01.01.2026 wegen Neujahr“. */
    public function explain(ObjectionDeadline $objection): string {
        $date = static fn (CarbonImmutable $day): string => $day->format(Formats::date());
        $step = static function (CarbonImmutable $day, CarbonImmutable $base, array $shift) use ($date): string {
            if ($shift === []) {
                return $date($day);
            }
            $reasons = array_map(static fn (string $reason): string => $reason === ObjectionDeadline::WEEKEND ? (string) __('customer_deadline.notice.explain.weekend') : $reason, $shift);

            return (string) __('customer_deadline.notice.explain.shifted', ['date' => $date($day), 'base' => $date($base), 'reasons' => implode(', ', $reasons)]);
        };

        return implode(' · ', [
            (string) __('customer_deadline.notice.explain.posted', ['date' => $date($objection->postedOn)]),
            (string) __('customer_deadline.notice.explain.notified', ['date' => $step($objection->notifiedOn, $objection->notifiedBase, $objection->notifiedShift), 'rule' => __('customer_deadline.notice.explain.rule_' . $objection->fictionDays)]),
            (string) __('customer_deadline.notice.explain.due', ['date' => $step($objection->dueOn, $objection->dueBase, $objection->dueShift)]),
        ]);
    }

    /**
     * Bescheid erfassen: Bescheid, Einspruchsfrist und — mit `$reviewAssignee` —
     * ein Prüfauftrag am Kunden für diese Person. Der Prüfauftrag ist fällig,
     * wenn die Vorwarnung der Frist beginnt, frühestens heute.
     */
    public function recordTaxNotice(
        Customer $customer,
        string $productGroupCode,
        PeriodKey $period,
        CarbonImmutable $issuedOn,
        CarbonImmutable $postedOn,
        ?string $note,
        ?User $responsible,
        ?User $reviewAssignee,
        User $actor,
        ?int $documentId = null,
    ): CustomerTaxNotice {
        [$region, $assumed] = $this->taxAdvisory->holidayRegion($customer, $this->profiles->current($customer, TaxAdvisoryDeadlineRuleSet::KEY)?->traitValues());
        $objection = $this->calculator->objection($region, $postedOn);
        $order = $reviewAssignee !== null ? $this->reviewOrder($customer, $productGroupCode, $period, $objection, $reviewAssignee, $actor) : null;

        return DB::transaction(function () use ($customer, $productGroupCode, $period, $issuedOn, $objection, $region, $assumed, $note, $documentId, $responsible, $order, $actor): CustomerTaxNotice {
            $notice = CustomerTaxNotice::query()->create([
                'organization_id' => $customer->organization_id,
                'customer_id' => $customer->id,
                'product_group_code' => $productGroupCode,
                'period_key' => $period,
                'issued_on' => $issuedOn->toDateString(),
                'posted_on' => $objection->postedOn->toDateString(),
                'notified_on' => $objection->notifiedOn->toDateString(),
                'holiday_region' => $region,
                'is_region_assumed' => $assumed,
                'note' => $note,
                'document_id' => $documentId,
                'created_by' => $actor->id,
            ]);

            $deadline = CustomerDeadline::query()->create([
                'organization_id' => $customer->organization_id,
                'customer_id' => $customer->id,
                'customer_tax_notice_id' => $notice->id,
                'rule_set' => CustomerDeadline::RULE_SET_TAX_NOTICE,
                'kind' => CustomerDeadline::KIND_OBJECTION . ':' . $notice->id,
                'period_key' => $period,
                'due_on' => $objection->dueOn->toDateString(),
                'original_due_on' => $objection->dueOn->toDateString(),
                'status' => CustomerDeadlineStatus::Open,
                'is_due_fixed' => true,
                'responsible_user_id' => $responsible?->id,
                'is_region_assumed' => $assumed,
            ]);
            $deadline->record('deadline_created', ['due_on' => $objection->dueOn->toDateString(), 'notified_on' => $objection->notifiedOn->toDateString()], $actor);

            if ($order !== null) {
                $order->save();
                $order->assignProductGroup($productGroupCode);
                $order->record('order.createdFromTaxNotice', ['customer_tax_notice_id' => $notice->id], $actor, extra: [
                    'from_status' => null,
                    'to_status' => $order->status->slug(),
                    'actor_kind' => 'user',
                ]);
                $notice->forceFill(['diary_entry_id' => $order->id])->save();
                $deadline->forceFill(['diary_entry_id' => $order->id])->save();
            }

            return $notice;
        });
    }

    /**
     * Bescheid bearbeiten (MVP-2111). Die Bekanntgabe rechnet mit der beim
     * Erfassen festgehaltenen Region neu. Die Einspruchsfrist zieht nach,
     * solange sie offen ist und ihr Termin nicht von Hand verschoben wurde;
     * der ursprüngliche Termin folgt immer, Erledigtes behält seinen Termin. Ein
     * offener Prüfauftrag zieht mit, soweit er noch die erzeugten Angaben trägt.
     */
    public function updateTaxNotice(CustomerTaxNotice $notice, string $productGroupCode, PeriodKey $period, CarbonImmutable $issuedOn, CarbonImmutable $postedOn, ?string $note, User $actor): CustomerTaxNotice {
        $organization = Organization::query()->findOrFail($notice->organization_id);
        $objection = $this->calculator->objection($notice->holiday_region, $postedOn);

        return DB::transaction(function () use ($notice, $organization, $objection, $productGroupCode, $period, $issuedOn, $note, $actor): CustomerTaxNotice {
            $notice = CustomerTaxNotice::query()->withoutGlobalScope(OrganizationScope::class)->whereKey($notice->getKey())->lockForUpdate()->firstOrFail();
            $deadline = CustomerDeadline::query()->withoutGlobalScope(OrganizationScope::class)->where('customer_tax_notice_id', $notice->id)->lockForUpdate()->first();
            $before = $this->noticeFacts($notice);
            $previous = $this->objection($notice);

            $notice->update([
                'product_group_code' => $productGroupCode,
                'period_key' => $period,
                'issued_on' => $issuedOn->toDateString(),
                'posted_on' => $objection->postedOn->toDateString(),
                'notified_on' => $objection->notifiedOn->toDateString(),
                'note' => $note,
            ]);
            $changed = array_keys(array_diff_assoc($this->noticeFacts($notice), $before));
            if ($changed === [] || $deadline === null) {
                return $notice;
            }

            $due = $objection->dueOn->toDateString();
            $from = $deadline->due_on->toDateString();
            $changes = [];
            if ($deadline->period_key->key() !== $period->key()) {
                $changes['period_key'] = $period;
            }
            if ($deadline->original_due_on->toDateString() !== $due) {
                $changes['original_due_on'] = $due;
                if ($deadline->status === CustomerDeadlineStatus::Open && $from === $deadline->original_due_on->toDateString()) {
                    $changes += ['due_on' => $due, 'warned_at' => null, 'overdue_warned_at' => null];
                }
            }
            if ($changes !== []) {
                $deadline->update($changes);
            }
            $recalculated = isset($changes['due_on']);
            $deadline->record('notice_updated', array_filter([
                'fields' => $changed,
                'from' => $recalculated ? $from : null,
                'to' => $recalculated ? $due : null,
            ], static fn (mixed $value): bool => $value !== null), $actor);

            $this->followReviewOrder($notice, $before, $previous, $objection, $organization);

            return $notice;
        });
    }

    /**
     * Bescheid löschen (MVP-2111), nur solange die Einspruchsfrist offen ist:
     * Die Frist entfällt mit Grund im Journal und behält ihre Bezeichnung, der
     * Bescheid wird gelöscht (sein Audit bleibt). Ein Prüfauftrag bleibt
     * bestehen. Ist die Frist erledigt, ist der Bescheid ein Nachweis.
     *
     * @throws ValidationException wenn die Einspruchsfrist nicht mehr offen ist
     */
    public function deleteTaxNotice(CustomerTaxNotice $notice, string $reason, User $actor): void {
        $organization = Organization::query()->findOrFail($notice->organization_id);

        DB::transaction(function () use ($notice, $organization, $reason, $actor): void {
            $notice = CustomerTaxNotice::query()->withoutGlobalScope(OrganizationScope::class)->whereKey($notice->getKey())->lockForUpdate()->firstOrFail();
            $deadline = CustomerDeadline::query()->withoutGlobalScope(OrganizationScope::class)->where('customer_tax_notice_id', $notice->id)->lockForUpdate()->first();
            if ($deadline !== null && ! $deadline->status->isOpen()) {
                throw ValidationException::withMessages(['notice' => (string) __('customer_deadline.notice.delete.closed')]);
            }
            if ($deadline !== null) {
                $deadline->setRelation('taxNotice', $notice);
                $title = $this->overview->kindLabel($organization, $deadline);
                $this->deadlines->waive($deadline, $reason, $actor, 'notice_deleted');
                // Ohne Bezug, damit keine Kaskade Frist und Journal mitnimmt; die Bezeichnung bleibt lesbar.
                CustomerDeadline::query()->withoutGlobalScope(OrganizationScope::class)->whereKey($deadline->getKey())
                    ->update(['customer_tax_notice_id' => null, 'title' => $title]);
            }
            $notice->delete();
        });
    }

    /** Frei angelegte Kundenfrist mit Titel, Termin, eigener Vorwarnung und zuständiger Person. */
    public function createCustom(Customer $customer, string $title, CarbonImmutable $dueOn, ?int $leadDays, ?User $responsible, ?string $note, User $actor): CustomerDeadline {
        return DB::transaction(function () use ($customer, $title, $dueOn, $leadDays, $responsible, $note, $actor): CustomerDeadline {
            $deadline = CustomerDeadline::query()->create([
                'organization_id' => $customer->organization_id,
                'customer_id' => $customer->id,
                'rule_set' => CustomerDeadline::RULE_SET_CUSTOM,
                'kind' => CustomerDeadline::KIND_CUSTOM . ':' . Str::lower((string) Str::ulid()),
                'title' => $title,
                'period_key' => PeriodKey::containing(PeriodKind::Month, $dueOn),
                'due_on' => $dueOn->toDateString(),
                'original_due_on' => $dueOn->toDateString(),
                'status' => CustomerDeadlineStatus::Open,
                'is_due_fixed' => true,
                'responsible_user_id' => $responsible?->id,
                'lead_days' => $leadDays,
                'note' => $note,
            ]);
            $deadline->record('deadline_created', ['due_on' => $dueOn->toDateString()], $actor);

            return $deadline;
        });
    }

    /** Ungespeicherter Prüfauftrag; Pflichtklassifikationen der Organisation werden vorher geprüft. */
    private function reviewOrder(Customer $customer, string $productGroupCode, PeriodKey $period, ObjectionDeadline $objection, User $assignee, User $actor): DiaryEntry {
        $organization = Organization::query()->findOrFail($customer->organization_id);
        $today = Tz::today($organization);
        $due = $this->reviewDue($organization, $objection);

        $order = new DiaryEntry([
            'user_id' => $actor->id,
            'customer_id' => $customer->id,
            'assigned_user_id' => $assignee->id,
            'title' => $this->reviewTitle($organization, $productGroupCode, $period),
            'content' => $this->reviewContent($objection),
            'status' => Status::Open,
            'mode' => Mode::Deadline,
            'due_date' => ($due->lessThan($today) ? $today : $due)->toDateString(),
        ]);
        $order->organization_id = (int) $customer->organization_id;

        $values = $this->requirements->valuesFor($order);
        $values[ClassificationDomain::ProductGroup->value] = [$productGroupCode];
        try {
            $this->requirements->assertSatisfied($order, ClassificationRequirementPhase::OnCreate, $values);
        } catch (ClassificationRequirementException $e) {
            throw ValidationException::withMessages(['review_order' => __('customer_deadline.notice.review_blocked', ['reason' => $e->getMessage()])]);
        }

        return $order;
    }

    /**
     * Prüfauftrag nachführen (MVP-2111): Titel, Text und Fälligkeit nur, solange
     * sie noch die erzeugten Werte tragen — von Hand Geändertes bleibt.
     *
     * @param  array<string, string|null>  $before  Angaben vor der Änderung ({@see noticeFacts()})
     */
    private function followReviewOrder(CustomerTaxNotice $notice, array $before, ObjectionDeadline $previous, ObjectionDeadline $objection, Organization $organization): void {
        if ($notice->diary_entry_id === null) {
            return;
        }
        $order = DiaryEntry::query()->withoutGlobalScope(OrganizationScope::class)->whereKey($notice->diary_entry_id)->open()->lockForUpdate()->first();
        if (! $order instanceof DiaryEntry) {
            return;
        }
        $previousPeriod = PeriodKey::tryParse((string) $before['period_key']) ?? $notice->period_key;
        $changes = [];
        if ($order->title === $this->reviewTitle($organization, (string) $before['product_group_code'], $previousPeriod)) {
            $changes['title'] = $this->reviewTitle($organization, $notice->product_group_code, $notice->period_key);
        }
        if ($order->content === $this->reviewContent($previous)) {
            $changes['content'] = $this->reviewContent($objection);
        }
        $created = $order->created_at !== null ? Tz::day($order->created_at, $organization)->toDateString() : null;
        if (in_array($order->due_date?->toDateString(), [$this->reviewDue($organization, $previous)->toDateString(), $created], true)) {
            $due = $this->reviewDue($organization, $objection);
            $today = Tz::today($organization);
            $changes['due_date'] = ($due->lessThan($today) ? $today : $due)->toDateString();
        }
        if ($changes !== []) {
            $order->update($changes);
        }
        if ($before['product_group_code'] !== $notice->product_group_code) {
            $order->assignProductGroup($notice->product_group_code);
        }
    }

    /** Beginn der Vorwarnung der Einspruchsfrist — Fälligkeit des Prüfauftrags vor der Untergrenze „heute“. */
    private function reviewDue(Organization $organization, ObjectionDeadline $objection): CarbonImmutable {
        return $objection->dueOn->subDays($this->ruleSets->warnDays($organization, CustomerDeadline::RULE_SET_TAX_NOTICE));
    }

    private function reviewTitle(Organization $organization, string $productGroupCode, PeriodKey $period): string {
        return (string) __('customer_deadline.notice.review_title', ['tax' => $this->overview->taxLabel($organization, $productGroupCode), 'period' => $period->label()]);
    }

    private function reviewContent(ObjectionDeadline $objection): string {
        return (string) __('customer_deadline.notice.review_content', ['notified' => $objection->notifiedOn->format(Formats::date()), 'due' => $objection->dueOn->format(Formats::date())]);
    }

    /** @return array<string, string|null> vergleichbare Angaben eines Bescheids */
    private function noticeFacts(CustomerTaxNotice $notice): array {
        return [
            'product_group_code' => $notice->product_group_code,
            'period_key' => $notice->period_key->key(),
            'issued_on' => $notice->issued_on->toDateString(),
            'posted_on' => $notice->posted_on->toDateString(),
            'notified_on' => $notice->notified_on->toDateString(),
            'note' => $notice->note,
        ];
    }
}
