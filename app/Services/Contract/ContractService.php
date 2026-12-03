<?php
/*
 * Created on   : Mon Jul 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ContractService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Contract;

use App\Enums\Contract\{ContractObligationKind, ContractObligationStatus, ContractStatus, ContractTermKind};
use App\Enums\Notification\NotificationEvent;
use App\Enums\Numbering\NumberScope;
use App\Models\AssetFinance\AssetFinanceContract;
use App\Models\CarryForward\CarryForwardNote;
use App\Models\Contract\{Contract, ContractObligation};
use App\Models\Notification\NotificationDispatchLog;
use App\Models\Platform\{Organization, User};
use App\Services\Concerns\AssertsStatusTransition;
use App\Services\Notification\NotificationDispatcher;
use App\Services\Numbering\NumberSequenceService;
use App\Services\Reselling\Contracts\ContractObligationSink;
use App\Support\{DocumentLocale, Tz};
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Lebenszyklus des allgemeinen Vertrags (Welle D, CLM): Anlage mit
 * Nummernkreis, Status-Statemachine, Berechnung des nächstmöglichen
 * Kündigungstermins (befristet/unbefristet, Mindestlaufzeit, automatische
 * Verlängerung), Obligationen-/Vertragskalender und dessen Fristen-/
 * Eskalationsscan sowie die additive Verknüpfung zum Leasing-/Finanzierungs-
 * modell (Feature 074). Keine externe Index-API — Indexierung ist deskriptiv.
 */
class ContractService implements ContractObligationSink {
    use AssertsStatusTransition;

    public function __construct(
        private readonly NumberSequenceService $numbers,
        private readonly NotificationDispatcher $notifier,
    ) {}

    /** @param array<string, mixed> $attributes */
    public function create(Organization $organization, User $creator, array $attributes): Contract {
        return DB::transaction(fn (): Contract => Contract::query()->create(array_merge($attributes, [
            'organization_id' => $organization->id,
            'number' => $this->numbers->next($organization, NumberScope::Contract),
            'status' => ContractStatus::Draft->value,
            'created_by' => $creator->id,
        ])));
    }

    /**
     * Vertragswerte je Kostenstelle (MVP-894): laufende Verträge (aktiv oder
     * gekündigt, aber noch nicht beendet), wiederkehrende Werte auf Jahr und
     * Monat normalisiert, Einmalwerte getrennt. Je Währung eine Zeile — keine
     * Umrechnung. Plan-/Obligo-Sicht, keine Buchung.
     *
     * @return list<array{cost_center: ?\App\Models\Finance\CostCenter, currency: string, count: int, yearly: float, monthly: float, once: float}>
     */
    public function valueByCostCenter(): array {
        $factor = ['monthly' => 12, 'quarterly' => 4, 'yearly' => 1];
        $rows = [];
        Contract::query()
            ->whereIn('status', [ContractStatus::Active->value, ContractStatus::Terminated->value])
            ->with('costCenter:id,code,label')
            ->get()
            ->each(function (Contract $contract) use (&$rows, $factor): void {
                $key = ($contract->cost_center_id ?? 0) . '|' . $contract->currency->value;
                $rows[$key] ??= ['cost_center' => $contract->costCenter, 'currency' => $contract->currency->value, 'count' => 0, 'yearly' => 0.0, 'monthly' => 0.0, 'once' => 0.0];
                $rows[$key]['count']++;
                $value = (float) ($contract->value_amount ?? 0);
                if (isset($factor[$contract->value_period])) {
                    $rows[$key]['yearly'] += $value * $factor[$contract->value_period];
                } else {
                    $rows[$key]['once'] += $value;
                }
            });

        $out = array_map(static fn (array $row): array => ['yearly' => round($row['yearly'], 2), 'monthly' => round($row['yearly'] / 12, 2), 'once' => round($row['once'], 2)] + $row, array_values($rows));
        usort($out, static fn (array $a, array $b): int => [$a['cost_center'] === null, (string) $a['cost_center']?->code] <=> [$b['cost_center'] === null, (string) $b['cost_center']?->code]);

        return $out;
    }

    public function activate(Contract $contract, User $actor): Contract {
        $this->assertStatusTransition($contract->status, ContractStatus::Active);
        // Kundenvereinbarungen (Feature 157): Aktivierung erst mit vollständig
        // unterzeichneter Fassung — serverseitig, nicht nur im Button.
        if ($contract->kind->requiresSigning() && $contract->signedRevision() === null) {
            throw new \RuntimeException((string) __('contract-signing.error.activate_unsigned'));
        }

        return DB::transaction(function () use ($contract, $actor): Contract {
            $contract->forceFill(['status' => ContractStatus::Active->value])->save();
            $this->generateNoticeObligation($contract);
            $contract->audit('contract.activated', ['by' => $actor->id]);

            return $contract;
        });
    }

