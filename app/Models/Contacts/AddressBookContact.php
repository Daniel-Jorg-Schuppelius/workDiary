<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AddressBookContact.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Contacts;

use App\Enums\Stammdaten\ContactSalutation;
use App\Models\Concerns\{BelongsToOrganization, HasContactAndBankDetails, HasSqid, HasStructuredContactName};
use App\Models\Contracts\{ContactDetailsHolder, ContactNameHolder};
use App\Models\Platform\User;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Eintrag im Adressbuch (Feature 209, MVP-2086). Mit Eigentümer ist er
 * persönlich und nur für diese Person sichtbar, auch nicht für Admins; ohne
 * Eigentümer gehört er zum gemeinsamen Adressbuch der Organisation. Gemeinsam
 * wird ein Kontakt nur durch die Freigabe der Person.
 *
 * Bewusst ohne `Auditable`: das Protokoll lesen Admins, ein persönlicher
 * Kontakt gehört dort nicht hin.
 *
 * @property int $id
 * @property int $organization_id
 * @property int|null $owner_user_id
 * @property Carbon|null $shared_at
 * @property int|null $shared_by
 * @property ContactSalutation|null $contact_salutation
 * @property string|null $contact_title
 * @property string|null $contact_first_name
 * @property string|null $contact_middle_names
 * @property string|null $contact_last_name
 * @property string|null $contact_name
 * @property string|null $company
 * @property string|null $job_title
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $mobile
 * @property string|null $note
 * @property int $version
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class AddressBookContact extends Model implements ContactDetailsHolder, ContactNameHolder {
    use BelongsToOrganization;
    use HasContactAndBankDetails;

    /** @use HasFactory<\Database\Factories\Contacts\AddressBookContactFactory> */
    use HasFactory;

    use HasSqid;
    use HasStructuredContactName;

    /** Felder, die Formular, Import und Freigabe gleich behandeln. */
    public const array DETAIL_FIELDS = [
        'contact_salutation', 'contact_title', 'contact_first_name', 'contact_middle_names', 'contact_last_name', 'contact_name',
        'company', 'job_title', 'email', 'phone', 'mobile', 'note',
    ];

    protected $fillable = [
        'organization_id',
        'owner_user_id',
        'shared_at',
        'shared_by',
        ...self::DETAIL_FIELDS,
        'version',
        'created_by',
        'updated_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'contact_salutation' => ContactSalutation::class,
        'shared_at' => 'datetime',
        'version' => 'integer',
    ];

    /** @var array<string, mixed> */
    protected $attributes = [
        'version' => 1,
    ];

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function sharer(): BelongsTo {
        return $this->belongsTo(User::class, 'shared_by');
    }

    public function isPersonal(): bool {
        return $this->owner_user_id !== null;
    }

    public function isOwnedBy(User $user): bool {
        return $this->owner_user_id !== null && (int) $this->owner_user_id === (int) $user->id;
    }

    /** Anzeige: Person, sonst Firma, sonst Adresse. */
    public function displayName(): string {
        foreach ([$this->contact_name, $this->company, $this->email] as $candidate) {
            $candidate = trim((string) $candidate);
            if ($candidate !== '') {
                return $candidate;
            }
        }

        return '—';
    }

    /**
     * Was die Person sehen darf: ihre eigenen und die gemeinsamen Kontakte —
     * nie die persönlichen Kontakte anderer, auch nicht für Admins.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder {
        return $query->where(function (Builder $q) use ($user): void {
            $q->whereNull($this->qualifyColumn('owner_user_id'))
                ->orWhere($this->qualifyColumn('owner_user_id'), (int) $user->id);
        });
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePersonalOf(Builder $query, User $user): Builder {
        return $query->where($this->qualifyColumn('owner_user_id'), (int) $user->id);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeShared(Builder $query): Builder {
        return $query->whereNull($this->qualifyColumn('owner_user_id'));
    }

    /**
     * Freitext über Name, Firma, Adresse und Rufnummern.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeMatching(Builder $query, string $term): Builder {
        $term = trim($term);
        if ($term === '') {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q->whereLikeEscaped($this->qualifyColumn('contact_name'), $term)
            ->orWhereLikeEscaped($this->qualifyColumn('company'), $term)
            ->orWhereLikeEscaped($this->qualifyColumn('email'), $term)
            ->orWhereLikeEscaped($this->qualifyColumn('phone'), $term)
            ->orWhereLikeEscaped($this->qualifyColumn('mobile'), $term));
    }
}
