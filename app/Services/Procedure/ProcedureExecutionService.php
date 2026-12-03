<?php
/*
 * Created on   : Tue Jun 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ProcedureExecutionService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Services\Procedure;

use App\Enums\Procedure\{ProcedureRiskLevel, ProcedureRunEventType, ProcedureRunStatus, ProcedureStepRunStatus, ProcedureStepType};
use App\Events\Procedure\ProcedureRunProgressed;
use App\Exceptions\{AssetNotUsableException, ProcedureDeviationValidationException, ProcedureRunIncompleteException, ProcedureStepBlockedException};
use App\Models\Asset\Asset;
use App\Models\Diary\DiaryEntry;
use App\Models\Platform\User;
use App\Models\Procedure\{ProcedureBackupProof, ProcedureRun, ProcedureRunEvent, ProcedureStepDef, ProcedureStepRun, ProcedureTemplate, ProcedureTemplateVersion};
use App\Services\Asset\AssetUsageGuard;
use App\Support\Tz;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Pflicht- und Reihenfolgelogik fuer Prozedurlaeufe (MVP-026).
 *
 * `canExecute()` blockt Schritte, deren blockierende Vorgaenger noch
 * offen sind oder deren Rolle/Vier-Augen-Anforderung fehlt. Ein Run
 * kann nur abgeschlossen werden, wenn alle Pflichtschritte einen
 * finalen Status haben.
 */
class ProcedureExecutionService {
    // Zentraler Event-Schreiber (Vollaudit 2026-07, N38); der Null-Guard mit
    // Wurf-Semantik bleibt hier bewusst erhalten (Pflicht-Run).
    use \App\Services\Procedure\Concerns\RecordsProcedureRunEvents;

    /** Kontext der Asset-Sperre; eine Ausnahmefreigabe für „procedure“ lässt den Start zu. */
    public const string ASSET_CONTEXT = 'procedure';

    public const string REASON_CRITICAL_SECOND_PERSON = 'criticalSecondPersonMissing';

    public function __construct(
        private readonly ProcedureTemplateService $templates,
        private readonly BackupProofService $backups,
        private readonly SecondPersonGate $secondPerson,
        private readonly DeviationRecorder $deviations,
        private readonly StepQualificationCheck $qualifications,
        private readonly AssetUsageGuard $assetGuard,
    ) {}

    /**
     * Startet einen Run auf Basis der aktuell gueltigen Version der
     * Vorlage (gefroren) und erzeugt fuer jeden Schritt einen
     * pending Step-Run. An einem gesperrten Asset startet nur eine Version,
     * die das ausdrücklich erlaubt (`allow_blocked`).
     *
     * @throws AssetNotUsableException
     * @throws \RuntimeException ohne veröffentlichte Version
     */
    public function start(ProcedureTemplate $template, Model $subject, User $actor, ?User $assignee = null): ProcedureRun {
        $version = $this->templates->currentVersionFor($template);
        if (! $version instanceof ProcedureTemplateVersion) {
            throw new \RuntimeException(sprintf(
                'Procedure template #%d has no published version at %s.',
                $template->id,
                Tz::today()->toDateString(),
            ));
        }

        // Am Auftrag gilt die Sperre des Auftrags-Assets genauso (asset-sperrstatus §4).
        $asset = $subject instanceof DiaryEntry ? $subject->asset : $subject;
        if ($asset instanceof Asset && ! $version->allow_blocked) {
            $this->assetGuard->ensureUsable($asset, self::ASSET_CONTEXT);
        }

        return DB::transaction(function () use ($template, $version, $subject, $actor, $assignee) {
            $run = new ProcedureRun([
                'procedure_template_version_id' => $version->id,
                'subject_type' => $subject->getMorphClass(),
                'subject_id' => (int) $subject->getKey(),
                'status' => ProcedureRunStatus::Open->value,
                'assigned_user_id' => $assignee?->id,
                'started_at' => now(),
                'created_by_user_id' => $actor->id,
            ]);
            $run->organization_id = $template->organization_id;
            $run->save();

            foreach ($version->steps as $stepDef) {
                ProcedureStepRun::query()->create([
                    'procedure_run_id' => $run->id,
                    'procedure_step_def_id' => $stepDef->id,
                    'status' => ProcedureStepRunStatus::Pending->value,
                ]);
            }

            $this->recordEvent($run, ProcedureRunEventType::RunStarted, $actor, null, [
                'procedure_template_version_id' => $version->id,
            ]);

            return $run->refresh();
        });
    }

