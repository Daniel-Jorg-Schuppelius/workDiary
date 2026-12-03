<?php
/*
 * Created on   : Fri Jul 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RecruitingService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Applications;

use App\Enums\Applications\{EmployeeDraftStatus, JobApplicationInterviewStatus, JobApplicationStatus};
use App\Enums\Notification\NotificationEvent;
use App\Models\Applications\{EmployeeDraft, JobApplication, JobApplicationInterview, JobApplicationRating, JobPosting};
use App\Models\Platform\{Organization, User};
use App\Services\Fields\FieldDocument;
use App\Services\Notification\NotificationDispatcher;
use App\Settings\SettingsRegistry;
use App\Support\Crypto\BlindIndex;
use App\Support\Tz;
use Illuminate\Support\Facades\{DB, Hash, Log, Storage};
use Illuminate\Support\Str;

/**
 * Bewerbungs-Lifecycle (Feature 068, MVP-190–193): Eingang mit
 * Dublettenprüfung (email_hash), Pipeline-Entscheidungen mit
 * Datenschutzfolgen (Aufbewahrung nach AGG-/Klagefrist, Talentpool nur
 * mit befristeter Einwilligung, Aufnahme daraus nur mit gültiger
 * Einwilligung), Auskunfts-Export, Anonymisierung und kontrollierte
 * Onboarding-Übergabe über den Mitarbeiter-Entwurf (D4).
 */
class RecruitingService {
    /**
     * @param array<string, mixed> $attributes
     * @return array{application: JobApplication, duplicates: int}
     */
    public function intake(array $attributes, User $actor): array {
        $email = trim((string) ($attributes['email'] ?? ''));
        $emailHash = $email !== '' ? JobApplication::hashEmail($email) : null;

        // Dublettenprüfung (MVP-190): Hinweis, NIE Auto-Zusammenführung.
        $duplicates = 0;
        if ($emailHash !== null) {
            $duplicates = JobApplication::query()
                ->where('organization_id', $actor->organization_id)
                ->whereIn('email_hash', BlindIndex::emailCandidates($email))
                ->whereNull('anonymized_at')
                ->count();
        }

        $application = JobApplication::query()->create([
            'organization_id' => (int) $actor->organization_id,
            'job_requisition_id' => $attributes['job_requisition_id'] ?? null,
            'job_posting_id' => $attributes['job_posting_id'] ?? null,
            'candidate_name' => trim((string) ($attributes['candidate_name'] ?? '')) ?: null,
            'email' => $email !== '' ? $email : null,
            'phone' => trim((string) ($attributes['phone'] ?? '')) ?: null,
            'email_hash' => $emailHash,
            'source' => (string) ($attributes['source'] ?? 'other'),
            'status' => JobApplicationStatus::Received,
            'received_at' => now(),
            'notes' => trim((string) ($attributes['notes'] ?? '')) ?: null,
            'responsible_user_id' => $attributes['responsible_user_id'] ?? null,
            'created_by' => $actor->id,
        ]);
        $application->audit('recruiting.application_received', ['duplicates' => $duplicates]);

        return ['application' => $application, 'duplicates' => $duplicates];
    }