    public function terminate(Contract $contract, User $actor, ?string $reason = null): Contract {
        $this->assertStatusTransition($contract->status, ContractStatus::Terminated);

        $contract->forceFill(['status' => ContractStatus::Terminated->value])->save();
        $contract->audit('contract.terminated', ['reason' => $reason, 'by' => $actor->id]);

        return $contract;
    }

    public function end(Contract $contract, User $actor): Contract {
        $this->assertStatusTransition($contract->status, ContractStatus::Ended);

        $contract->forceFill([
            'status' => ContractStatus::Ended->value,
            'closed_at' => now(),
            'closed_by' => $actor->id,
        ])->save();
        $contract->audit('contract.ended', []);

        return $contract;
    }

    public function cancel(Contract $contract, User $actor): Contract {
        $this->assertStatusTransition($contract->status, ContractStatus::Cancelled);

        $contract->forceFill(['status' => ContractStatus::Cancelled->value])->save();
        $contract->audit('contract.cancelled', ['by' => $actor->id]);

        return $contract;
    }

    /**
     * Nächstmöglicher ordentlicher Kündigungstermin.
     *
     * - Befristet ohne automatische Verlängerung: der Vertrag endet zum
     *   ends_on — der nächstmögliche (ordentliche) Beendigungstermin ist
     *   ends_on.
     * - Befristet mit automatischer Verlängerung (um renew_period_months):
     *   das früheste Perioden-Ende, dessen Kündigungsfrist (Ende −
     *   notice_period_days) noch nicht verstrichen ist. Ist die Frist der
     *   laufenden Periode bereits verpasst, rückt der Termin auf das nächste
     *   Verlängerungs-Ende.
     * - Unbefristet: frühestens Stichtag + Kündigungsfrist, nie vor Ablauf
     *   einer vereinbarten Mindestlaufzeit (starts_on + min_term_months).
     */
    public function nextTerminationDate(Contract $contract, ?CarbonInterface $from = null): Carbon {
        $from = $from !== null ? Carbon::instance($from)->startOfDay() : Carbon::instance(Tz::today());
        $notice = max(0, (int) ($contract->notice_period_days ?? 0));

        if ($contract->term_kind === ContractTermKind::Fixed && $contract->ends_on !== null) {
            $periodEnd = $contract->ends_on->copy();

            if (! $contract->auto_renew) {
                return $periodEnd;
            }

            $step = max(1, (int) ($contract->renew_period_months ?? 12));
            $guard = 0;
            while ($periodEnd->copy()->subDays($notice)->lt($from) && $guard < 1200) {
                $periodEnd = $periodEnd->copy()->addMonthsNoOverflow($step);
                $guard++;
            }

            return $periodEnd;
        }

        // Unbefristet (oder befristet ohne Enddatum): frühestens ab Frist,
        // nie vor Ende der Mindestlaufzeit.
        $earliest = $from->copy()->addDays($notice);

        if ($contract->min_term_months !== null) {
            $minEnd = $contract->starts_on->copy()->addMonthsNoOverflow((int) $contract->min_term_months);
            if ($minEnd->gt($earliest)) {
                $earliest = $minEnd;
            }
        }

        return $earliest;
    }

    /**
     * Letzter Tag, an dem die Kündigung zum nächstmöglichen Termin noch
     * fristgerecht eingehen muss (Termin − Kündigungsfrist).
     */
    public function noticeDeadline(Contract $contract, ?CarbonInterface $from = null): Carbon {
        return $this->nextTerminationDate($contract, $from)
            ->copy()->subDays(max(0, (int) ($contract->notice_period_days ?? 0)));
    }

