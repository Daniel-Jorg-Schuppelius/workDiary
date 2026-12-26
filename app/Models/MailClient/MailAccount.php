<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAccount.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\MailClient;

use App\Enums\MailClient\{MailAccountKind, MailAccountStatus, MailRight};
use App\Models\Concerns\{Auditable, BelongsToOrganization, HasJournal, HasPrivateNetworkOptIn, HasSqid};
use App\Models\Platform\User;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Factories\{Factory, HasFactory};
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * Postfach im Mailclient (Feature 209, MVP-2034). Zugriff nur über
 * Mitgliedschaften ({@see scopeAccessibleTo()}), nie über Organisation oder
 * Rolle. Ein persönliches Konto hat genau eine Mitgliedschaft: den Eigentümer
 * mit allen Rechten; sie entsteht mit dem Konto. Beim gemeinsamen Postfach
 * wird die anlegende Person erstes Mitglied mit allen Rechten.
 *
 * @property int $id
 * @property int $organization_id
 * @property MailAccountKind $kind
 * @property string $provider
 * @property int|null $owner_user_id
 * @property string $name
 * @property string $email_address
 * @property string|null $display_name
 * @property MailAccountStatus $status
 * @property string|null $imap_host
 * @property int|null $imap_port
 * @property string|null $imap_encryption
 * @property string|null $smtp_host
 * @property int|null $smtp_port
 * @property string|null $smtp_encryption
 * @property string|null $username
 * @property string|null $password
 * @property bool $is_private_network_allowed
 * @property string|null $oauth_access_token
 * @property string|null $oauth_refresh_token
 * @property Carbon|null $oauth_expires_at
 * @property list<string>|null $oauth_scopes
 * @property int|null $oauth_user_id
 * @property string|null $graph_mailbox_address
 * @property int $initial_sync_days
 * @property Carbon|null $last_synced_at
 * @property string|null $last_sync_error
 * @property int $consecutive_failures
 * @property Carbon|null $paused_at
 * @property Carbon|null $disconnected_at
 * @property int|null $created_by
 * @property int|null $updated_by
 */
class MailAccount extends Model {
    use Auditable;
    use BelongsToOrganization;
    /** @use HasFactory<Factory<static>> */
    use HasFactory;
    use HasJournal;
    use HasPrivateNetworkOptIn;
    use HasSqid;

    protected static string $journalClass = MailAccountEvent::class;

    protected $table = 'mail_accounts';

    /** Zugangsdaten und Tokens nie serialisieren oder auditieren. */
    protected $hidden = [
        'password',
        'oauth_access_token',
        'oauth_refresh_token',
    ];

    protected $fillable = [
        'organization_id',
        'kind',
        'provider',
        'owner_user_id',
        'name',
        'email_address',
        'display_name',
        'status',
        'imap_host',
        'imap_port',
        'imap_encryption',
        'smtp_host',
        'smtp_port',
        'smtp_encryption',
        'username',
        'password',
        'is_private_network_allowed',
        'oauth_access_token',
        'oauth_refresh_token',
        'oauth_expires_at',
        'oauth_scopes',
        'oauth_user_id',
        'graph_mailbox_address',
        'initial_sync_days',
        'last_synced_at',
        'last_sync_error',
        'consecutive_failures',
        'paused_at',
        'disconnected_at',
        'created_by',
        'updated_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'kind' => MailAccountKind::class,
        'status' => MailAccountStatus::class,
        'imap_port' => 'integer',
        'smtp_port' => 'integer',
        'password' => 'encrypted',
        'is_private_network_allowed' => 'boolean',
        'oauth_access_token' => 'encrypted',
        'oauth_refresh_token' => 'encrypted',
        'oauth_expires_at' => 'datetime',
        'oauth_scopes' => 'array',
        'initial_sync_days' => 'integer',
        'last_synced_at' => 'datetime',
        'consecutive_failures' => 'integer',
        'paused_at' => 'datetime',
        'disconnected_at' => 'datetime',
    ];

