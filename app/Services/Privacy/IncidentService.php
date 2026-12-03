<?php
/*
 * Created on   : Tue Jun 09 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : IncidentService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Privacy;

use App\Enums\Numbering\NumberScope;
use App\Enums\Privacy\{ControllerRole, IncidentStatus, IncidentType, MeasureStatus};
use App\Models\Customer\Customer;
use App\Models\Platform\{Organization, User};
use App\Models\Privacy\{Incident, Measure};
use App\Services\Numbering\NumberSequenceService;
use App\Support\Tz;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{DB, Storage};

/**
 * Workflow der Datenschutzvorfaelle (Art. 33/34): Anlegen mit per-Fall-Krypto und
 * 72-h-Meldefrist, Risikobewertung, Meldeentscheidung, Meldung, Abschluss sowie
 * Massnahmenverfolgung. Jeder Schritt schreibt ein Ereignis in die Hash-Kette.
 */
class IncidentService {
    public function __construct(private readonly NumberSequenceService $numbers) {}

    public function open(
        Organization $organization,
        IncidentType $type,
        string $summary,
        ?string $affected = null,
        ?Carbon $occurredAt = null,
        ?User $actor = null,
        ControllerRole $controllerRole = ControllerRole::Controller,
        ?string $controllerName = null,
        bool $ownInfrastructureAffected = false,
        ?Customer $controllerCustomer = null,
    ): Incident {
        return DB::transaction(function () use ($organization, $type, $summary, $affected, $occurredAt, $actor, $controllerRole, $controllerName, $ownInfrastructureAffected, $controllerCustomer): Incident {
            $now = Carbon::now();

            $incident = new Incident;
            $incident->organization_id = $organization->id;
            $incident->incident_number = $this->nextNumber($organization, $now);
            $incident->type = $type;
            $incident->status = IncidentStatus::Detected;
            $incident->controller_role = $controllerRole;
            $incident->setAttribute('controller_name', $controllerCustomer?->displayLabel() ?: $controllerName);
            $incident->setAttribute('controller_customer_id', $controllerCustomer?->id);
            $incident->setAttribute('own_infrastructure_affected', $ownInfrastructureAffected);
            $incident->occurred_at = $occurredAt;
            $incident->discovered_at = $now;
            $incident->reported_internally_at = $now;
            $incident->authority_deadline_at = $now->copy()->addHours(72); // Art. 33 Abs. 1
            $incident->setAttribute('created_by', $actor?->id);
            $incident->initializeDek();
            $incident->summary_ciphertext = $summary;
            if ($affected !== null) {
                $incident->affected_ciphertext = $affected;
            }
            $incident->save();

            $this->event($incident, 'opened', $actor, ['type' => $type->value, 'role' => $controllerRole->value]);

            return $incident;
        });
    }

    public function assess(Incident $incident, string $riskLevel, ?string $measures, ?User $actor = null): Incident {
        $incident->risk_level = $riskLevel;
        if ($measures !== null) {
            $incident->measures_ciphertext = $measures;
        }
        $incident->forceFill(['status' => IncidentStatus::Assessing])->save();
        $this->event($incident, 'assessed', $actor, ['risk_level' => $riskLevel]);

        return $incident;
    }

    public function decideNotification(Incident $incident, bool $authority, bool $subjects, ?User $actor = null): Incident {
        $incident->forceFill([
            'notify_authority' => $authority,
            'notify_subjects' => $subjects,
        ])->save();
        $this->event($incident, 'notification_decided', $actor, ['authority' => $authority, 'subjects' => $subjects]);

        return $incident;
    }

    public function markReported(Incident $incident, bool $authority, bool $subjects, ?User $actor = null): Incident {
        $now = Carbon::now();
        $incident->forceFill([
            'status' => IncidentStatus::Reported,
            'authority_notified_at' => $authority ? $now : $incident->getAttribute('authority_notified_at'),
            'subjects_notified_at' => $subjects ? $now : $incident->getAttribute('subjects_notified_at'),
        ])->save();
        $this->event($incident, 'reported', $actor, ['authority' => $authority, 'subjects' => $subjects]);

        return $incident;
    }