    /**
     * Erzeugt (idempotent) die Kündigungsfrist-Obligation zum aktuellen
     * Kündigungs-Stichtag, sofern eine Frist gesetzt ist und der Stichtag in
     * der Zukunft liegt. Speist den Vertragskalender + die Fristenmechanik.
     */
    public function generateNoticeObligation(Contract $contract): ?ContractObligation {
        $deadline = $this->noticeDeadline($contract);
        if ((int) ($contract->notice_period_days ?? 0) <= 0 || Tz::isDayOver($deadline)) {
            return null;
        }

        $exists = $contract->obligations()
            ->where('kind', ContractObligationKind::NoticeDeadline->value)
            ->where('status', ContractObligationStatus::Open)
            ->exists();
        if ($exists) {
            return null;
        }

        // Titel in der Org-Sprache: gemeinsamer Datensatz, nicht die Sicht des Auslösers (Request-Sprache oder CLI).
        return DocumentLocale::within(null, $contract->organization, fn (): ContractObligation => $this->addObligation($contract, [
            'kind' => ContractObligationKind::NoticeDeadline->value,
            'title' => (string) __('Kündigungsfrist zum :date', ['date' => $this->nextTerminationDate($contract)->format('d.m.Y')]),
            'due_on' => $deadline->toDateString(),
            'warn_days_before' => 30,
            'responsible_user_id' => $contract->responsible_user_id,
        ]));
    }

    /** @param array<string, mixed> $attributes */
    public function addObligation(Contract $contract, array $attributes): ContractObligation {
        $obligation = $contract->obligations()->create(array_merge($attributes, [
            'organization_id' => $contract->organization_id,
        ]));

        $contract->audit('contract.obligationAdded', [
            'obligation_id' => $obligation->id,
            'kind' => $obligation->kind->value,
        ]);

        return $obligation;
    }

    /**
     * Obligation erledigen. Wiederkehrende Termine erzeugen die nächste
     * Fälligkeit (due_on + recurrence_months) als neue offene Obligation.
     */
    public function completeObligation(ContractObligation $obligation, User $actor): ContractObligation {
        return DB::transaction(function () use ($obligation, $actor): ContractObligation {
            // Unter der Sperre neu lesen: ein zweiter Klick legte sonst eine zweite Folgepflicht an.
            $obligation->newQueryWithoutScopes()->whereKey($obligation->getKey())->lockForUpdate()->firstOrFail();
            $obligation->refresh();
            if (! $obligation->status->canTransitionTo(ContractObligationStatus::Done)) {
                return $obligation;
            }
            $obligation->forceFill([
                'status' => ContractObligationStatus::Done,
                'done_at' => now(),
                'done_by' => $actor->id,
            ])->save();

            if ($obligation->recurring && $obligation->recurrence_months !== null && $obligation->recurrence_months > 0) {
                $contract = $obligation->contract()->firstOrFail();
                $this->addObligation($contract, [
                    'kind' => $obligation->kind->value,
                    'title' => $obligation->title,
                    'due_on' => $obligation->due_on->copy()->addMonthsNoOverflow((int) $obligation->recurrence_months)->toDateString(),
                    'warn_days_before' => $obligation->warn_days_before,
                    'recurring' => true,
                    'recurrence_months' => $obligation->recurrence_months,
                    'responsible_user_id' => $obligation->responsible_user_id,
                    'note' => $obligation->note,
                ]);
            }

            $obligation->contract?->audit('contract.obligationCompleted', ['obligation_id' => $obligation->id]);

            return $obligation;
        });
    }

    /**
     * Pflicht ohne Erfüllung schließen: keine Folgepflicht, eine
     * wiederkehrende Serie endet damit. Schon geschlossen bleibt geschlossen.
     *
     * @throws \RuntimeException wenn die Pflicht erledigt ist
     */
    public function closeObligation(ContractObligation $obligation, User $actor): ContractObligation {
        return DB::transaction(function () use ($obligation, $actor): ContractObligation {
            $obligation->newQueryWithoutScopes()->whereKey($obligation->getKey())->lockForUpdate()->firstOrFail();
            $obligation->refresh();
            if ($obligation->status === ContractObligationStatus::Closed) {
                return $obligation;
            }
            $this->assertStatusTransition($obligation->status, ContractObligationStatus::Closed);
            $obligation->forceFill([
                'status' => ContractObligationStatus::Closed,
                'done_at' => now(),
                'done_by' => $actor->id,
            ])->save();
            $obligation->contract?->audit('contract.obligationSeriesEnded', ['obligation_id' => $obligation->id, 'recurring' => (bool) $obligation->recurring]);

            return $obligation;
        });
    }

