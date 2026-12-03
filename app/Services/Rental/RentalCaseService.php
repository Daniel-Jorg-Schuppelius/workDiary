<?php
/*
 * Created on   : Fri Jul 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RentalCaseService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Rental;

use App\Enums\Asset\AssetBlockReason;
use App\Enums\Contract\{ContractKind, ContractStatus};
use App\Enums\Notification\NotificationEvent;
use App\Enums\Numbering\NumberScope;
use App\Enums\Rental\{RentalCaseAssetStatus, RentalCaseStatus, RentalConditionItemState, RentalReservationKind, RentalReservationStatus, RentalReturnFollowUp};
use App\Models\Asset\Asset;
use App\Models\Contract\{Contract, ContractSigningRevision};
use App\Models\Notification\NotificationDispatchLog;
use App\Models\Platform\{Organization, User};
use App\Models\Rental\{RentalCase, RentalCaseAsset, RentalHandoverReport, RentalProfile, RentalRateCard, RentalReservation, RentalReturnReport};
use App\Services\Asset\{AssetBlockService, AssetUsageGuard};
use App\Services\Notification\NotificationDispatcher;
use App\Services\Numbering\NumberSequenceService;
use App\Support\{CarbonFmt, Setting};
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Lebenszyklus der Verleihakte (Feature 073): Anlage mit Konditionen-Snapshot
 * (D10), Reservierung mit Konfliktprüfung, Übergabe-/Rücknahmeprotokolle,
 * Verlängerung, Tauschgerät, Überfälligkeit und Folgeentscheidungen über das
 * gemeinsame Sperrmodell (D12).
 */
class RentalCaseService {
    use \App\Services\Concerns\AssertsStatusTransition;

    public function __construct(
        private readonly NumberSequenceService $numbers,
        private readonly RentalAvailabilityService $availability,
        private readonly AssetBlockService $blocks,
        private readonly NotificationDispatcher $notifier,
    ) {}

    /**
     * @param array<string, mixed> $attributes
     * @param list<int> $assetIds
     */
    public function open(Organization $organization, User $creator, array $attributes, array $assetIds = []): RentalCase {
        return DB::transaction(function () use ($organization, $creator, $attributes, $assetIds): RentalCase {
            $case = RentalCase::query()->create(array_merge($attributes, [
                'organization_id' => $organization->id,
                'number' => $this->numbers->next($organization, NumberScope::Rental),
                'status' => RentalCaseStatus::Draft->value,
                'created_by' => $creator->id,
            ]));

            foreach (array_unique($assetIds) as $assetId) {
                RentalCaseAsset::query()->create([
                    'organization_id' => $organization->id,
                    'rental_case_id' => $case->id,
                    'asset_id' => $assetId,
                    'status' => RentalCaseAssetStatus::Planned,
                ]);
            }

            if ($case->rental_rate_card_id !== null) {
                $this->freezeTerms($case);
            }

            return $case;
        });
    }

    /**
     * D10: angewendete Rate-Card-Version als Snapshot an der Akte einfrieren.
     *
     * @param array<string, mixed>|null $manualOverrides
     */
    public function freezeTerms(RentalCase $case, ?array $manualOverrides = null): RentalCase {
        $card = $case->rateCard()->with('items')->first();

        if ($card instanceof RentalRateCard) {
            $snapshot = $card->toSnapshot();
            if ($case->caseAssets->isNotEmpty() && $case->caseAssets->every(fn ($item): bool => $item->asset?->rentalProfile?->isHousing() === true)) {
                $snapshot['billing_unit'] = 'night';
                $snapshot['billing_timezone'] = $case->organization !== null ? \App\Support\Tz::ofOrganization($case->organization) : \App\Support\Tz::current();
            }

            if ($manualOverrides !== null && $manualOverrides !== []) {
                $snapshot['overrides'] = $manualOverrides;
            }
            // Auslastung zum Buchungszeitpunkt (MVP-950), damit Auslastungsregeln reproduzierbar bleiben.
            if ($snapshot['rules'] !== []) {
                $group = $case->caseAssets->map(fn ($ca) => $ca->asset?->rentalProfile?->group_code)->filter()->first();
                $snapshot['utilization'] = app(RentalPriceRuleService::class)->utilization((int) $case->organization_id, $group, $case->starts_at, $case->ends_at);
            }

            $case->forceFill(['terms_snapshot' => $snapshot])->save();
            $case->audit('rental.termsFrozen', ['rate_card' => $card->name, 'version' => $card->version]);
        }

        return $case;
    }