    /**
     * Öffentlicher Selbst-Service-Eingang (MVP-437). Anders als {@see intake()}
     * gibt es **keinen fingierten Nutzer**: Organisation, Posting, Quelle und der
     * Datenschutz-Nachweis werden explizit übergeben, `created_by` bleibt null.
     * Die Dubletten-/Hash-/Empty-null-Logik wird bewusst wiederverwendet; das
     * Audit-Ereignis und die interne Benachrichtigung (ohne Bewerber-PII) sind
     * eigenständig.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{application: JobApplication, duplicates: int}
     */
    public function publicIntake(Organization $organization, JobPosting $posting, array $attributes, string $privacyVersion, string $intakeRef): array {
        $email = trim((string) ($attributes['email'] ?? ''));
        $emailHash = $email !== '' ? JobApplication::hashEmail($email) : null;

        $duplicates = 0;
        if ($emailHash !== null) {
            $duplicates = JobApplication::query()
                ->where('organization_id', $organization->id)
                ->whereIn('email_hash', BlindIndex::emailCandidates($email))
                ->whereNull('anonymized_at')
                ->count();
        }

        $responsibleId = $posting->requisition?->responsible_user_id;

        $application = JobApplication::query()->create([
            'organization_id' => $organization->id,
            'job_requisition_id' => $posting->job_requisition_id,
            'job_posting_id' => $posting->id,
            'candidate_name' => trim((string) ($attributes['candidate_name'] ?? '')) ?: null,
            'email' => $email !== '' ? $email : null,
            'phone' => trim((string) ($attributes['phone'] ?? '')) ?: null,
            'email_hash' => $emailHash,
            'source' => 'website',
            'status' => JobApplicationStatus::Received,
            'received_at' => now(),
            'notes' => trim((string) ($attributes['notes'] ?? '')) ?: null,
            'responsible_user_id' => $responsibleId,
            'created_by' => null,
            'privacy_ack_at' => now(),
            'privacy_ack_version' => $privacyVersion,
            'public_intake_ref' => $intakeRef,
        ]);
        $application->audit('recruiting.public_application_received', [
            'duplicates' => $duplicates,
            'posting_id' => $posting->id,
            'source' => 'website',
        ]);

        $this->notifyResponsible($application, $responsibleId);

        return ['application' => $application, 'duplicates' => $duplicates];
    }

    /**
     * Interne Benachrichtigung der verantwortlichen Person — bewusst **ohne**
     * Bewerber-PII/-Unterlagen im Text (nur Verweis auf die Bewerbungsakte).
     */
    private function notifyResponsible(JobApplication $application, ?int $responsibleId): void {
        if ($responsibleId === null) {
            return;
        }
        $responsible = User::query()->find($responsibleId);
        if (! $responsible instanceof User) {
            return;
        }

        app(NotificationDispatcher::class)->notify(
            NotificationEvent::RecruitingApplicationReceived,
            $application,
            $responsible,
            [
                'title' => (string) __('Neue Bewerbung über den Karrierebereich'),
                'message' => (string) __('Es ist eine neue Bewerbung eingegangen. Details in der Bewerbungsakte.'),
                'url' => route('recruiting.applications.show', $application),
            ],
        );
    }

    /** Gespräch planen (MVP-191) — nur in der Pipeline. */
    public function planInterview(JobApplication $application, \DateTimeInterface|string $scheduledAt, string $mode, ?int $interviewerId = null, ?string $notes = null): JobApplicationInterview {
        $this->ensureInPipeline($application);

        $interview = $application->interviews()->create([
            'organization_id' => $application->organization_id,
            'scheduled_at' => $scheduledAt,
            'mode' => $mode,
            'interviewer_id' => $interviewerId,
            'status' => JobApplicationInterviewStatus::Planned,
            'notes' => trim((string) $notes) ?: null,
        ]);
        $application->update(['status' => JobApplicationStatus::InterviewPlanned]);

        return $interview;
    }

    /** Gespräch als geführt dokumentieren (MVP-191) — nur in der Pipeline. */
    public function completeInterview(JobApplication $application, JobApplicationInterview $interview, ?int $rating, ?string $notes): JobApplicationInterview {
        $this->ensureInPipeline($application);

        $interview->update([
            'status' => JobApplicationInterviewStatus::Done,
            'rating' => $rating,
            'notes' => trim((string) $notes) ?: $interview->notes,
        ]);
        $application->update(['status' => JobApplicationStatus::Interviewed]);

        return $interview;
    }

