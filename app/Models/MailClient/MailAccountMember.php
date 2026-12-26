<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAccountMember.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\MailClient;

use App\Enums\MailClient\{MailAccountEventKind, MailAccountKind, MailRight};
use App\Models\Concerns\{Auditable, BelongsToOrganization, HasSqid};
use App\Models\Platform\User;
use App\Services\MailClient\Exceptions\MailMembershipException;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Factories\{Factory, HasFactory};
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * Freigabe eines Postfachs an eine Person (Feature 209). Rollen ersetzen sie
 * nicht. Am persönlichen Konto gibt es genau eine: den Eigentümer mit allen
 * Rechten — das prüft das Modell bei jedem Speichern, nicht erst der Dienst.
 * Jede Änderung steht ohne Inhalt im Journal des Kontos.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $mail_account_id
 * @property int $user_id
 * @property bool $can_read
 * @property bool $can_edit
 * @property bool $can_send
 * @property bool $can_manage
 * @property \Illuminate\Support\Carbon|null $valid_until Ende einer befristeten Vertretung (UTC)
 * @property int|null $created_by
 */
class MailAccountMember extends Model {
    use Auditable;
    use BelongsToOrganization;
    /** @use HasFactory<Factory<static>> */
    use HasFactory;
    use HasSqid;

    protected $table = 'mail_account_members';

    protected $fillable = [
        'organization_id',
        'mail_account_id',
        'user_id',
        'can_read',
        'can_edit',
        'can_send',
        'can_manage',
        'valid_until',
        'created_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'can_read' => 'boolean',
        'can_edit' => 'boolean',
        'can_send' => 'boolean',
        'can_manage' => 'boolean',
        'valid_until' => 'datetime',
    ];

    protected static function booted(): void {
        static::saving(static function (self $member): void {
            $account = MailAccount::query()->withoutGlobalScopes()->find($member->mail_account_id);
            if (! $account instanceof MailAccount) {
                throw MailMembershipException::accountMissing();
            }
            $member->organization_id = $account->organization_id;
            $user = User::query()->withoutGlobalScopes()->find($member->user_id);
            if (! $user instanceof User || (int) $user->organization_id !== (int) $account->organization_id) {
                throw MailMembershipException::foreignOrganization();
            }
            if ($account->kind !== MailAccountKind::Personal) {
                return;
            }
            $others = static::query()->withoutGlobalScopes()
                ->where('mail_account_id', $account->id)
                ->when($member->exists, static fn ($q) => $q->whereKeyNot($member->id))
                ->exists();
            if ((int) $member->user_id !== (int) $account->owner_user_id || $others) {
                throw MailMembershipException::personalAccount();
            }
            foreach (MailRight::cases() as $right) {
                $member->setAttribute($right->column(), true);
            }
        });

        static::created(static function (self $member): void {
            $member->journal(MailAccountEventKind::MemberAdded);
        });
        static::updated(static function (self $member): void {
            if ($member->wasChanged(['can_read', 'can_edit', 'can_send', 'can_manage', 'valid_until'])) {
                $member->journal(MailAccountEventKind::MemberChanged);
            }
        });
        static::deleted(static function (self $member): void {
            $member->journal(MailAccountEventKind::MemberRemoved);
        });
    }

    /**
     * Befristete Vertretung (MVP-2089) endet beim Zugriff, nicht erst beim Aufräumen.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function inForce(Builder $query): void {
        $query->where(static function (Builder $until): void {
            $until->whereNull('mail_account_members.valid_until')
                ->orWhere('mail_account_members.valid_until', '>=', now()->utc()->format('Y-m-d H:i:s'));
        });
    }

    public function allows(MailRight $right): bool {
        foreach ($right->requiredColumns() as $column) {
            if ($this->getAttribute($column) !== true) {
                return false;
            }
        }

        return true;
    }

    /** @return BelongsTo<MailAccount, $this> */
    public function account(): BelongsTo {
        return $this->belongsTo(MailAccount::class, 'mail_account_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo {
        return $this->belongsTo(User::class, 'created_by');
    }

    private function journal(MailAccountEventKind $event): void {
        // Beim Löschen des Kontos nimmt die Kaskade das Journal ohnehin mit.
        $account = MailAccount::query()->withoutGlobalScopes()->find($this->mail_account_id);
        $payload = [
            'user_id' => (int) $this->user_id,
            'rights' => array_values(array_filter(
                array_map(fn (MailRight $right): ?string => $this->getAttribute($right->column()) === true ? $right->value : null, MailRight::cases()),
            )),
        ];
        if ($this->valid_until !== null) {
            $payload['valid_until'] = $this->valid_until->utc()->format('Y-m-d H:i:s');
        }
        $account?->record($event, $payload, Auth::user() instanceof User ? Auth::user() : null);
    }
}