    /**
     * Draft → Reserved: prüft jede Position gegen Sperren und Doppelbuchung
     * und legt harte Belegungsfenster inklusive Profil-Puffern an.
     */
    public function reserve(RentalCase $case, User $actor): RentalCase {
        $this->assertStatusTransition($case->status, RentalCaseStatus::Reserved);

        // Audit-Spur der Ablehnung vor der Transaktion; unter der Sperre prüft assertAvailable() erneut.
        foreach ($case->caseAssets()->with('asset')->get() as $caseAsset) {
            if ($caseAsset->asset instanceof Asset) {
                app(AssetUsageGuard::class)->ensureUsable($caseAsset->asset, RentalAvailabilityService::USAGE_CONTEXT);
            }
        }

        return DB::transaction(function () use ($case, $actor): RentalCase {
            foreach ($case->caseAssets()->with('asset.rentalProfile')->get() as $caseAsset) {
                $asset = $caseAsset->asset;

                if (! $asset instanceof Asset) {
                    continue;
                }

                // Konflikt-/Sperrprüfung unter Sperre gegen parallele Buchung
                Asset::query()->whereKey($asset->id)->lockForUpdate()->first();
                $this->availability->assertAvailable($asset, $case->starts_at, $case->ends_at, $case->id);

                $profile = $asset->rentalProfile;

                RentalReservation::query()->create([
                    'organization_id' => $case->organization_id,
                    'rental_case_id' => $case->id,
                    'asset_id' => $asset->id,
                    'kind' => RentalReservationKind::Hard->value,
                    'status' => RentalReservationStatus::Active,
                    'starts_at' => $case->starts_at,
                    'ends_at' => $case->ends_at,
                    'buffer_before_hours' => $profile->buffer_before_hours ?? 0,
                    'buffer_after_hours' => $profile->buffer_after_hours ?? 0,
                    'created_by' => $actor->id,
                ]);
            }

            $case->forceFill(['status' => RentalCaseStatus::Reserved->value])->save();
            $this->attachRentalTerms($case);
            $case->audit('rental.reserved', ['assets' => $case->caseAssets()->count()]);

            return $case;
        });
    }

    /**
     * Weiche Vormerkungen anderer Vorgänge im Zeitraum der Akte (MVP-1604):
     * Hinweis beim Reservieren, keine Sperre.
     *
     * @return list<RentalReservation>
     */
    public function softConflicts(RentalCase $case): array {
        $found = [];
        foreach ($case->caseAssets()->with('asset')->get() as $caseAsset) {
            if ($caseAsset->asset instanceof Asset && $caseAsset->status->isOpen()) {
                array_push($found, ...$this->availability->softConflicts($caseAsset->asset, $case->starts_at, $case->ends_at, $case->id));
            }
        }

        return $found;
    }