    /**
     * Entscheidung mit Datenschutzfolgen (MVP-191/192): Absage/Rückzug
     * startet die Löschvormerkung; Talentpool verlangt eine ausdrückliche,
     * befristete Einwilligung. Eine Entscheidung ist endgültig.
     */
    public function decide(JobApplication $application, string $decision, ?string $note, User $actor, bool $talentPoolConsent = false): JobApplication {
        if (! in_array($decision, ['offer', 'accepted', 'rejected', 'withdrawn', 'talent_pool'], true)) {
            throw new \RuntimeException((string) __('Ungültige Entscheidung.'));
        }
        if ($application->isAnonymized()) {
            throw new \RuntimeException((string) __('Die Akte ist bereits anonymisiert.'));
        }
        $this->ensureInPipeline($application);

        $changes = ['status' => JobApplicationStatus::from($decision)];

        if (in_array($decision, ['rejected', 'withdrawn'], true)) {
            // AGG §15 Abs. 4 + ArbGG §61b → Praxis-Default 6 Monate,
            // org-konfigurierbar (P1: Frist ist Konfiguration, kein Code).
            $months = max(1, (int) app(SettingsRegistry::class)->effective('applications.rejected_retention_months', Organization::query()->find($application->organization_id))->value);
            $changes['retention_until'] = Tz::today($application->organization)->addMonths($months)->toDateString();
        }

        if ($decision === 'talent_pool') {
            if (! $talentPoolConsent) {
                throw new \RuntimeException((string) __('Talentpool nur mit ausdrücklicher, widerruflicher Einwilligung (Art. 6 Abs. 1 lit. a DSGVO).'));
            }
            $months = (int) config('applications.talent_pool_months', 18);
            $changes['consent_talent_pool_at'] = now();
            $changes['consent_expires_on'] = Tz::today($application->organization)->addMonths($months)->toDateString();
            $changes['retention_until'] = Tz::today($application->organization)->addMonths($months)->toDateString();
        }

        return DB::transaction(function () use ($application, $changes, $decision, $note, $actor): JobApplication {
            $application->update($changes);
            // Offene Gespräche und Terminangebote enden mit der Entscheidung;
            // ein nicht gewählter Link darf danach kein Gespräch mehr planen.
            $interviewsCancelled = $application->interviews()
                ->where('status', JobApplicationInterviewStatus::Planned)
                ->update(['status' => JobApplicationInterviewStatus::Cancelled]);
            $offersExpired = $application->interviewOffers()
                ->whereNull('chosen_at')
                ->where('expires_at', '>', now())
                ->update(['expires_at' => now()]);
            $application->audit('recruiting.application_decided', [
                'decision' => $decision,
                'note' => $note,
                'by' => $actor->id,
                'interviews_cancelled' => $interviewsCancelled,
                'offers_expired' => $offersExpired,
            ]);

            return $application->refresh();
        });
    }

    /**
     * Sonst fiele eine entschiedene Akte in die Pipeline zurück, behielte aber
     * ihre Löschvormerkung und würde trotzdem gelöscht.
     */
    private function ensureInPipeline(JobApplication $application): void {
        if (! $application->status->inPipeline()) {
            throw new \RuntimeException((string) __('Die Akte ist bereits entschieden.'));
        }
    }

    /**
     * Aufnahme aus dem Talentpool — die einzige Ausnahme von „entschieden ist
     * endgültig“. Ohne gültige Einwilligung dürfen die Daten nicht weiter
     * verarbeitet werden. Die Akte beginnt als eingegangene Bewerbung;
     * Löschvormerkung und Einwilligung werden geräumt, die Löschfrist entsteht
     * mit der nächsten Entscheidung neu.
     */
    public function readmit(JobApplication $application, User $actor, ?string $note = null): JobApplication {
        if ($application->isAnonymized()) {
            throw new \RuntimeException((string) __('Die Akte ist bereits anonymisiert.'));
        }
        if ($application->status !== JobApplicationStatus::TalentPool) {
            throw new \RuntimeException((string) __('Nur Akten im Talentpool lassen sich wieder aufnehmen.'));
        }
        if (! $application->hasValidTalentPoolConsent()) {
            throw new \RuntimeException((string) __('Die Talentpool-Einwilligung fehlt oder ist abgelaufen — die Akte kann nicht wieder aufgenommen werden.'));
        }
        $consentExpiresOn = $application->consent_expires_on?->toDateString();

        return DB::transaction(function () use ($application, $actor, $note, $consentExpiresOn): JobApplication {
            $application->update([
                'status' => JobApplicationStatus::Received,
                'retention_until' => null,
                'consent_talent_pool_at' => null,
                'consent_expires_on' => null,
            ]);
            $application->audit('recruiting.application_readmitted', [
                'note' => $note,
                'by' => $actor->id,
                'consent_expires_on' => $consentExpiresOn,
            ]);

            return $application->refresh();
        });
    }