    /**
     * Offene oder versäumte Pflicht ändern; nur genannte Schlüssel (`title`,
     * `due_on`, `warn_days_before`, `recurring`, `recurrence_months`,
     * `responsible_user_id`, `note`). Ändern sich Fälligkeit oder Vorwarnzeit,
     * nachdem erinnert wurde, beginnt eine neue Terminfassung: der Fristen-Scan
     * erinnert für den neuen Termin wieder, das Versandprotokoll bleibt stehen.
     * Eine versäumte Pflicht wird mit einem Termin ab heute wieder offen.
     *
     * @param  array<string, mixed>  $changes
     *
     * @throws ValidationException
     */
    public function updateObligation(ContractObligation $obligation, array $changes): ContractObligation {
        return DB::transaction(function () use ($obligation, $changes): ContractObligation {
            $obligation->newQueryWithoutScopes()->whereKey($obligation->getKey())->lockForUpdate()->firstOrFail();
            $obligation->refresh();
            if ($obligation->status->isSettled()) {
                throw ValidationException::withMessages(['status' => __('contract.obligation.error.settled')]);
            }
            if ($obligation->isSourceManaged()) {
                throw ValidationException::withMessages(['status' => __('contract.obligation.error.source_managed')]);
            }

            $obligation->fill(array_intersect_key($changes, array_flip(['title', 'due_on', 'warn_days_before', 'recurring', 'recurrence_months', 'responsible_user_id', 'note'])));
            if (! $obligation->recurring) {
                $obligation->recurrence_months = null;
            } elseif ((int) $obligation->recurrence_months <= 0) {
                throw ValidationException::withMessages(['recurrence_months' => __('contract.obligation.error.recurrence_months_required')]);
            }
            // Ein nachträglich gesetzter Marker gäbe die Pflicht an den Abgleich der Quelle ab.
            if ($obligation->isSourceManaged()) {
                throw ValidationException::withMessages(['note' => __('contract.obligation.error.note_reserved')]);
            }
            if (! $obligation->isDirty()) {
                return $obligation;
            }
            $changed = array_keys($obligation->getDirty());
            $rescheduled = null;
            if ($obligation->isDirty(['due_on', 'warn_days_before'])) {
                $rescheduled = [
                    'obligation_id' => $obligation->id,
                    'due_on_from' => $obligation->getOriginal('due_on')?->toDateString(),
                    'due_on_to' => $obligation->due_on->toDateString(),
                    'warn_days_from' => (int) $obligation->getOriginal('warn_days_before'),
                    'warn_days_to' => (int) $obligation->warn_days_before,
                    'reminded' => $obligation->renewReminderRound(),
                    'reopened' => false,
                ];
                // Nachfrist: der Scan liest nur offene Pflichten, eine versäumte bliebe sonst ohne Erinnerung.
                if ($obligation->status === ContractObligationStatus::Missed && ! Tz::isDayOver($obligation->due_on)) {
                    $this->assertStatusTransition($obligation->status, ContractObligationStatus::Open);
                    $obligation->status = ContractObligationStatus::Open;
                    $rescheduled['reopened'] = true;
                }
            }
            $obligation->save();
            $obligation->contract?->audit('contract.obligationUpdated', ['obligation_id' => $obligation->id, 'fields' => $changed]);
            if ($rescheduled !== null) {
                $obligation->contract?->audit('contract.obligationRescheduled', $rescheduled);
            }

            return $obligation;
        });
    }

    /**
     * Pflicht löschen — nur offen, nicht von einer Quelle geführt und solange
     * nichts an ihr hängt ({@see obligationUsage()}). Sonst bleibt „Erledigt“
     * oder das Schließen ohne Folgepflicht.
     *
     * @throws ValidationException
     */
    public function deleteObligation(ContractObligation $obligation): void {
        DB::transaction(function () use ($obligation): void {
            $obligation->newQueryWithoutScopes()->whereKey($obligation->getKey())->lockForUpdate()->firstOrFail();
            $obligation->refresh();
            if (! $this->obligationDeletable($obligation)) {
                throw ValidationException::withMessages(['status' => __('contract.obligation.error.in_use')]);
            }
            $contract = $obligation->contract;
            $snapshot = ['obligation_id' => $obligation->id, 'kind' => $obligation->kind->value, 'title' => $obligation->title, 'due_on' => $obligation->due_on->toDateString()];
            $obligation->delete();
            $contract?->audit('contract.obligationDeleted', $snapshot);
        });
    }

    public function obligationDeletable(ContractObligation $obligation): bool {
        return $obligation->status === ContractObligationStatus::Open
            && ! $obligation->isSourceManaged()
            && array_sum($this->obligationUsage($obligation)) === 0;
    }