    /**
     * Übergabeprotokoll je Leihobjekt (MVP-263). Sobald alle Positionen
     * übergeben sind, wechselt die Akte auf HandedOver.
     *
     * @param array<string, mixed> $data
     */
    public function handover(RentalCase $case, Asset $asset, User $actor, array $data = []): RentalHandoverReport {
        if (! in_array($case->status, [RentalCaseStatus::Reserved, RentalCaseStatus::HandedOver], true)) {
            throw new \RuntimeException((string) __('Übergaben sind nur aus reservierten Akten möglich.'));
        }

        $this->attachRentalTerms($case);
        if ($case->contract_signing_revision_id === null && (bool) Setting::get('rental.require_signed_terms', false)) {
            throw new \RuntimeException((string) __('rental.terms.required'));
        }

        // Kein stilles Übergeben gesperrter Geräte — auch wenn die Sperre erst nach der
        // Reservierung entstanden ist. Vor der Transaktion: sonst verschwände die
        // Audit-Spur der Ablehnung mit dem Rollback.
        app(AssetUsageGuard::class)->ensureUsable($asset, RentalAvailabilityService::USAGE_CONTEXT);

        return DB::transaction(function () use ($case, $asset, $actor, $data): RentalHandoverReport {
            // Der Mindestzustand gilt auch bei der Übergabe: der Zustand kann seit der Reservierung gesunken sein (MVP-1628).
            $profile = RentalProfile::query()->where('asset_id', $asset->id)->first();
            if ($profile?->isBelowMinCondition() === true) {
                throw new \App\Exceptions\AssetNotUsableException((string) __('rental.condition.below_minimum', [
                    'asset' => $asset->name,
                    'current' => $profile->current_condition?->label(),
                    'minimum' => $profile->min_condition?->label(),
                ]));
            }

            $caseAsset = $this->caseAssetFor($case, $asset);

            $report = RentalHandoverReport::query()->create(array_merge($data, [
                'organization_id' => $case->organization_id,
                'rental_case_id' => $case->id,
                'asset_id' => $asset->id,
                'reported_at' => $data['reported_at'] ?? now(),
                'reported_by' => $actor->id,
            ]));

            $this->syncReportItems($report, $data);

            $caseAsset->forceFill(['status' => RentalCaseAssetStatus::HandedOver])->save();
            $asset->audit('rental.handedOver', ['case' => $case->number, 'report_id' => $report->id]);

            $reservation = $case->reservations()->active()
                ->where('asset_id', $asset->id)
                ->where('kind', RentalReservationKind::Hard->value)
                ->first();
            $reservation?->forceFill(['kind' => RentalReservationKind::Rental->value])->save();

            $open = $case->caseAssets()->where('status', RentalCaseAssetStatus::Planned)->exists();
            if (! $open && $case->status === RentalCaseStatus::Reserved) {
                $case->forceFill(['status' => RentalCaseStatus::HandedOver->value])->save();
                $case->audit('rental.active', []);
            }

            return $report;
        });
    }

    /**
     * Mietbedingungen (MVP-895): hält die jüngste unterschriebene Fassung des
     * Kunden am Vorgang fest und legt ihren Hash in den Konditionen-Snapshot.
     * Eine einmal festgehaltene Fassung bleibt — spätere Fassungen gelten für
     * neue Vorgänge.
     */
    public function attachRentalTerms(RentalCase $case): void {
        if ($case->contract_signing_revision_id !== null) {
            return;
        }
        $revision = Contract::query()
            ->where('customer_id', $case->customer_id)
            ->where('kind', ContractKind::RentalTerms->value)
            ->where('status', ContractStatus::Active->value)
            ->get()
            ->map(static fn (Contract $contract): ?ContractSigningRevision => $contract->signedRevision())
            ->filter()
            ->sortByDesc(static fn (ContractSigningRevision $r): string => (string) $r->completed_at)
            ->first();
        if (! $revision instanceof ContractSigningRevision) {
            return;
        }

        $case->forceFill([
            'contract_signing_revision_id' => $revision->id,
            'terms_snapshot' => array_merge((array) $case->terms_snapshot, ['rental_terms' => [
                'contract_number' => $revision->contract?->number,
                'revision_no' => $revision->revision_no,
                'manifest_hash' => $revision->manifest_hash,
                'signed_at' => $revision->completed_at?->toIso8601String(),
            ]]),
        ])->save();
        $case->audit('rental.termsAttached', ['revision_id' => $revision->id, 'manifest_hash' => $revision->manifest_hash]);
    }

