<?php
/*
 * Created on   : Tue Aug 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : Lead.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Sales;

use App\Casts\FieldDocumentCast;
use App\Enums\Sales\{LeadSource, LeadStatus};
use App\Models\Communication\CommunicationNote;
use App\Models\Concerns\{Auditable, BelongsToOrganization, HasAttachments, HasContactAndBankDetails, HasCustomFields, HasSqid, HasStructuredContactName, HasTags};
use App\Models\Contracts\{ContactDetailsHolder, ContactNameHolder, CustomFieldSubject};
use App\Models\Customer\Customer;
use App\Models\Platform\{Team, User};
use App\Services\Fields\FieldDocument;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, MorphMany};
use Illuminate\Support\Carbon;

/**
 * Lead-Akte (Feature 091): ein Interessent VOR dem Kundenstatus.
 *
 * Kein CRM-Vollprodukt: Qualifizierung läuft über die vorhandenen
 * Kommunikationsnotizen (inkl. Wiedervorlage), die Konvertierung erzeugt nach
 * Dublettenprüfung genau einen Kunden, und nicht konvertierte Leads werden
 * nach Org-Frist anonymisiert — personenbezogene Daten ohne Vertrag haben
 * keinen Anspruch auf Dauer-Aufbewahrung.
 *
 * @property int $id
 * @property int|null $organization_id
 * @property string|null $company
 * @property string|null $contact_name Ansprechpartner zur Anzeige, gebildet aus den Teilen (MVP-1136)
 * @property \App\Enums\Stammdaten\ContactSalutation|null $contact_salutation
 * @property string|null $contact_title
 * @property string|null $contact_first_name
 * @property string|null $contact_middle_names
 * @property string|null $contact_last_name
 * @property string|null $email
 * @property string|null $phone
 * @property LeadSource $source
 * @property string|null $interest
 * @property LeadStatus $status
 * @property string|null $discard_reason
 * @property int|null $responsible_user_id
 * @property int|null $customer_id
 * @property Carbon|null $last_contact_at
 * @property Carbon|null $anonymized_at
 * @property int|null $created_by
 * @property int|null $team_id Zielteam einer Website-Anfrage (Feature 219)
 * @property int|null $web_inquiry_form_id
 * @property FieldDocument|null $inquiry eingefrorene Website-Anfrage: Schema und Werte (Feature 219)
 */
class Lead extends Model implements ContactDetailsHolder, ContactNameHolder, CustomFieldSubject {
    use Auditable {
        auditRedact as private baseAuditRedact;
    }
    use BelongsToOrganization;
    use HasAttachments;
    use HasContactAndBankDetails;
    use HasCustomFields;
    use HasSqid;
    use HasStructuredContactName;
    use HasTags;

    protected $fillable = [
        'organization_id', 'company', 'contact_name', 'contact_salutation', 'contact_title', 'contact_first_name', 'contact_middle_names', 'contact_last_name', 'email', 'phone',
        'source', 'interest', 'status', 'discard_reason',
        'responsible_user_id', 'customer_id', 'last_contact_at',
        'anonymized_at', 'created_by',
        // Website-Anfrage (Feature 219, MVP-2074)
        'team_id', 'web_inquiry_form_id', 'inquiry',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'contact_salutation' => \App\Enums\Stammdaten\ContactSalutation::class,
        'source' => LeadSource::class,
        'status' => LeadStatus::class,
        'last_contact_at' => 'datetime',
        'anonymized_at' => 'datetime',
        'inquiry' => FieldDocumentCast::class,
    ];

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function responsible(): BelongsTo {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo {
        return $this->belongsTo(Team::class);
    }

    /** @return BelongsTo<WebInquiryForm, $this> */
    public function webInquiryForm(): BelongsTo {
        return $this->belongsTo(WebInquiryForm::class);
    }

    /** Aus einem Anfrageformular der Website (Feature 219)? */
    public function isWebInquiry(): bool {
        return $this->web_inquiry_form_id !== null || $this->inquiry !== null;
    }

    /** @return MorphMany<CommunicationNote, $this> */
    public function communicationNotes(): MorphMany {
        return $this->morphMany(CommunicationNote::class, 'notable');
    }

    /** Letzten Kontakt nachziehen (MVP-1612) — nie zurück, ein nachgetragener älterer Kontakt verkürzt die Frist nicht. */
    public function touchContact(?\DateTimeInterface $at = null): void {
        $at = Carbon::instance($at ?? Carbon::now());
        if ($this->last_contact_at === null || $at->gt($this->last_contact_at)) {
            $this->forceFill(['last_contact_at' => $at])->save();
        }
    }

    /** Anzeigename: Firma, sonst Ansprechpartner, sonst Platzhalter. */
    public function displayName(): string {
        return trim((string) ($this->company ?: $this->contact_name)) ?: (string) __('Anonymisierter Lead');
    }

    /**
     * Die Anfrage trägt alles, was der Absender eingegeben hat — das Protokoll
     * vermerkt Änderungen, nicht den Inhalt.
     *
     * @return array<int, string>
     */
    protected function auditRedact(): array {
        return [...$this->baseAuditRedact(), 'inquiry'];
    }

    /**
     * Angebote aus diesem Lead (MVP-1295).
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<Quote, $this>
     */
    public function quotes(): \Illuminate\Database\Eloquent\Relations\HasMany {
        return $this->hasMany(Quote::class);
    }
}