    /**
     * Was an einer Pflicht hängt: versandte Erinnerungen und Eskalationen
     * (Versandprotokoll), Merker für die nächste Periode, die hier hinterlegt
     * oder abgehakt wurden, und erledigte Vorgänger derselben Reihe (Vertrag ×
     * Pflichtart) — die Pflicht ist dann die Folgepflicht einer gelebten Serie.
     *
     * @return array{reminders: int, notes: int, predecessors: int}
     */
    public function obligationUsage(ContractObligation $obligation): array {
        $morph = $obligation->getMorphClass();
        $id = (int) $obligation->getKey();
        $organizationId = (int) $obligation->organization_id;

        return [
            'reminders' => NotificationDispatchLog::query()->withoutGlobalScopes()
                ->where('organization_id', $organizationId)
                ->where('subject_type', $morph)
                ->where('subject_id', $id)
                ->count(),
            'notes' => CarryForwardNote::query()->withoutGlobalScopes()
                ->where('organization_id', $organizationId)
                ->where(static fn ($q) => $q
                    ->where(static fn ($origin) => $origin->where('origin_type', $morph)->where('origin_id', $id))
                    ->orWhere(static fn ($resolved) => $resolved->where('resolved_occurrence_type', $morph)->where('resolved_occurrence_id', $id)))
                ->count(),
            'predecessors' => $obligation->recurring
                ? ContractObligation::query()->withoutGlobalScopes()
                    ->where('organization_id', $organizationId)
                    ->where('contract_id', $obligation->contract_id)
                    ->where('kind', $obligation->kind->value)
                    ->where('recurring', true)
                    ->where('status', ContractObligationStatus::Done->value)
                    ->whereKeyNot($id)
                    ->where('due_on', '<', $obligation->due_on->toDateString())
                    ->count()
                : 0,
        ];
    }

    /**
     * Fristen-Scan (Vertragskalender): Warnung ab Vorwarnzeit + Eskalation
     * über die Org-Regel; abgelaufene offene Obligationen laufender Verträge
     * werden als versäumt markiert. Payload trägt due_at → der Kalender-Kanal
     * (A11) publiziert den Termin automatisch.
     */
    public function scanObligations(Organization $organization): int {
        $sent = 0;

        $obligations = ContractObligation::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->open()
            ->with(['contract', 'responsible'])
            ->get();

        foreach ($obligations as $obligation) {
            $contract = $obligation->contract;
            if ($contract === null || ! $contract->status->isOpen()) {
                continue;
            }

            if (Tz::isDayOver($obligation->due_on, $organization)) {
                $obligation->forceFill(['status' => ContractObligationStatus::Missed])->save();
                $contract->audit('contract.obligationMissed', ['obligation_id' => $obligation->id]);
            }

            if (! $obligation->isDueForWarning()) {
                continue;
            }

            $payload = [
                'title' => (string) __('Vertragsfrist fällig: :kind (:number)', [
                    'kind' => $obligation->kind->label(),
                    'number' => $contract->number,
                ]),
                'title_key' => 'Vertragsfrist fällig: :kind (:number)',
                'title_params' => [
                    'kind' => ['key' => $obligation->kind->labelKey()],
                    'number' => $contract->number,
                ],
                'message' => (string) __(':title — fällig am :date.', [
                    'title' => $obligation->title,
                    'date' => $obligation->due_on->format('d.m.Y'),
                ]),
                'message_key' => ':title — fällig am :date.',
                'message_params' => [
                    'title' => $obligation->title,
                    'date' => $obligation->due_on->toDateString(),
                ],
                'url' => route('contracts.show', $contract),
                'due_at' => $obligation->due_on,
            ];

            $sent += $this->notifier->notify(NotificationEvent::ContractDeadlineDue, $obligation, $obligation->responsible, $payload, dedup: true);
            $sent += $this->notifier->escalateIfDue(NotificationEvent::ContractDeadlineDue, $obligation, $payload);
        }

        return $sent;
    }

    /**
     * Additive Verknüpfung eines Leasing-/Finanzierungsvertrags mit einem
     * allgemeinen Vertrag (Welle D). Org-Konsistenz wird erzwungen; der
     * Spezialfall bleibt eigenständig.
     */
    public function linkAssetFinanceContract(AssetFinanceContract $assetFinance, Contract $contract): AssetFinanceContract {
        if ((int) $assetFinance->organization_id !== (int) $contract->organization_id) {
            throw new \RuntimeException((string) __('Der Vertrag gehört zu einer anderen Organisation.'));
        }

        $assetFinance->forceFill(['contract_id' => $contract->id])->save();
        $assetFinance->audit('assetFinance.contractLinked', ['contract_id' => $contract->id]);

        return $assetFinance;
    }

}