    /**
     * Laufzeitverlängerung (MVP-264): auditiert, verlängert Akte und
     * Belegungsfenster nach erneuter Konfliktprüfung.
     */
    public function extend(RentalCase $case, User $actor, Carbon $newEndsAt, ?string $reason = null): RentalCase {
        if (! in_array($case->status, [RentalCaseStatus::Reserved, RentalCaseStatus::HandedOver, RentalCaseStatus::Overdue], true)) {
            throw new \RuntimeException((string) __('Nur laufende Verleihakten können verlängert werden.'));
        }

        if ($newEndsAt <= $case->ends_at) {
            throw new \InvalidArgumentException((string) __('Das neue Ende muss nach dem bisherigen Ende liegen.'));
        }

        return DB::transaction(function () use ($case, $actor, $newEndsAt, $reason): RentalCase {
            foreach ($case->reservations()->active()->get() as $reservation) {
                $asset = $reservation->asset;
                if ($asset !== null) {
                    $conflict = $this->availability->findConflict($asset, $case->ends_at, $newEndsAt, $case->id);
                    if ($conflict !== null) {
                        throw new \App\Exceptions\RentalConflictException(
                            (string) __('Verlängerung kollidiert mit einer Folgebelegung von :asset.', ['asset' => $asset->name]),
                            $conflict,
                        );
                    }
                }

                $reservation->forceFill(['ends_at' => $newEndsAt])->save();
            }

            $previousEnd = $case->ends_at;
            $status = $case->status === RentalCaseStatus::Overdue ? RentalCaseStatus::HandedOver->value : $case->status->value;
            $case->forceFill(['ends_at' => $newEndsAt, 'status' => $status])->save();
            $case->audit('rental.extended', [
                'from' => $previousEnd->toDateTimeString(),
                'to' => $newEndsAt->toDateTimeString(),
                'reason' => $reason,
                'by' => $actor->id,
            ]);

            return $case;
        });
    }

    /**
     * Tauschgerät (MVP-264): alte Position wird als getauscht markiert, das
     * Ersatzgerät übernimmt den Restzeitraum nach Konfliktprüfung.
     */
    public function swapAsset(RentalCase $case, RentalCaseAsset $current, Asset $replacement, User $actor, ?string $note = null): RentalCaseAsset {
        if (! in_array($case->status, [RentalCaseStatus::Reserved, RentalCaseStatus::HandedOver, RentalCaseStatus::Overdue], true)) {
            throw new \RuntimeException((string) __('Tauschgeräte sind nur in laufenden Akten möglich.'));
        }

        app(AssetUsageGuard::class)->ensureUsable($replacement, RentalAvailabilityService::USAGE_CONTEXT);

        return DB::transaction(function () use ($case, $current, $replacement, $actor, $note): RentalCaseAsset {
            $from = now();
            $this->availability->assertAvailable($replacement, $from, $case->ends_at, $case->id);

            $newCaseAsset = RentalCaseAsset::query()->create([
                'organization_id' => $case->organization_id,
                'rental_case_id' => $case->id,
                'asset_id' => $replacement->id,
                'status' => $case->status === RentalCaseStatus::Reserved ? RentalCaseAssetStatus::Planned : RentalCaseAssetStatus::HandedOver,
                'note' => $note,
            ]);

            $current->forceFill(['status' => RentalCaseAssetStatus::Swapped, 'replaced_by_id' => $newCaseAsset->id])->save();

            // Belegung des Altgeräts endet jetzt; Ersatzgerät übernimmt.
            $case->reservations()->active()->where('asset_id', $current->asset_id)
                ->get()
                ->each(function (RentalReservation $reservation) use ($from): void {
                    $reservation->forceFill(['ends_at' => $from, 'status' => RentalReservationStatus::Completed])->save();
                });

            $profile = $replacement->rentalProfile;
            RentalReservation::query()->create([
                'organization_id' => $case->organization_id,
                'rental_case_id' => $case->id,
                'asset_id' => $replacement->id,
                'kind' => ($case->status === RentalCaseStatus::Reserved ? RentalReservationKind::Hard : RentalReservationKind::Rental)->value,
                'status' => RentalReservationStatus::Active,
                'starts_at' => $from,
                'ends_at' => $case->ends_at,
                'buffer_before_hours' => $profile->buffer_before_hours ?? 0,
                'buffer_after_hours' => $profile->buffer_after_hours ?? 0,
                'created_by' => $actor->id,
            ]);

            $case->audit('rental.assetSwapped', [
                'old_asset_id' => $current->asset_id,
                'new_asset_id' => $replacement->id,
                'note' => $note,
            ]);

            return $newCaseAsset;
        });
    }