    public function recordAuthorityReport(
        Incident $incident,
        string $authorityName,
        ?string $portalUrl,
        ?string $authorityKey,
        string $reportType,
        ?string $reportReference,
        ?string $caseNumber,
        ?Carbon $reportedAt = null,
        ?User $actor = null,
    ): Incident {
        $when = $reportedAt ?? Carbon::now();
        $incident->forceFill([
            'status' => IncidentStatus::Reported,
            'notify_authority' => true,
            'authority_notified_at' => $when,
            'authority_key' => $authorityKey,
            'authority_name' => $authorityName,
            'authority_portal_url' => $portalUrl,
            'authority_report_type' => $reportType,
            'authority_report_reference' => $reportReference,
            'authority_case_number' => $caseNumber,
        ])->save();
        $this->event($incident, 'authority_report_recorded', $actor, [
            'authority' => $authorityName,
            'report_type' => $reportType,
            'report_reference' => $reportReference,
            'case_number' => $caseNumber,
            'reported_at' => $when->toIso8601String(),
        ]);

        return $incident;
    }

    /**
     * AV-Vorfall (Art. 33 Abs. 2): den Verantwortlichen/Kunden informieren – die
     * Behoerdenmeldung obliegt dann dem Kunden. Schreibt Zeitpunkt + Ereignis.
     */
    public function notifyController(Incident $incident, ?Carbon $when = null, ?User $actor = null): Incident {
        $now = $when ?? Carbon::now();
        $incident->forceFill([
            'controller_notified_at' => $now,
            'status' => IncidentStatus::Reported,
        ])->save();
        $this->event($incident, 'controller_notified', $actor, ['controller' => $incident->getAttribute('controller_name')]);

        return $incident;
    }

    public function close(Incident $incident, ?string $lessons, ?User $actor = null): Incident {
        if ($lessons !== null) {
            $incident->lessons_ciphertext = $lessons;
        }
        $incident->forceFill(['status' => IncidentStatus::Closed, 'closed_at' => Carbon::now()])->save();
        $this->event($incident, 'closed', $actor);

        return $incident;
    }

    public function addMeasure(Incident $incident, string $title, ?string $description, ?Carbon $dueAt, ?User $actor = null): Measure {
        $measure = Measure::create([
            'organization_id' => $incident->organization_id,
            'incident_id' => $incident->id,
            'title' => $title,
            'description' => $description,
            'due_at' => $dueAt?->toDateString(),
            'status' => MeasureStatus::Open,
            'created_by' => $actor?->id,
        ]);
        $this->event($incident, 'measure_added', $actor, ['measure_id' => $measure->id]);

        return $measure;
    }

    public function completeMeasure(Measure $measure, ?User $actor = null): Measure {
        $measure->forceFill(['status' => MeasureStatus::Done, 'completed_at' => Carbon::now()])->save();
        $incident = $measure->incident;
        if ($incident !== null) {
            $this->event($incident, 'measure_completed', $actor, ['measure_id' => $measure->id]);
            $this->markContainedWhenMeasuresDone($incident, $actor);
        }

        return $measure;
    }

    /**
     * Sind alle Maßnahmen erledigt, ist der noch nicht gemeldete Vorfall
     * eingedämmt (MVP-1620); Meldung und Abschluss bleiben eigene Schritte.
     */
    private function markContainedWhenMeasuresDone(Incident $incident, ?User $actor): void {
        DB::transaction(function () use ($incident, $actor): void {
            $locked = Incident::query()->whereKey($incident->id)->lockForUpdate()->first();
            if ($locked === null
                || ! in_array($locked->status, [IncidentStatus::Detected, IncidentStatus::Assessing], true)
                || $locked->measures()->where('status', MeasureStatus::Open->value)->exists()) {
                return;
            }
            $locked->forceFill(['status' => IncidentStatus::Contained])->save();
            $incident->setRawAttributes($locked->getAttributes())->syncOriginal();
            $this->event($locked, 'contained', $actor);
        });
    }

    /**
     * Crypto-Shredding nach Ablauf der Aufbewahrung: Sachverhalt, Betroffenes und
     * Maßnahmen sind danach unlesbar, unverschlüsselt abgelegte Nachweise gelöscht.
     */
    public function shred(Incident $incident, ?User $actor = null): Incident {
        foreach ($incident->attachments()->get() as $attachment) {
            Storage::disk('local')->delete((string) $attachment->path);
            $attachment->delete();
        }

        $incident->shredDek();
        $this->event($incident, 'shredded', $actor);

        return $incident;
    }

    /** @param array<string, mixed> $metadata */
    private function event(Incident $incident, string $event, ?User $actor, array $metadata = []): void {
        $incident->record($event, $metadata, $actor, extra: ['actor_type' => $actor instanceof User ? 'staff' : 'system']);
    }

    private function nextNumber(Organization $organization, Carbon $now): string {
        // W1.1: zentraler Nummernkreis (lockForUpdate, reset_per_year) statt
        // race-anfälligem count()+1 — Format bleibt DSV-<Jahr>-0001.
        return $this->numbers->next($organization, NumberScope::PrivacyIncident, Tz::day($now, $organization));
    }
}
