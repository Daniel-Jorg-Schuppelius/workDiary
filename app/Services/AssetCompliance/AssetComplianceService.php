<?php
/*
 * Created on   : Fri Jul 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AssetComplianceService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\AssetCompliance;

use App\Enums\Asset\AssetBlockReason;
use App\Enums\AssetCompliance\{AssetComplianceStatus, AssetInspectionOrderStatus, AssetInspectionResult, AssetInspectionScheduleStatus};
use App\Enums\Notification\NotificationEvent;
use App\Models\Asset\{Asset, AssetBlock};
use App\Models\AssetCompliance\{AssetCalibrationCertificate, AssetComplianceAssignment, AssetComplianceProfile, AssetInspectionEvent, AssetInspectionOrderItem, AssetInspectionSchedule};
use App\Models\Platform\{Organization, User};
use App\Services\Asset\AssetBlockService;
use App\Services\Asset\Contracts\AssetComplianceStatusProvider;
use App\Services\Notification\NotificationDispatcher;
use App\Support\Tz;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Prüfmittel- und Prüfpflichtenverwaltung (Feature 075): Katalog-Profile
 * (P1), Prüfpflichten mit Fälligkeit/Toleranz/Nachfrist, Prüfprotokolle als
 * unveränderbare Nachweise (MVP-286/287) und Einsatzsperren über das
 * GEMEINSAME Sperrmodell (D12) — Verleih, Disposition und Einsatzfreigabe
 * lesen denselben Status.
 */
class AssetComplianceService implements AssetComplianceStatusProvider {
    public function __construct(
        private readonly AssetBlockService $blocks,
        private readonly NotificationDispatcher $notifier,
    ) {}

    /**
     * Effektiver Profilkatalog (P1): Org-Profile überschreiben globale
     * Vorlagen mit gleichem Code.
     *
     * @return Collection<int, AssetComplianceProfile>
     */
    public function effectiveProfiles(int $organizationId): Collection {
        $profiles = AssetComplianceProfile::query()
            ->forOrganization($organizationId)
            ->orderBy('code')
            ->get();

        $orgCodes = $profiles->whereNotNull('organization_id')->pluck('code')->all();

        return $profiles
            ->reject(fn (AssetComplianceProfile $p): bool => $p->organization_id === null && in_array($p->code, $orgCodes, true))
            ->values();
    }

    /**
     * Prüfpflicht zuweisen (MVP-284) und Asset-Fälligkeit spiegeln.
     *
     * @param array<string, mixed> $attributes
     */
    public function assign(AssetComplianceProfile $profile, Asset $asset, User $actor, array $attributes = []): AssetComplianceAssignment {
        $lastDone = isset($attributes['last_done_on']) ? \Illuminate\Support\Carbon::parse((string) $attributes['last_done_on']) : null;
        $intervalMonths = (int) ($attributes['interval_months_override'] ?? $profile->interval_months);

        $nextDue = isset($attributes['next_due_on'])
            ? \Illuminate\Support\Carbon::parse((string) $attributes['next_due_on'])
            : ($lastDone?->copy()->addMonthsNoOverflow($intervalMonths) ?? \Illuminate\Support\Carbon::instance(Tz::today($asset->organization))->addMonthsNoOverflow($intervalMonths));

        $assignment = AssetComplianceAssignment::query()->create(array_merge($attributes, [
            'organization_id' => $asset->organization_id,
            'asset_compliance_profile_id' => $profile->id,
            'asset_id' => $asset->id,
            'last_done_on' => $lastDone?->toDateString(),
            'next_due_on' => $nextDue->toDateString(),
        ]));

        $asset->audit('assetCompliance.assigned', ['profile' => $profile->code, 'next_due_on' => $nextDue->toDateString()]);
        $this->refreshAssetNextInspection($asset);

        return $assignment;
    }