    /**
     * Pruefung der Sperr-Logik aus MVP-026 §3. Wirft eine Exception
     * mit konkretem `reason`; Aufrufer koennen die Pruefung auch
     * defensiv via {@see blockReasonFor()} abfragen.
     */
    public function canExecute(ProcedureStepRun $stepRun, ?User $actor = null): bool {
        $reason = $this->blockReasonFor($stepRun, $actor);
        if ($reason !== null) {
            throw ProcedureStepBlockedException::for($reason, $stepRun);
        }

        return true;
    }

    public function blockReasonFor(ProcedureStepRun $stepRun, ?User $actor = null): ?string {
        $run = $stepRun->run;
        if (! $run instanceof ProcedureRun || ! $run->status->isActive()) {
            return ProcedureStepBlockedException::REASON_RUN_NOT_ACTIVE;
        }

        if ($stepRun->status->isFinal()) {
            return ProcedureStepBlockedException::REASON_STEP_ALREADY_FINAL;
        }

        $def = $stepRun->stepDef;
        if (! $def instanceof ProcedureStepDef) {
            return ProcedureStepBlockedException::REASON_PREVIOUS_STEP_INCOMPLETE;
        }

        if ($this->hasOpenBlockingPredecessor($run, $def)) {
            return ProcedureStepBlockedException::REASON_PREVIOUS_STEP_INCOMPLETE;
        }

        if ($actor !== null && $def->required_role !== null && $def->required_role !== '' && ! $actor->hasRole($def->required_role)) {
            return ProcedureStepBlockedException::REASON_MISSING_ROLE;
        }

        if (
            $actor !== null && $def->required_qualification_code !== null && $def->required_qualification_code !== ''
            && ! $this->qualifications->holds($actor, $def->required_qualification_code, (int) $run->organization_id)
        ) {
            return ProcedureStepBlockedException::REASON_MISSING_QUALIFICATION;
        }

        if ($this->secondPerson->requiresSecondPerson($stepRun)) {
            if ($stepRun->second_person_user_id === null || $stepRun->second_person_signed_at === null) {
                return ProcedureStepBlockedException::REASON_SECOND_PERSON_REQUIRED;
            }
        }

        $config = is_array($def->config) ? $def->config : [];

        if ($def->step_type === ProcedureStepType::Backup) {
            $proof = ProcedureBackupProof::query()
                ->where('procedure_step_run_id', $stepRun->id)
                ->first();
            if (! $proof instanceof ProcedureBackupProof || ! $proof->verified) {
                return ProcedureStepBlockedException::REASON_BACKUP_NOT_VERIFIED;
            }
        }

        if (! empty($config['requires_prior_backup'])) {
            $maxAge = (int) ($config['prior_backup_max_age_minutes'] ?? 0);
            if (! $this->backups->priorBackupValid($stepRun, $maxAge)) {
                return ProcedureStepBlockedException::REASON_PRIOR_BACKUP_MISSING;
            }
        }

        // Laufender Warteschritt (MVP-064) darf auch über den allgemeinen Pfad nicht vorzeitig enden
        // (Neuladen/anderer Client umgeht das nicht); vorzeitige Fortsetzung nur auditiert via WaitStepService.
        if ($stepRun->status === ProcedureStepRunStatus::Blocked
            && $stepRun->wait_until !== null
            && Carbon::now()->lessThan($stepRun->wait_until)) {
            return ProcedureStepBlockedException::REASON_WAIT_NOT_ELAPSED;
        }

        return null;
    }

    /**
     * Setzt einen Schritt auf einen finalen Status (oder
     * uebersteuert pending → blocked / pending). Validiert
     * vorab via {@see canExecute()}. Abweichungen an einem gesperrten
     * Schritt erfasst der {@see DeviationRecorder}.
     *
     * @param  array<string, mixed>  $payload
     */
    public function execute(ProcedureStepRun $stepRun, User $actor, ProcedureStepRunStatus $target, array $payload = []): ProcedureStepRun {
        if (! $target->isFinal()) {
            throw new \InvalidArgumentException('Target status must be a final step-run status.');
        }

        if ($target === ProcedureStepRunStatus::Done) {
            $this->secondPerson->ensure($stepRun, $actor);
        }

        $this->canExecute($stepRun, $actor);

        return DB::transaction(function () use ($stepRun, $actor, $target, $payload) {
            $stepRun->status = $target;
            $stepRun->executed_by_user_id = $actor->id;
            $stepRun->executed_at = now();
            if (array_key_exists('value_json', $payload)) {
                /** @var array<string, mixed>|null $value */
                $value = $payload['value_json'];
                $stepRun->value_json = $value;
            }
            if (array_key_exists('note', $payload)) {
                $stepRun->note = $payload['note'] !== null ? (string) $payload['note'] : null;
            }
            if (array_key_exists('proof_attachment_id', $payload)) {
                $stepRun->proof_attachment_id = $payload['proof_attachment_id'] !== null ? (int) $payload['proof_attachment_id'] : null;
            }
            $stepRun->save();

            $run = $stepRun->run;
            if ($run instanceof ProcedureRun && $run->status === ProcedureRunStatus::Open) {
                $run->status = ProcedureRunStatus::InProgress;
                $run->save();
            }

            $eventType = match ($target) {
                ProcedureStepRunStatus::Done, ProcedureStepRunStatus::NA => ProcedureRunEventType::StepCompleted,
                ProcedureStepRunStatus::Failed => ProcedureRunEventType::StepFailed,
                ProcedureStepRunStatus::Deviated => ProcedureRunEventType::StepDeviated,
                default => ProcedureRunEventType::StepCompleted,
            };

            $this->recordEvent(
                $stepRun->run,
                $eventType,
                $actor,
                $stepRun,
                ['status' => $target->value],
            );
            $this->announceProgress($stepRun, $actor);

            return $stepRun->refresh();
        });
    }