    protected static function booted(): void {
        static::created(static function (self $account): void {
            $member = $account->kind === MailAccountKind::Personal ? $account->owner_user_id : $account->created_by;
            if ($member === null) {
                return;
            }
            $account->members()->create([
                'organization_id' => $account->organization_id,
                'user_id' => $member,
                'can_read' => true,
                'can_edit' => true,
                'can_send' => true,
                'can_manage' => true,
                'created_by' => Auth::id() ?? $account->created_by,
            ]);
        });
    }

    /**
     * Konten, auf denen die Person das Recht über eine Mitgliedschaft hat. Ein
     * persönliches Konto zusätzlich nur für den Eigentümer — eine fremde
     * Mitgliedszeile daran öffnet es nicht.
     *
     * @param  Builder<MailAccount>  $query
     * @return Builder<MailAccount>
     */
    public function scopeAccessibleTo(Builder $query, User $user, MailRight $right): Builder {
        return self::restrictTo($query, $user, $right->requiredColumns());
    }

    /**
     * Unterabfrage der Konto-IDs, deren Inhalt (Ordner, Nachrichten, Entwürfe,
     * Versand) die Person mit dem Recht erreicht. Inhalt setzt immer Lesen
     * voraus, auch für Verwalter.
     *
     * @return Builder<MailAccount>
     */
    public static function contentAccountIds(User $user, MailRight $right): Builder {
        $columns = array_values(array_unique([...$right->requiredColumns(), MailRight::Read->column()]));

        return self::restrictTo(self::query()->withoutGlobalScopes(), $user, $columns)->select('mail_accounts.id');
    }

    /**
     * @param  Builder<MailAccount>  $query
     * @param  list<string>  $columns
     * @return Builder<MailAccount>
     */
    private static function restrictTo(Builder $query, User $user, array $columns): Builder {
        if ($user->isDeactivated() || $user->organization_id === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query
            ->where('mail_accounts.organization_id', (int) $user->organization_id)
            ->where(static function (Builder $q) use ($user): void {
                $q->where('mail_accounts.kind', MailAccountKind::Shared->value)
                    ->orWhere('mail_accounts.owner_user_id', (int) $user->id);
            })
            ->whereHas('members', static function (Builder $member) use ($user, $columns): void {
                $member->where('mail_account_members.user_id', (int) $user->id);
                foreach ($columns as $column) {
                    $member->where('mail_account_members.' . $column, true);
                }
                $member->inForce();
            });
    }

    /** Gegenstück zu {@see HasPrivateNetworkOptIn}: Spalte nach Konvention neuer Tabellen. */
    protected function privateNetworkOptInColumn(): string {
        return 'is_private_network_allowed';
    }

    /**
     * Abgleichsstand und Token-Erneuerung ändern sich laufend und gehören nicht ins Audit.
     *
     * @return array<int, string>
     */
    protected function auditSilent(): array {
        return ['last_synced_at', 'last_sync_error', 'consecutive_failures', 'oauth_access_token', 'oauth_refresh_token', 'oauth_expires_at'];
    }

    public function isPersonal(): bool {
        return $this->kind === MailAccountKind::Personal;
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    /** @return BelongsTo<User, $this> Person, die den Anbieter-Grant erteilt hat. */
    public function oauthUser(): BelongsTo {
        return $this->belongsTo(User::class, 'oauth_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function updater(): BelongsTo {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** @return HasMany<MailAccountMember, $this> */
    public function members(): HasMany {
        return $this->hasMany(MailAccountMember::class);
    }

    /** @return HasMany<MailFolder, $this> */
    public function folders(): HasMany {
        return $this->hasMany(MailFolder::class);
    }

    /** @return HasMany<MailMessage, $this> */
    public function messages(): HasMany {
        return $this->hasMany(MailMessage::class);
    }

    /** @return HasMany<MailDraft, $this> */
    public function drafts(): HasMany {
        return $this->hasMany(MailDraft::class);
    }

    /** @return HasMany<MailDispatch, $this> */
    public function dispatches(): HasMany {
        return $this->hasMany(MailDispatch::class);
    }

    /** @return HasMany<MailMessageHandling, $this> */
    public function handlings(): HasMany {
        return $this->hasMany(MailMessageHandling::class);
    }
}