    /**
     * Prüfpflicht ändern (MVP-1575): Intervall je Asset, Fälligkeit und
     * Zuständigkeit. Ein geändertes Intervall rechnet die Fälligkeit ab der
     * letzten Prüfung neu, sofern sie nicht ausdrücklich mitgegeben ist.
     *
     * @param array<string, mixed> $attributes
     */
    public function updateAssignment(AssetComplianceAssignment $assignment, User $actor, array $attributes): AssetComplianceAssignment {
        $intervalBefore = $assignment->intervalMonths();
        $assignment->fill($attributes);

        if (empty($attributes['next_due_on']) && $assignment->intervalMonths() !== $intervalBefore && $assignment->last_done_on !== null) {
            $assignment->next_due_on = $assignment->last_done_on->copy()->addMonthsNoOverflow($assignment->intervalMonths());
        }
        $assignment->save();

        $asset = $assignment->asset()->firstOrFail();
        $asset->audit('assetCompliance.assignmentUpdated', [
            'assignment_id' => $assignment->id,
            'interval_months' => $assignment->intervalMonths(),
            'next_due_on' => $assignment->next_due_on?->toDateString(),
            'actor_id' => $actor->id,
        ]);
        $this->releaseObsoleteOverdueBlocks($assignment, $actor);
        $this->refreshAssetNextInspection($asset);

        return $assignment;
    }

    /**
     * Prüfpflicht ruhen lassen oder wieder aufnehmen (MVP-1575). Gelöscht wird
     * nie: Prüfprotokolle hängen an der Pflicht. Beim Ruhen enden offene
     * Termine und die Überfälligkeitssperre dieser Pflicht.
     */
    public function setAssignmentActive(AssetComplianceAssignment $assignment, bool $active, ?User $actor, ?string $reason = null): AssetComplianceAssignment {
        if ($assignment->is_active === $active) {
            return $assignment;
        }

        return DB::transaction(function () use ($assignment, $active, $actor, $reason): AssetComplianceAssignment {
            $assignment->forceFill(['is_active' => $active])->save();

            if (! $active) {
                $assignment->schedules()->open()->get()
                    ->each(fn (AssetInspectionSchedule $schedule) => $this->cancelSchedule($schedule, $actor, $reason ?? (string) __('asset_compliance.schedule.cancelled_by_deactivation')));
                $this->releaseObsoleteOverdueBlocks($assignment, $actor);
            }

            $asset = $assignment->asset()->first();
            if ($asset !== null) {
                $asset->audit($active ? 'assetCompliance.assignmentReactivated' : 'assetCompliance.assignmentDeactivated', [
                    'assignment_id' => $assignment->id,
                    'actor_id' => $actor?->id,
                ]);
                $this->refreshAssetNextInspection($asset);
            }

            return $assignment;
        });
    }

    /** Prüftermin stornieren (MVP-1575) — nur solange er nicht durchgeführt ist. */
    public function cancelSchedule(AssetInspectionSchedule $schedule, ?User $actor, string $reason): AssetInspectionSchedule {
        return DB::transaction(function () use ($schedule, $actor, $reason): AssetInspectionSchedule {
            // Unter Sperre neu lesen: eine gleichzeitig erfasste Prüfung darf nicht storniert werden.
            $locked = AssetInspectionSchedule::query()->withoutGlobalScopes()->whereKey($schedule->id)->lockForUpdate()->firstOrFail();
            if (! $locked->status->canTransitionTo(AssetInspectionScheduleStatus::Cancelled)) {
                throw new \InvalidArgumentException((string) __('asset_compliance.schedule.error.not_cancellable'));
            }

            $from = $locked->status;
            $locked->forceFill([
                'status' => AssetInspectionScheduleStatus::Cancelled->value,
                'cancel_reason' => trim($reason),
            ])->save();
            $locked->audit('assetCompliance.scheduleCancelled', [
                'from' => $from->value,
                'reason' => trim($reason),
                'actor_id' => $actor?->id,
            ]);

            return $schedule->refresh();
        });
    }

    /**
     * Offene Prüftermine, deren Tag ohne Prüfung verstrichen ist, gelten als
     * versäumt (MVP-1575). Maßgeblich ist der geplante Tag, sonst die Fälligkeit;
     * bei einem beauftragten Dienstleister der mit ihm vereinbarte Tag — früher
     * angenommene Aufträge haben ihn nicht am Termin stehen (MVP-1923).
     */
    public function markMissedSchedules(Organization $organization): int {
        $today = Tz::today($organization)->toDateString();
        $missed = 0;

        $schedules = AssetInspectionSchedule::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->open()
            ->whereRaw('coalesce(planned_on, due_on) < ?', [$today])
            ->whereNotIn('id', AssetInspectionOrderItem::query()
                ->withoutGlobalScopes()
                ->whereNotNull('asset_inspection_schedule_id')
                ->whereHas('order', static fn ($order) => $order
                    ->withoutGlobalScopes()
                    ->whereIn('status', [AssetInspectionOrderStatus::Accepted->value, AssetInspectionOrderStatus::Reported->value])
                    ->where('offer_planned_on', '>=', $today))
                ->select('asset_inspection_schedule_id'))
            ->orderBy('id')
            ->get();

        foreach ($schedules as $schedule) {
            $from = $schedule->status;
            $schedule->forceFill(['status' => AssetInspectionScheduleStatus::Missed->value])->save();
            $schedule->audit('assetCompliance.scheduleMissed', ['from' => $from->value]);
            $missed++;
        }

        return $missed;
    }