    /**
     * Rücknahmeprüfung (MVP-265) mit Folgeentscheidung: Reinigung erzeugt ein
     * Belegungsfenster, Reparatur/Sperre eine Sperre im gemeinsamen Modell,
     * Reklamation übergibt kontrolliert an Claims (MVP-267).
     *
     * @param array<string, mixed> $data
     */
    public function returnAsset(RentalCase $case, Asset $asset, User $actor, array $data = []): RentalReturnReport {
        if (! in_array($case->status, [RentalCaseStatus::HandedOver, RentalCaseStatus::Overdue], true)) {
            throw new \RuntimeException((string) __('Rücknahmen sind nur aus übergebenen Akten möglich.'));
        }

        return DB::transaction(function () use ($case, $asset, $actor, $data): RentalReturnReport {
            $caseAsset = $this->caseAssetFor($case, $asset);

            $report = RentalReturnReport::query()->create(array_merge($data, [
                'organization_id' => $case->organization_id,
                'rental_case_id' => $case->id,
                'asset_id' => $asset->id,
                'reported_at' => $data['reported_at'] ?? now(),
                'reported_by' => $actor->id,
            ]));

            $this->syncReportItems($report, $data);

            $caseAsset->forceFill(['status' => RentalCaseAssetStatus::Returned])->save();
            $asset->audit('rental.returned', ['case' => $case->number, 'report_id' => $report->id]);
            // Der Rücknahmezustand ist der Stand, gegen den der Mindestzustand des Profils prüft (MVP-1604).
            $asset->rentalProfile?->forceFill(['current_condition' => $report->condition])->save();

            $case->reservations()->active()->where('asset_id', $asset->id)
                ->get()
                ->each(fn (RentalReservation $r) => $r->forceFill(['status' => RentalReservationStatus::Completed])->save());

            $this->applyFollowUp($case, $asset, $actor, $report);

            $open = $case->caseAssets()->whereIn('status', RentalCaseAssetStatus::open())->exists();
            if (! $open) {
                $case->forceFill([
                    'status' => RentalCaseStatus::Returned->value,
                    'actual_return_at' => $report->reported_at,
                ])->save();
                $case->audit('rental.completed', []);
            }

            return $report;
        });
    }

    public function cancel(RentalCase $case, User $actor, ?string $reason = null): RentalCase {
        $this->assertStatusTransition($case->status, RentalCaseStatus::Cancelled);

        return DB::transaction(function () use ($case, $actor, $reason): RentalCase {
            $case->reservations()->active()->get()->each(
                fn (RentalReservation $r) => $r->forceFill(['status' => RentalReservationStatus::Cancelled, 'cancelled_at' => now()])->save(),
            );

            $case->forceFill(['status' => RentalCaseStatus::Cancelled->value])->save();
            $case->audit('rental.cancelled', ['reason' => $reason, 'by' => $actor->id]);

            return $case;
        });
    }

