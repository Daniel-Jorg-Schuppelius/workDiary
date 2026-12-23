<?php
/*
 * Created on   : Sun Jul 05 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : EmailConnection.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Models\Mail;

use App\Enums\Mail\MailAutoFilingMode;
use App\Models\Concerns\{Auditable, BelongsToOrganization, HasConnectionHealth, HasPrivateNetworkOptIn, HasSqid};
use App\Support\Tz;
use Illuminate\Database\Eloquent\Factories\{Factory, HasFactory};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * IMAP-Eingangspostfach einer Organisation (Feature 056, MVP-117). Das Passwort
 * ist at-rest verschlüsselt (`encrypted`-Cast, APP_KEY) und nie serialisiert/
 * auditiert (`$hidden`). Der Abruf erfolgt über den Scheduler; eingehende Mails
 * landen als Vorschläge in der Integrations-Inbox (WorkDiary ist kein Mail-Client).
 *
 * @property int $id
 * @property int $organization_id
 * @property string $name
 * @property string $transport
 * @property string|null $host
 * @property int $port
 * @property string $encryption
 * @property bool $is_private_network_allowed
 * @property string|null $username
 * @property string|null $password
 * @property string $folder
 * @property string|null $processed_folder
 * @property \Illuminate\Support\Carbon|null $fetch_since
 * @property array<string, mixed>|null $sync_cursor
 * @property string|null $mailbox_address
 * @property bool $active
 * @property bool $einvoice_intake
 * @property bool $callreport_intake
 * @property string|null $authserv_ids Phase 206 (Feature 214): Kennungen des eigenen Mailservers, kommagetrennt
 * @property bool $is_topmost_auth_trusted Phase 206 (Feature 214): oberste Bewertung ohne Kennung zählt (Microsoft 365)
 * @property \App\Enums\Mail\MailAutoFilingMode|null $auto_filing Phase 206 (Feature 215): Ablage je Postfach, null = Vorgabe der Organisation
 * @property int|null $created_by
 * @property \Illuminate\Support\Carbon|null $last_polled_at
 * @property string|null $last_error
 * @property \Illuminate\Support\Carbon|null $last_error_at
 * @property int $consecutive_failures
 * @property \Illuminate\Support\Carbon|null $disabled_at
 * @property string|null $subscription_id
 * @property string|null $subscription_resource
 * @property \Illuminate\Support\Carbon|null $subscription_expires_at
 * @property string|null $webhook_secret
 */
class EmailConnection extends Model {
    use Auditable;

    use BelongsToOrganization;
    use HasConnectionHealth;
    /** @use HasFactory<Factory<static>> */
    use HasFactory;

    use HasPrivateNetworkOptIn;
    use HasSqid;

    /** Klassisches IMAP-Postfach (Zugangsdaten am Datensatz). */
    public const string TRANSPORT_IMAP = 'imap';

    /** Tabellenname explizit (defensiv, konsistent zur Migration). */
    protected $table = 'email_connections';

    /** Geheimnisse nie serialisieren/auditieren; der Abrufstand ist Betriebszustand. */
    protected $hidden = [
        'password',
        'webhook_secret',
        'sync_cursor',
    ];

    protected $fillable = [
        'organization_id',
        'name',
        'transport',
        'host',
        'port',
        'encryption',
        'is_private_network_allowed',
        'username',
        'password',
        'folder',
        'processed_folder',
        'fetch_since',
        'mailbox_address',
        'active',
        'einvoice_intake',
        'callreport_intake',
        // Phase 206: Echtheitsprüfung (Feature 214)
        'authserv_ids',
        'is_topmost_auth_trusted',
        // Phase 206: Mail-Ablage (Feature 215)
        'auto_filing',
        'last_polled_at',
        'created_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'password' => 'encrypted',
        'port' => 'integer',
        'is_private_network_allowed' => 'boolean',
        'active' => 'boolean',
        'einvoice_intake' => 'boolean',
        'callreport_intake' => 'boolean',
        'is_topmost_auth_trusted' => 'boolean',
        // Phase 206: Mail-Ablage (Feature 215)
        'auto_filing' => MailAutoFilingMode::class,
        'last_polled_at' => 'datetime',
        'fetch_since' => 'date',
        'sync_cursor' => 'array',
        'subscription_expires_at' => 'datetime',
        'webhook_secret' => 'encrypted',
    ];

    protected static function booted(): void {
        // Ohne Angabe beginnt der Abruf am Anlagetag (MVP-1139), nie rückwirkend.
        static::creating(static function (self $connection): void {
            $connection->fetch_since ??= Carbon::instance(Tz::today($connection->organization));
        });
    }

    protected function privateNetworkOptInColumn(): string {
        return 'is_private_network_allowed';
    }

    /**
     * Phase 206 (Feature 214): Kennungen (authserv-id), deren Bewertung dieses
     * Postfach glaubt; leer heißt, keiner — die Prüfung bleibt dann gelb.
     *
     * @return list<string>
     */
    public function trustedAuthservIds(): array {
        $ids = preg_split('/[\s,;]+/', mb_strtolower(trim((string) $this->authserv_ids))) ?: [];

        return array_values(array_unique(array_filter($ids, static fn (string $id): bool => $id !== '')));
    }

    public function usesImap(): bool {
        return in_array($this->getAttribute('transport'), [null, '', self::TRANSPORT_IMAP], true);
    }

    /**
     * Betriebsbereit: aktiv geschaltet und vollständig konfiguriert.
     * Andere Transporte (z. B. Graph, Feature 102) brauchen keine eigenen
     * Zugangsdaten — sie nutzen die Verbindung ihres Plugins.
     */
    public function isActive(): bool {
        if (! $this->usesImap()) {
            return $this->active;
        }

        return $this->active && $this->host !== '' && $this->username !== '' && $this->password !== '';
    }
}