    /** Asset außer Betrieb (MVP-1574): alle Prüfpflichten ruhen, offene Termine sind storniert. */
    public function closeForDecommissionedAsset(Asset $asset, ?User $actor): void {
        AssetComplianceAssignment::query()
            ->withoutGlobalScopes()
            ->where('asset_id', $asset->id)
            ->active()
            ->get()
            ->each(fn (AssetComplianceAssignment $assignment) => $this->setAssignmentActive(
                $assignment,
                false,
                $actor,
                (string) __('asset_compliance.schedule.cancelled_by_decommission'),
            ));
    }

    /** Überfälligkeitssperre der Pflicht aufheben, sobald sie nicht mehr überfällig oder nicht mehr aktiv ist. */
    private function releaseObsoleteOverdueBlocks(AssetComplianceAssignment $assignment, ?User $actor): void {
        $assignment->loadMissing('profile');
        if ($assignment->is_active && $assignment->isOverdue()) {
            return;
        }

        AssetBlock::query()
            ->withoutGlobalScopes()
            ->where('asset_id', $assignment->asset_id)
            ->active()
            ->where('reason', AssetBlockReason::InspectionOverdue->value)
            ->where('source_type', $assignment->getMorphClass())
            ->where('source_id', $assignment->id)
            ->get()
            ->each(fn (AssetBlock $block) => $this->blocks->release($block, $actor, (string) __('asset_compliance.assignment.block_released')));
    }

