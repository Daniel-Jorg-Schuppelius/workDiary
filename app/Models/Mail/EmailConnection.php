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

use App\Models\Concerns\{Auditable, BelongsToOrganization, HasConnectionHealth, HasSqid};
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
        'username',
        'password',
        'folder',
        'processed_folder',
        'fetch_since',
        'mailbox_address',
        'active',
        'einvoice_intake',
        'callreport_intake',
        'last_polled_at',
        'created_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'password' => 'encrypted',
        'port' => 'integer',
        'active' => 'boolean',
        'einvoice_intake' => 'boolean',
        'callreport_intake' => 'boolean',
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