    public function close(RentalCase $case, User $actor): RentalCase {
        $this->assertStatusTransition($case->status, RentalCaseStatus::Closed);

        $case->forceFill([
            'status' => RentalCaseStatus::Closed->value,
            'closed_at' => now(),
            'closed_by' => $actor->id,
        ])->save();
        $case->audit('rental.closed', []);

        return $case;
    }

    /**
     * Überfälligkeits-Scanner (MVP-264): setzt HandedOver-Akten nach
     * Fristablauf auf Overdue und benachrichtigt idempotent je Akte/Tag.
     */
    public function escalateOverdue(Organization $organization): int {
        $count = 0;

        $cases = RentalCase::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->overdueCandidates()
            ->get();

        foreach ($cases as $case) {
            $case->forceFill(['status' => RentalCaseStatus::Overdue->value])->save();
            $case->audit('rental.overdue', ['ends_at' => $case->ends_at->toDateTimeString()]);
            $count++;
        }

        $overdue = RentalCase::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->where('status', RentalCaseStatus::Overdue->value)
            ->get();

        foreach ($overdue as $case) {
            // Betroffene Person = Akten-Verantwortlicher; zusätzlich gehen
            // Rollen-Empfänger (Teamleitung) über die Org-Regel mit.
            $this->notifier->notify(NotificationEvent::RentalReturnOverdue, $case, $case->responsible, [
                'title' => (string) __('Verleih überfällig: :number', ['number' => $case->number]),
                'title_key' => 'Verleih überfällig: :number',
                'title_params' => ['number' => $case->number],
                'message' => (string) __('Rückgabe war bis :date vereinbart.', ['date' => CarbonFmt::fdatetime($case->ends_at)]),
                'message_key' => 'Rückgabe war bis :date vereinbart.',
                'message_params' => ['date' => $case->ends_at->toIso8601String()],
                'url' => route('rental.show', $case),
            ], NotificationDispatchLog::STAGE_INITIAL, true);

            $this->notifier->escalateIfDue(NotificationEvent::RentalReturnOverdue, $case, [
                'title' => (string) __('Eskalation: Verleih :number weiterhin überfällig', ['number' => $case->number]),
                'title_key' => 'Eskalation: Verleih :number weiterhin überfällig',
                'title_params' => ['number' => $case->number],
                'url' => route('rental.show', $case),
            ]);
        }

        return $count;
    }

    /**
     * Reinigung erledigt (MVP-1604): beendet das Reinigungsfenster vor seinem
     * Ablauf, das Gerät ist wieder vergebbar.
     */
    public function completeCleaning(RentalReservation $reservation, User $actor): RentalReservation {
        if ($reservation->kind !== RentalReservationKind::Cleaning || $reservation->status !== RentalReservationStatus::Active) {
            throw new \RuntimeException((string) __('rental.cleaning.not_open'));
        }

        $reservation->forceFill([
            'status' => RentalReservationStatus::Completed,
            'ends_at' => $reservation->ends_at->min(now()),
        ])->save();
        $reservation->asset?->audit('rental.cleaningDone', ['reservation_id' => $reservation->id, 'by' => $actor->id]);

        return $reservation;
    }

    private function applyFollowUp(RentalCase $case, Asset $asset, User $actor, RentalReturnReport $report): void {
        // „Reinigung erforderlich“ wirkt neben jeder Folgeentscheidung (MVP-1604).
        if ($report->cleaning_required || $report->follow_up === RentalReturnFollowUp::Cleaning) {
            RentalReservation::query()->create([
                'organization_id' => $case->organization_id,
                'rental_case_id' => $case->id,
                'asset_id' => $asset->id,
                'kind' => RentalReservationKind::Cleaning->value,
                'status' => RentalReservationStatus::Active,
                'starts_at' => $report->reported_at,
                'ends_at' => $report->reported_at->copy()->addHours(max(1, $asset->rentalProfile->buffer_after_hours ?? 4)),
                'note' => (string) __('Reinigung nach Rücknahme :number', ['number' => $case->number]),
                'created_by' => $actor->id,
            ]);
        }

        switch ($report->follow_up) {

            case RentalReturnFollowUp::Repair:
            case RentalReturnFollowUp::Block:
                $this->blocks->block(
                    $asset,
                    AssetBlockReason::RentalDamage,
                    $actor,
                    $report->follow_up_note ?? $report->damages,
                    $report,
                );
                break;

            case RentalReturnFollowUp::Claim:
                $this->escalateToClaim($case, $asset, $actor, $report);
                break;

            case RentalReturnFollowUp::Cleaning:
            case RentalReturnFollowUp::None:
                break;
        }
    }