    /**
     * Prüfung erfassen (MVP-286/287): unveränderbares Ereignis mit
     * Ergebniszeilen (Grenzwert-Snapshot), Messwerten und optionalem
     * Zertifikat; aktualisiert Fälligkeit und wendet die Folgeentscheidung
     * an (MVP-289).
     *
     * @param array<string, mixed> $data
     */
    public function recordInspection(AssetComplianceAssignment $assignment, User $actor, array $data): AssetInspectionEvent {
        return DB::transaction(function () use ($assignment, $actor, $data): AssetInspectionEvent {
            $asset = $assignment->asset()->firstOrFail();
            $profile = $assignment->profile()->firstOrFail();
            $result = $data['result'] instanceof AssetInspectionResult
                ? $data['result']
                : AssetInspectionResult::from((string) $data['result']);

            if ($profile->requires_certificate && $result->isPassed() && empty($data['certificate'])) {
                throw new \InvalidArgumentException((string) __('Dieses Prüfprofil verlangt einen Zertifikatsnachweis.'));
            }

            $performedAt = isset($data['performed_at'])
                ? \Illuminate\Support\Carbon::parse((string) $data['performed_at'])
                : now();

            $validUntil = $result->isPassed()
                ? ($data['valid_until'] ?? $performedAt->copy()->addMonthsNoOverflow($assignment->intervalMonths())->toDateString())
                : null;

            $event = AssetInspectionEvent::query()->create([
                'organization_id' => $assignment->organization_id,
                'asset_inspection_schedule_id' => $data['schedule_id'] ?? null,
                'asset_compliance_assignment_id' => $assignment->id,
                'asset_id' => $asset->id,
                'performed_at' => $performedAt,
                'performed_by_user_id' => $actor->id,
                'external_inspector_name' => $data['external_inspector_name'] ?? null,
                'result' => $result->value,
                'valid_until' => $validUntil,
                'checklist' => $data['checklist'] ?? null,
                'signature_name' => $data['signature_name'] ?? null,
                'signed_at' => ! empty($data['signature_name']) ? now() : null,
                'note' => $data['note'] ?? null,
                'supersedes_id' => $data['supersedes_id'] ?? null,
                // Prüfkosten (MVP-291; Vollaudit 2026-07, M33).
                'cost' => $data['cost'] ?? null,
            ]);

            // Ergebniszeilen: Grenzwerte der Anforderungen als P2-Snapshot.
            $requirements = $profile->requirements()->get()->keyBy('id');
            foreach ((array) ($data['results'] ?? []) as $line) {
                if (! is_array($line)) {
                    continue;
                }

                $requirement = isset($line['requirement_id']) ? $requirements->get((int) $line['requirement_id']) : null;
                $value = isset($line['value']) && $line['value'] !== '' ? (float) $line['value'] : null;
                $min = $requirement?->limit_min !== null ? (float) $requirement->limit_min : null;
                $max = $requirement?->limit_max !== null ? (float) $requirement->limit_max : null;

                $passed = $value === null
                    || (($min === null || $value >= $min) && ($max === null || $value <= $max));

                $event->results()->create([
                    'organization_id' => $assignment->organization_id,
                    'asset_compliance_requirement_id' => $requirement?->id,
                    'label' => (string) ($line['label'] ?? $requirement->label ?? '—'),
                    'value' => $value,
                    'unit' => $line['unit'] ?? $requirement?->unit,
                    'limit_min' => $min,
                    'limit_max' => $max,
                    'passed' => $passed,
                    'note' => $line['note'] ?? null,
                ]);
            }

            foreach ((array) ($data['measurements'] ?? []) as $measurement) {
                if (! is_array($measurement) || ! isset($measurement['value']) || $measurement['value'] === '') {
                    continue;
                }

                $event->measurements()->create([
                    'organization_id' => $assignment->organization_id,
                    'label' => (string) ($measurement['label'] ?? '—'),
                    'value' => (float) $measurement['value'],
                    'unit' => $measurement['unit'] ?? null,
                    'measured_at' => $measurement['measured_at'] ?? $performedAt,
                ]);
            }

            if (! empty($data['certificate']) && is_array($data['certificate'])) {
                $this->storeCertificate($event, $data['certificate']);
            }

            // Fälligkeit fortschreiben + Termin abschließen.
            if ($result->isPassed()) {
                $assignment->forceFill([
                    'last_done_on' => $performedAt->toDateString(),
                    'next_due_on' => $performedAt->copy()->addMonthsNoOverflow($assignment->intervalMonths())->toDateString(),
                ])->save();
            }

            if (isset($data['schedule_id'])) {
                AssetInspectionSchedule::query()->whereKey((int) $data['schedule_id'])
                    ->first()?->forceFill(['status' => AssetInspectionScheduleStatus::Done->value])->save();
            }

            $this->applyFollowUp($assignment, $asset, $actor, $event, (string) ($data['follow_up'] ?? 'none'), $data['follow_up_note'] ?? null);
            $this->refreshAssetNextInspection($asset);

            $asset->audit('assetCompliance.inspected', [
                'event_id' => $event->id,
                'result' => $result->value,
                'valid_until' => $validUntil,
            ]);

            return $event;
        });
    }

    /**
     * Abgeleiteter Prüfstatus (MVP-288): Einsatz, Disposition und Verleih
     * lesen dieselbe Bewertung — Sperren kommen aus dem D12-Modell.
     */
    public function statusFor(Asset $asset): AssetComplianceStatus {
        $complianceBlock = AssetBlock::query()
            ->where('asset_id', $asset->id)
            ->active()
            ->whereIn('reason', [AssetBlockReason::InspectionOverdue->value, AssetBlockReason::InspectionFailed->value])
            ->exists();

        if ($complianceBlock) {
            return AssetComplianceStatus::Blocked;
        }

        $assignments = AssetComplianceAssignment::query()
            ->where('asset_id', $asset->id)
            ->active()
            ->with('profile')
            ->get();

        if ($assignments->isEmpty()) {
            return AssetComplianceStatus::NotApplicable;
        }

        if ($assignments->contains(fn (AssetComplianceAssignment $a): bool => $a->isOverdue())) {
            return AssetComplianceStatus::Overdue;
        }

        $latest = AssetInspectionEvent::query()
            ->where('asset_id', $asset->id)
            ->orderByDesc('performed_at')
            ->first();

        if ($latest !== null
            && $latest->result === AssetInspectionResult::PassedWithRestrictions
            && ($latest->valid_until === null || ! Tz::isDayOver($latest->valid_until))) {
            return AssetComplianceStatus::Restricted;
        }

        if ($assignments->contains(fn (AssetComplianceAssignment $a): bool => $a->isDueSoon())) {
            return AssetComplianceStatus::DueSoon;
        }

        return AssetComplianceStatus::Valid;
    }