    /**
     * Schliesst einen Run ab. Wirft {@see ProcedureRunIncompleteException},
     * wenn Pflichtschritte offen sind oder einem kritischen Lauf die
     * Vier-Augen-Freigabe fehlt, und {@see ProcedureDeviationValidationException}
     * bei einer kritischen Abweichung ohne Entscheidung.
     */
    public function completeRun(ProcedureRun $run, User $actor): ProcedureRun {
        $missing = $this->missingRequiredStepRuns($run);
        if ($missing !== []) {
            $this->recordEvent($run, ProcedureRunEventType::RunCompletionRejected, $actor, null, [
                'missing_step_run_ids' => $missing,
            ]);
            throw new ProcedureRunIncompleteException($run, $missing);
        }

        $blockingDeviations = $this->deviations->blockingDeviationIdsFor($run);
        if ($blockingDeviations !== []) {
            $this->recordEvent($run, ProcedureRunEventType::RunCompletionRejected, $actor, null, [
                'reason' => 'criticalDeviationOpen',
                'deviation_ids' => $blockingDeviations,
            ]);
            throw ProcedureDeviationValidationException::criticalOpen();
        }

        if ($this->lacksCriticalSecondPerson($run)) {
            $this->recordEvent($run, ProcedureRunEventType::RunCompletionRejected, $actor, null, [
                'reason' => self::REASON_CRITICAL_SECOND_PERSON,
            ]);
            throw new ProcedureRunIncompleteException($run, [], self::REASON_CRITICAL_SECOND_PERSON);
        }

        return DB::transaction(function () use ($run, $actor) {
            $run->status = ProcedureRunStatus::Completed;
            $run->completed_at = now();
            $run->save();

            $this->recordEvent($run, ProcedureRunEventType::RunCompleted, $actor, null, null);
            ProcedureRunProgressed::dispatch($run, $actor);

            return $run->refresh();
        });
    }

    /**
     * Kritische Vorlage: der Abschluss braucht mindestens einen erledigten,
     * gegengezeichneten Vier-Augen-Schritt. Altversionen ganz ohne solchen
     * Schritt (vor der Veröffentlichungsprüfung entstanden) könnten das nie
     * erfüllen und bleiben abschließbar, bis eine neue Version sie ablöst.
     */
    public function lacksCriticalSecondPerson(ProcedureRun $run): bool {
        if ($run->templateVersion?->risk_level !== ProcedureRiskLevel::Critical) {
            return false;
        }

        $stepRuns = $run->stepRuns()->with('stepDef')->get();
        if (! $stepRuns->contains(fn (ProcedureStepRun $stepRun): bool => $this->secondPerson->requiresSecondPerson($stepRun))) {
            return false;
        }

        foreach ($stepRuns as $stepRun) {
            if (
                $stepRun->status === ProcedureStepRunStatus::Done
                && $stepRun->second_person_signed_at !== null
                && $this->secondPerson->requiresSecondPerson($stepRun)
            ) {
                return false;
            }
        }

        return true;
    }

    public function abort(ProcedureRun $run, User $actor, ?string $reason = null): ProcedureRun {
        return DB::transaction(function () use ($run, $actor, $reason) {
            $run->status = ProcedureRunStatus::Aborted;
            $run->aborted_at = now();
            $run->abort_reason = $reason;
            $run->save();

            $this->recordEvent($run, ProcedureRunEventType::RunAborted, $actor, null, [
                'reason' => $reason,
            ]);
            ProcedureRunProgressed::dispatch($run, $actor);

            return $run->refresh();
        });
    }