    /**
     * Kontrollierte Übergabe an die Reklamation (MVP-267): Schaden wird als
     * Fallakte weiterbearbeitet, das Verleihmodul entscheidet nicht parallel.
     */
    private function escalateToClaim(RentalCase $case, Asset $asset, User $actor, RentalReturnReport $report): void {
        if (! app(\App\Services\Licensing\FeatureFlagResolver::class)->isEnabled('module.claims')) {
            return;
        }

        $claim = app(\App\Services\Claims\Contracts\ClaimIntake::class)->open(
            Organization::query()->findOrFail($case->organization_id),
            $actor,
            [
                'title' => (string) __('Verleihschaden :number: :asset', ['number' => $case->number, 'asset' => $asset->name]),
                'description' => trim(($report->damages ?? '') . "\n" . ($report->follow_up_note ?? '')),
                'customer_id' => $case->customer_id,
                'asset_id' => $asset->id,
            ],
        );

        \App\Models\Claims\ClaimCaseLink::query()->create([
            'organization_id' => $case->organization_id,
            'claim_case_id' => $claim->id,
            'linkable_type' => $case->getMorphClass(),
            'linkable_id' => $case->id,
            'role' => 'source',
            'note' => (string) __('Aus Rücknahmeprüfung übergeben'),
            'created_by' => $actor->id,
        ]);

        $case->audit('rental.claimOpened', ['claim' => $claim->number, 'asset_id' => $asset->id]);
    }

    private function caseAssetFor(RentalCase $case, Asset $asset): RentalCaseAsset {
        $caseAsset = $case->caseAssets()->where('asset_id', $asset->id)->first();

        if ($caseAsset === null) {
            throw new \RuntimeException((string) __('Das Asset gehört nicht zu dieser Verleihakte.'));
        }

        return $caseAsset;
    }

    /**
     * Checklisten-/Zubehörpositionen aus dem Dialog in die Protokolltabellen
     * übernehmen (rental_condition_items / rental_accessory_items).
     *
     * @param array<string, mixed> $data
     */
    private function syncReportItems(RentalHandoverReport|RentalReturnReport $report, array $data): void {
        foreach ((array) ($data['condition_items'] ?? []) as $item) {
            if (! is_array($item) || trim((string) ($item['label'] ?? '')) === '') {
                continue;
            }

            $state = $item['state'] ?? null;
            $report->conditionItems()->create([
                'organization_id' => $report->organization_id,
                'label' => (string) $item['label'],
                'state' => (is_string($state) ? RentalConditionItemState::tryFrom($state) : null) ?? RentalConditionItemState::Ok,
                'note' => $item['note'] ?? null,
            ]);
        }

        foreach ((array) ($data['accessory_items'] ?? []) as $item) {
            if (! is_array($item) || trim((string) ($item['label'] ?? '')) === '') {
                continue;
            }

            $report->accessoryItems()->create([
                'organization_id' => $report->organization_id,
                'label' => (string) $item['label'],
                'quantity' => max(1, (int) ($item['quantity'] ?? 1)),
                'present' => (bool) ($item['present'] ?? true),
                'note' => $item['note'] ?? null,
            ]);
        }
    }

}