    /**
     * Fälligkeits-Scan (MVP-285/288): Warnungen ab Vorwarnzeit, Sperren
     * gemäß blocking_mode (sofort bzw. nach Nachfrist) — idempotent.
     */
    public function scanAssignments(Organization $organization): int {
        $sent = 0;
        $this->markMissedSchedules($organization);

        $assignments = AssetComplianceAssignment::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->active()
            ->with(['profile', 'asset', 'responsible'])
            ->get();

        foreach ($assignments as $assignment) {
            $asset = $assignment->asset;
            $profile = $assignment->profile;

            // Außer Betrieb genommene Assets haben keine Prüfpflicht mehr, auch wenn das Modul beim Ausmustern aus war.
            if ($asset === null || $profile === null || ! $asset->isInOperation()) {
                continue;
            }

            if ($assignment->isDueSoon() || $assignment->isOverdue()) {
                $payload = [
                    'title' => (string) __('Prüfung fällig: :profile (:asset)', ['profile' => $profile->name, 'asset' => $asset->name]),
                    'title_key' => 'Prüfung fällig: :profile (:asset)',
                    'title_params' => ['profile' => $profile->name, 'asset' => $asset->name],
                    'message' => (string) __('Fällig am :date.', ['date' => $assignment->next_due_on?->format('d.m.Y') ?? '—']),
                    'message_key' => 'Fällig am :date.',
                    'message_params' => ['date' => $assignment->next_due_on?->toDateString() ?? '—'],
                    'url' => route('asset-compliance.index'),
                ];
                $sent += $this->notifier->notify(NotificationEvent::AssetInspectionDue, $assignment, $assignment->responsible, $payload, dedup: true);
                $sent += $this->notifier->escalateIfDue(NotificationEvent::AssetInspectionDue, $assignment, $payload);
            }

            $this->blockIfOverdue($assignment, $asset, $profile);
        }

        return $sent;
    }

    /**
     * Überfälligkeits-Sperren eines Assets synchron nachziehen (Feature 138):
     * dieselbe Entscheidung wie der Fälligkeits-Scan (blocking_mode des
     * Profils), idempotent — Einsatzprüfungen (Fahrzeugreservierung) müssen
     * nicht auf den nächtlichen Lauf warten. Liefert die Zahl neuer Sperren.
     */
    public function syncOverdueBlocks(Asset $asset): int {
        $created = 0;

        $assignments = AssetComplianceAssignment::query()
            ->withoutGlobalScopes()
            ->where('asset_id', $asset->id)
            ->active()
            ->with('profile')
            ->get();

        foreach ($assignments as $assignment) {
            $profile = $assignment->profile;
            if ($profile === null) {
                continue;
            }
            if ($this->blockIfOverdue($assignment, $asset, $profile) !== null) {
                $created++;
            }
        }

        return $created;
    }

    /**
     * Sperre gemäß blocking_mode anlegen, wenn fällig und noch keine
     * Überfälligkeits-Sperre dieser Pflicht aktiv ist (idempotent).
     */
    private function blockIfOverdue(AssetComplianceAssignment $assignment, Asset $asset, AssetComplianceProfile $profile): ?AssetBlock {
        $shouldBlock = match ($profile->blocking_mode) {
            \App\Enums\AssetCompliance\AssetComplianceBlockMode::BlockImmediately => $assignment->isOverdue(),
            \App\Enums\AssetCompliance\AssetComplianceBlockMode::BlockAfterGrace => $assignment->isPastGrace(),
            default => false,
        };

        if (! $shouldBlock || $this->hasActiveBlockFor($assignment)) {
            return null;
        }

        return $this->blocks->block(
            $asset,
            AssetBlockReason::InspectionOverdue,
            null,
            (string) __('Prüfung ":profile" überfällig seit :date.', ['profile' => $profile->name, 'date' => $assignment->next_due_on?->format('d.m.Y') ?? '—']),
            $assignment,
        );
    }

    /**
     * Asset-Spiegel: frühester Prüftermin aller aktiven Pflichten →
     * assets.next_inspection_on (Anzeige + bestehende Fälligkeits-Gates).
     */
    public function refreshAssetNextInspection(Asset $asset): void {
        $earliest = AssetComplianceAssignment::query()
            ->where('asset_id', $asset->id)
            ->active()
            ->whereNotNull('next_due_on')
            ->orderBy('next_due_on')
            ->value('next_due_on');

        $asset->forceFill(['next_inspection_on' => $earliest])->saveQuietly();
        app(\App\Services\Asset\AssetHealthService::class)->sync($asset);
    }