    /**
     * Anonymisierung/Löschung (MVP-192): PII wird entfernt (Crypto-Delete),
     * die Akte bleibt als anonymer Zähler für Auswertungen erhalten.
     */
    public function anonymize(JobApplication $application, User $actor): JobApplication {
        DB::transaction(function () use ($application, $actor): void {
            $application->interviews()->update(['notes' => null]);
            $application->reviews()->update(['comment' => null]);
            $application->ratings()->update(['note' => null]);
            $application->addresses()->delete();
            $application->update([
                'candidate_name' => null,
                'email' => null,
                'phone' => null,
                'email_hash' => null,
                'notes' => null,
                'status' => JobApplicationStatus::Deleted,
                'anonymized_at' => now(),
            ]);
            // Die hochgeladenen Unterlagen (Lebenslauf, Zeugnisse, Lichtbild)
            // tragen den Personenbezug, den die Anonymisierung entfernen soll.
            // Bis zum Sicherheitsaudit 2026-09-13 blieben sie liegen: Name und
            // Mailadresse waren aus der Datenbank verschwunden, die PDF mit
            // Anschrift und Foto lag weiter auf der Platte.
            $deleted = 0;
            foreach ($application->uploads()->get() as $upload) {
                try {
                    Storage::disk((string) ($upload->storage_disk ?: 'local'))->delete((string) $upload->storage_key);
                    $deleted++;
                } catch (\Throwable $e) {
                    Log::warning('recruiting.upload_delete_failed', ['upload' => $upload->getKey(), 'error' => $e->getMessage()]);
                }
                $upload->delete();
            }

            $application->audit('recruiting.application_anonymized', ['by' => $actor->id, 'uploads_deleted' => $deleted]);
        });

        return $application->refresh();
    }

    /**
     * Auskunft/Export (MVP-192, Art. 15 DSGVO): strukturierte Kopie der
     * gespeicherten Bewerberdaten für den Betroffenen.
     *
     * @return array<string, mixed>
     */
    public function export(JobApplication $application): array {
        return [
            'candidate_name' => $application->candidate_name,
            'email' => $application->email,
            'phone' => $application->phone,
            'address' => $application->postalAddress(),
            'source' => $application->source,
            'status' => $application->status->value,
            'received_at' => optional($application->received_at)->toIso8601String(),
            'requisition' => $application->requisition?->title,
            'consent_talent_pool_at' => optional($application->consent_talent_pool_at)->toIso8601String(),
            'consent_expires_on' => optional($application->consent_expires_on)->toDateString(),
            'retention_until' => optional($application->retention_until)->toDateString(),
            'interviews' => $application->interviews->map(fn($interview): array => [
                'scheduled_at' => $interview->scheduled_at->toIso8601String(),
                'mode' => $interview->mode,
                'status' => $interview->status->value,
            ])->all(),
            'documents' => $application->documents->map(fn($doc): array => [
                'label' => $doc->label,
                'document_id' => $doc->document_id,
            ])->all(),
            // Kompetenz-Einschätzungen (MVP-924) sind Angaben zur Person.
            'competency_ratings' => $application->ratings()->with('competency')->get()->map(fn (JobApplicationRating $r): array => [
                'competency' => $r->competency?->name,
                'level' => $r->level,
                'note' => $r->note,
            ])->all(),
        ];
    }

