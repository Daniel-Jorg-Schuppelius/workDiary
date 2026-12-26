<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMessage.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\MailClient;

use App\Enums\MailClient\MailRight;
use App\Models\Concerns\{BelongsToOrganization, HasSqid};
use App\Models\Platform\User;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Factories\{Factory, HasFactory};
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany, HasOne};
use Illuminate\Support\Carbon;

/**
 * Nachricht im Cache (Feature 209): Kopf und Merker im Klartext für Liste
 * und Suche, der Text getrennt in {@see MailMessageBody}. Bewusst ohne
 * Audit — Mailinhalt gehört in kein Protokoll. Die Vorschauzeile ist
 * Textinhalt und liegt verschlüsselt.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $mail_account_id
 * @property int $mail_folder_id
 * @property string $remote_id
 * @property string $stable_key
 * @property string|null $internet_message_id
 * @property string|null $in_reply_to
 * @property list<string>|null $reference_ids
 * @property string|null $thread_key
 * @property string|null $subject
 * @property string|null $from_address
 * @property string|null $from_name
 * @property list<array{address: string, name: string|null}>|null $reply_to_addresses
 * @property list<array{address: string, name: string|null}>|null $to_addresses
 * @property list<array{address: string, name: string|null}>|null $cc_addresses
 * @property list<array{address: string, name: string|null}>|null $bcc_addresses
 * @property Carbon|null $sent_at
 * @property Carbon|null $received_at
 * @property string|null $snippet
 * @property bool $is_read
 * @property bool $is_flagged
 * @property bool $has_attachments
 * @property int|null $size_bytes
 * @property int $sync_generation
 * @property Carbon|null $remote_deleted_at
 */
class MailMessage extends Model {
    use BelongsToOrganization;
    /** @use HasFactory<Factory<static>> */
    use HasFactory;
    use HasSqid;

    protected $table = 'mail_messages';

    protected $fillable = [
        'organization_id',
        'mail_account_id',
        'mail_folder_id',
        'remote_id',
        'stable_key',
        'internet_message_id',
        'in_reply_to',
        'reference_ids',
        'thread_key',
        'subject',
        'from_address',
        'from_name',
        'reply_to_addresses',
        'to_addresses',
        'cc_addresses',
        'bcc_addresses',
        'sent_at',
        'received_at',
        'snippet',
        'is_read',
        'is_flagged',
        'has_attachments',
        'size_bytes',
        'sync_generation',
        'remote_deleted_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'reference_ids' => 'array',
        // Unmaskiert, damit die Empfängersuche per LIKE auch Namen mit Umlauten trifft.
        'reply_to_addresses' => 'json:unicode',
        'to_addresses' => 'json:unicode',
        'cc_addresses' => 'json:unicode',
        'bcc_addresses' => 'json:unicode',
        'sent_at' => 'datetime',
        'received_at' => 'datetime',
        'snippet' => 'encrypted',
        'is_read' => 'boolean',
        'is_flagged' => 'boolean',
        'has_attachments' => 'boolean',
        'size_bytes' => 'integer',
        'sync_generation' => 'integer',
        'remote_deleted_at' => 'datetime',
    ];

    /**
     * Pflicht-Einstieg jeder Abfrage auf Nachrichten (Liste, Suche, Zähler,
     * Jobs): nur Konten mit aktueller Mitgliedschaft.
     *
     * @param  Builder<MailMessage>  $query
     * @return Builder<MailMessage>
     */
    public function scopeAccessibleTo(Builder $query, User $user, MailRight $right): Builder {
        return $query->whereIn($this->qualifyColumn('mail_account_id'), MailAccount::contentAccountIds($user, $right));
    }

    /**
     * Beim Anbieter noch vorhanden.
     *
     * @param  Builder<MailMessage>  $query
     * @return Builder<MailMessage>
     */
    public function scopePresent(Builder $query): Builder {
        return $query->whereNull($this->qualifyColumn('remote_deleted_at'));
    }

    /** @return BelongsTo<MailAccount, $this> */
    public function account(): BelongsTo {
        return $this->belongsTo(MailAccount::class, 'mail_account_id');
    }

    /** @return BelongsTo<MailFolder, $this> */
    public function folder(): BelongsTo {
        return $this->belongsTo(MailFolder::class, 'mail_folder_id');
    }

    /** @return HasOne<MailMessageBody, $this> */
    public function body(): HasOne {
        return $this->hasOne(MailMessageBody::class);
    }

    /** @return HasMany<MailAttachment, $this> */
    public function attachments(): HasMany {
        return $this->hasMany(MailAttachment::class);
    }

    /**
     * Bearbeitung im Team (MVP-2043). Der stabile Schlüssel ist nur je Konto
     * eindeutig: Beim Vorladen schränkt der Aufrufer auf das Konto ein, sonst
     * träfe dieselbe Mail in zwei Postfächern die fremde Bearbeitung.
     *
     * @return HasOne<MailMessageHandling, $this>
     */
    public function handling(): HasOne {
        $relation = $this->hasOne(MailMessageHandling::class, 'stable_key', 'stable_key');

        return $this->exists ? $relation->where('mail_message_handlings.mail_account_id', $this->mail_account_id) : $relation;
    }
}