    /**
     * Abweichungs-/Maßnahmenpfad (MVP-289): Sperre/Reparatur über das
     * gemeinsame Modell, Streit über Claims, Aussonderung dokumentiert.
     */
    private function applyFollowUp(AssetComplianceAssignment $assignment, Asset $asset, User $actor, AssetInspectionEvent $event, string $followUp, ?string $note): void {
        // Bestandene Prüfung hebt prüfungsbedingte Sperren auf.
        if ($event->result->isPassed() && $followUp === 'none') {
            AssetBlock::query()
                ->where('asset_id', $asset->id)
                ->active()
                ->whereIn('reason', [AssetBlockReason::InspectionOverdue->value, AssetBlockReason::InspectionFailed->value])
                ->get()
                ->each(fn (AssetBlock $block) => $this->blocks->release($block, $actor, (string) __('Prüfung bestanden (Ereignis #:id).', ['id' => $event->id])));

            return;
        }

        switch ($followUp) {
            case 'block':
            case 'repair':
            case 'recalibration':
                $this->blocks->block($asset, AssetBlockReason::InspectionFailed, $actor, $note ?? $event->note, $event);
                break;

            case 'restricted':
                $asset->audit('assetCompliance.restrictedUse', ['event_id' => $event->id, 'note' => $note]);
                break;

            case 'decommission':
                $this->blocks->block($asset, AssetBlockReason::Other, $actor, $note ?? (string) __('Aussonderung nach Prüfung.'), $event);
                $asset->audit('assetCompliance.decommissionRequested', ['event_id' => $event->id]);
                break;

            case 'claim':
                $this->escalateToClaim($asset, $actor, $event, $note);
                break;

            default:
                if (! $event->result->isPassed()) {
                    // Nicht bestanden ohne explizite Maßnahme → Sperre
                    // (keine automatische Freigabe, MVP-Abgrenzung).
                    $this->blocks->block($asset, AssetBlockReason::InspectionFailed, $actor, $note ?? $event->note, $event);
                }
        }
    }

    private function escalateToClaim(Asset $asset, User $actor, AssetInspectionEvent $event, ?string $note): void {
        if (! app(\App\Services\Licensing\FeatureFlagResolver::class)->isEnabled('module.claims')) {
            return;
        }

        $claim = app(\App\Services\Claims\Contracts\ClaimIntake::class)->open(
            Organization::query()->findOrFail($event->organization_id),
            $actor,
            [
                'title' => (string) __('Prüfabweichung: :asset', ['asset' => $asset->name]),
                'description' => trim(($note ?? '') . "\n" . ($event->note ?? '')),
                'asset_id' => $asset->id,
            ],
        );

        \App\Models\Claims\ClaimCaseLink::query()->create([
            'organization_id' => $event->organization_id,
            'claim_case_id' => $claim->id,
            'linkable_type' => $event->getMorphClass(),
            'linkable_id' => $event->id,
            'role' => 'source',
            'note' => (string) __('Aus Prüfprotokoll übergeben'),
            'created_by' => $actor->id,
        ]);

        $asset->audit('assetCompliance.claimOpened', ['claim' => $claim->number, 'event_id' => $event->id]);
    }

    /** @param array<string, mixed> $certificate */
    private function storeCertificate(AssetInspectionEvent $event, array $certificate): AssetCalibrationCertificate {
        return AssetCalibrationCertificate::query()->create([
            'organization_id' => $event->organization_id,
            'asset_inspection_event_id' => $event->id,
            'certificate_no' => (string) ($certificate['certificate_no'] ?? ''),
            'issuer' => (string) ($certificate['issuer'] ?? ''),
            'issued_on' => $certificate['issued_on'] ?? Tz::today($event->organization)->toDateString(),
            'valid_until' => $certificate['valid_until'] ?? null,
            'measurement_range' => $certificate['measurement_range'] ?? null,
            'tolerance' => $certificate['tolerance'] ?? null,
            'document_id' => $certificate['document_id'] ?? null,
            'sha256' => $certificate['sha256'] ?? null,
            'note' => $certificate['note'] ?? null,
        ]);
    }

    private function hasActiveBlockFor(AssetComplianceAssignment $assignment): bool {
        return AssetBlock::query()
            ->where('asset_id', $assignment->asset_id)
            ->active()
            ->where('reason', AssetBlockReason::InspectionOverdue->value)
            ->where('source_type', $assignment->getMorphClass())
            ->where('source_id', $assignment->id)
            ->exists();
    }
}