    /**
     * Liefert die IDs offener Pflicht-Step-Runs (leer => alle final).
     * Durch Bedingung (config.depends_on) entfallene Schritte gelten als
     * nicht anwendbar (N/A) und blockieren den Abschluss nicht (W5.3).
     *
     * @return list<int>
     */
    public function missingRequiredStepRuns(ProcedureRun $run): array {
        $stepRuns = $run->stepRuns()->with('stepDef')->get();
        $byCode = $this->indexByStepCode($stepRuns);

        $missing = [];
        foreach ($stepRuns as $stepRun) {
            $def = $stepRun->stepDef;
            if (! $def instanceof ProcedureStepDef) {
                continue;
            }
            if (! $this->isStepApplicable($stepRun, $byCode)) {
                continue; // N/A per Bedingung → keine Pflicht.
            }
            if ($def->required && ! $stepRun->status->isFinal()) {
                $missing[] = (int) $stepRun->id;
            }
        }

        return $missing;
    }

    /**
     * Wertet die optionale Bedingung (config.depends_on) eines Schritts gegen
     * den erfassten Wert des Bezugsschritts aus — EINE Quelle der Wahrheit für
     * UI (Anzeige als N/A) und Execution-Kern (Pflicht/Reihenfolge, W5.3).
     * Ohne Bedingung ist der Schritt immer anwendbar.
     *
     * @param  array<string, ProcedureStepRun>|null  $valuesByStepCode  Step-Runs des Laufs je Schritt-Code; null = aus dem Lauf laden
     */
    public function isStepApplicable(ProcedureStepRun $stepRun, ?array $valuesByStepCode = null): bool {
        $dependsCode = data_get($stepRun->stepDef?->config, 'depends_on.step_code');
        if (! is_string($dependsCode) || $dependsCode === '') {
            return true;
        }

        if ($valuesByStepCode === null) {
            $run = $stepRun->run;
            $valuesByStepCode = $run instanceof ProcedureRun
                ? $this->indexByStepCode($run->stepRuns()->with('stepDef')->get())
                : [];
        }

        $reference = $valuesByStepCode[$dependsCode] ?? null;
        if (! $reference instanceof ProcedureStepRun) {
            return true; // Bezugsschritt unbekannt → nicht künstlich blockieren.
        }

        $equals = data_get($stepRun->stepDef?->config, 'depends_on.equals');
        if ($equals === null || $equals === '') {
            // Reine Existenzbedingung: Bezugsschritt muss erledigt sein.
            return $reference->status === ProcedureStepRunStatus::Done;
        }

        return (string) data_get($reference->value_json, 'value') === (string) $equals;
    }

    private function hasOpenBlockingPredecessor(ProcedureRun $run, ProcedureStepDef $def): bool {
        $stepRuns = ProcedureStepRun::query()
            ->where('procedure_run_id', $run->id)
            ->with('stepDef')
            ->get();
        $byCode = $this->indexByStepCode($stepRuns);

        foreach ($stepRuns as $stepRun) {
            $prevDef = $stepRun->stepDef;
            if (! $prevDef instanceof ProcedureStepDef) {
                continue;
            }
            if ((int) $prevDef->procedure_template_version_id !== (int) $def->procedure_template_version_id
                || ! $prevDef->blocking
                || $prevDef->sort_order >= $def->sort_order) {
                continue;
            }
            if (! $this->isStepApplicable($stepRun, $byCode)) {
                continue; // Durch Bedingung entfallene Vorgänger (N/A) sperren nicht.
            }
            if (! $stepRun->status->isFinal()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Indiziert Step-Runs nach Schritt-Code (Basis der Bedingungs-Auswertung).
     *
     * @param  iterable<int, ProcedureStepRun>  $stepRuns
     * @return array<string, ProcedureStepRun>
     */
    private function indexByStepCode(iterable $stepRuns): array {
        $map = [];
        foreach ($stepRuns as $stepRun) {
            $code = (string) ($stepRun->stepDef->code ?? '');
            if ($code !== '') {
                $map[$code] = $stepRun;
            }
        }

        return $map;
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    private function recordEvent(?ProcedureRun $run, ProcedureRunEventType $type, ?User $actor, ?ProcedureStepRun $stepRun, ?array $payload): ProcedureRunEvent {
        if (! $run instanceof ProcedureRun) {
            throw new \RuntimeException('Cannot record event without a parent run.');
        }

        return $this->recordRunEvent($run, $type, $actor, $stepRun, $payload);
    }
}