    /**
     * Onboarding-Übergabe (MVP-193, D4): Zusage erzeugt einen
     * Mitarbeiter-ENTWURF — kein Live-User, keine Rollen, kein Login.
     *
     * @param array<int, string> $qualifications
     * @param array<int, string> $checklist
     */
    public function createEmployeeDraft(JobApplication $application, User $actor, array $qualifications = [], array $checklist = []): EmployeeDraft {
        if ($application->status !== JobApplicationStatus::Accepted) {
            throw new \RuntimeException((string) __('Nur zugesagte Bewerbungen werden ins Onboarding übergeben.'));
        }
        if ($application->employeeDraft()->exists()) {
            throw new \RuntimeException((string) __('Für diese Bewerbung existiert bereits ein Mitarbeiter-Entwurf.'));
        }

        $defaultChecklist = $checklist !== [] ? $checklist : [
            (string) __('Arbeitsvertrag unterschrieben abgelegt'),
            (string) __('Arbeitsplatz/Ausstattung vorbereitet'),
            (string) __('Zugänge beantragt (erst am Starttag aktivieren)'),
            (string) __('Erstunterweisung geplant'),
        ];

        $draft = EmployeeDraft::query()->create([
            'organization_id' => $application->organization_id,
            'job_application_id' => $application->id,
            'name' => (string) ($application->candidate_name ?? __('Unbenannt')),
            'email' => $application->email,
            'qualifications' => $qualifications,
            'checklist' => FieldDocument::checklist($defaultChecklist),
            'status' => EmployeeDraftStatus::Draft,
            'created_by' => $actor->id,
        ]);
        $application->audit('recruiting.onboarding_draft_created', ['draft_id' => $draft->id]);

        return $draft;
    }

    /** Entwurf verwerfen (MVP-1517): ohne Einladung endet er nachvollziehbar, ein Konto entsteht nie. */
    public function discardDraft(EmployeeDraft $draft, User $actor): EmployeeDraft {
        return DB::transaction(static function () use ($draft, $actor): EmployeeDraft {
            $locked = EmployeeDraft::query()->whereKey($draft->getKey())->lockForUpdate()->firstOrFail();
            if (! $locked->status->canTransitionTo(EmployeeDraftStatus::Discarded)) {
                throw new \RuntimeException((string) __('Der Entwurf wurde bereits übernommen oder verworfen.'));
            }

            $locked->update(['status' => EmployeeDraftStatus::Discarded]);
            $locked->audit('recruiting.draft_discarded', ['by' => $actor->id]);

            return $locked;
        });
    }

    /**
     * Bewusste Übernahme (D4): löst den bestehenden Invite-Pfad aus —
     * neuer User mit must_change_password + is_new_system, Standardrolle
     * 'user'; SCIM-/Rollenvergabe bleibt Admin-Sache.
     */
    public function inviteFromDraft(EmployeeDraft $draft, User $actor): User {
        if (! $draft->status->canTransitionTo(EmployeeDraftStatus::Invited)) {
            throw new \RuntimeException((string) __('Der Entwurf wurde bereits übernommen oder verworfen.'));
        }
        $email = trim((string) $draft->email);
        if ($email === '') {
            throw new \RuntimeException((string) __('Für die Einladung braucht der Entwurf eine E-Mail-Adresse.'));
        }
        if (User::query()->where('email', $email)->exists()) {
            throw new \RuntimeException((string) __('Ein Konto mit dieser E-Mail existiert bereits.'));
        }

        // Vollaudit 2026-07 (H8): Lizenz-Nutzerlimit auch bei Übernahme aus dem Recruiting.
        app(\App\Services\Licensing\LimitGuard::class)->ensureCanCreateUser(
            \App\Models\Platform\Organization::query()->withoutGlobalScopes()->findOrFail((int) $draft->organization_id),
            $actor,
        );

        return DB::transaction(function () use ($draft, $actor, $email): User {
            $user = User::query()->create([
                'organization_id' => $draft->organization_id,
                'name' => $draft->name,
                'email' => $email,
                'password' => Hash::make(Str::random(40)),
                'must_change_password' => true,
                'is_new_system' => true,
            ]);
            $user->assignRole(\App\Services\Org\OrganizationRoles::named(\App\Enums\User\UserRole::User->value, (int) $draft->organization_id));

            $draft->update(['status' => EmployeeDraftStatus::Invited, 'invited_user_id' => $user->id]);
            $draft->audit('recruiting.draft_invited', ['user_id' => $user->id, 'by' => $actor->id]);

            return $user;
        });
    }
}
