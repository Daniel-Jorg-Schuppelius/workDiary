<?php
/*
 * Created on   : Fri Jul 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : JobApplication.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Applications;

use App\Enums\Applications\JobApplicationStatus;
use App\Models\Concerns\{Auditable, BelongsToOrganization, HasContactAndBankDetails, HasSqid};
use App\Models\Contracts\ContactDetailsHolder;
use App\Models\Platform\User;
use App\Support\Crypto\BlindIndex;
use App\Support\Tz;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany, HasOne, MorphMany};

/**
 * Bewerbungsakte (Feature 068, MVP-190): Kandidaten-PII verschlüsselt at
 * rest (Feature 016), Dubletten-Lookup über email_hash, eigener
 * Rechtebereich (recruiting.*) — KEINE Mitarbeiterstammdaten bis zur
 * kontrollierten Überführung (EmployeeDraft).
 *
 * @property int $id
 * @property int $organization_id
 * @property int|null $job_requisition_id
 * @property int|null $job_posting_id
 * @property string|null $candidate_name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $email_hash
 * @property string $source
 * @property JobApplicationStatus $status
 * @property \Illuminate\Support\Carbon|null $received_at
 * @property \Illuminate\Support\Carbon|null $consent_talent_pool_at
 * @property \Illuminate\Support\Carbon|null $consent_expires_on
 * @property \Illuminate\Support\Carbon|null $retention_until
 * @property string|null $notes
 * @property int|null $responsible_user_id
 * @property \Illuminate\Support\Carbon|null $anonymized_at
 * @property int|null $created_by
 * @property \Illuminate\Support\Carbon|null $privacy_ack_at
 * @property string|null $privacy_ack_version
 * @property string|null $public_intake_ref
 */
#[Hidden(['candidate_name', 'email', 'phone', 'notes', 'email_hash'])]
class JobApplication extends Model implements ContactDetailsHolder {
    use Auditable;
    use BelongsToOrganization;
    use HasContactAndBankDetails;
    use HasSqid;

    protected $fillable = [
        'organization_id', 'job_requisition_id', 'job_posting_id',
        'candidate_name', 'email', 'phone', 'email_hash', 'source', 'status',
        'received_at', 'consent_talent_pool_at', 'consent_expires_on',
        'retention_until', 'notes', 'responsible_user_id', 'anonymized_at',
        'created_by',
        // MVP-437: öffentlicher Selbst-Service.
        'privacy_ack_at', 'privacy_ack_version', 'public_intake_ref',
    ];

    /** @var array<string, string> */
    protected $casts = [
        // PII verschlüsselt (APP_KEY); leere Strings IMMER als NULL speichern
        // (leerer encrypted-String → "payload invalid" beim Lesen).
        'candidate_name' => 'encrypted',
        'email' => 'encrypted',
        'phone' => 'encrypted',
        'notes' => 'encrypted',
        'status' => JobApplicationStatus::class,
        'received_at' => 'datetime',
        'consent_talent_pool_at' => 'datetime',
        'consent_expires_on' => 'date',
        'retention_until' => 'date',
        'anonymized_at' => 'datetime',
        'privacy_ack_at' => 'datetime',
    ];

    /** Deterministischer Lookup-Hash für die Dublettenprüfung (MVP-190). */
    public static function hashEmail(string $email): string {
        return (string) BlindIndex::ofEmail($email);
    }

    /** @return BelongsTo<JobRequisition, $this> */
    public function requisition(): BelongsTo {
        return $this->belongsTo(JobRequisition::class, 'job_requisition_id');
    }

    /** @return BelongsTo<JobPosting, $this> */
    public function posting(): BelongsTo {
        return $this->belongsTo(JobPosting::class, 'job_posting_id');
    }

    /** @return HasMany<JobApplicationDocument, $this> */
    public function documents(): HasMany {
        return $this->hasMany(JobApplicationDocument::class, 'job_application_id');
    }

    /**
     * Dateien aus dem Karriereportal (Lebenslauf, Zeugnisse, Lichtbild).
     *
     * @return HasMany<JobApplicationUpload, $this>
     */
    public function uploads(): HasMany {
        return $this->hasMany(JobApplicationUpload::class, 'job_application_id');
    }

    /** @return HasMany<JobApplicationInterview, $this> */
    public function interviews(): HasMany {
        return $this->hasMany(JobApplicationInterview::class, 'job_application_id')->orderBy('scheduled_at');
    }

    /**
     * Terminangebote an den Bewerber (MVP-925).
     *
     * @return HasMany<JobInterviewOffer, $this>
     */
    public function interviewOffers(): HasMany {
        return $this->hasMany(JobInterviewOffer::class, 'job_application_id');
    }

    /** @return HasMany<JobApplicationReview, $this> */
    public function reviews(): HasMany {
        return $this->hasMany(JobApplicationReview::class, 'job_application_id');
    }

    /** @return MorphMany<ApplicationContractNegotiation, $this> */
    public function negotiations(): MorphMany {
        return $this->morphMany(ApplicationContractNegotiation::class, 'negotiable');
    }

    /** @return HasOne<EmployeeDraft, $this> */
    public function employeeDraft(): HasOne {
        return $this->hasOne(EmployeeDraft::class, 'job_application_id');
    }

    /** @return BelongsTo<User, $this> */
    public function responsible(): BelongsTo {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }

    public function isAnonymized(): bool {
        return $this->anonymized_at !== null;
    }

    /**
     * Die Talentpool-Einwilligung trägt die Verarbeitung bis einschließlich
     * ihres Ablauftags; ohne sie darf die Akte nicht wieder aufgenommen werden.
     */
    public function hasValidTalentPoolConsent(): bool {
        return $this->consent_talent_pool_at !== null
            && $this->consent_expires_on !== null
            && ! Tz::isDayOver($this->consent_expires_on);
    }

    /**
     * Kompetenz-Einschätzungen (MVP-924).
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<JobApplicationRating, $this>
     */
    public function ratings(): \Illuminate\Database\Eloquent\Relations\HasMany {
        return $this->hasMany(JobApplicationRating::class);
    }
}
