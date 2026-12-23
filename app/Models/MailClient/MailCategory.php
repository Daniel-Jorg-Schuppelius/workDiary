<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailCategory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\MailClient;

use App\Enums\MailClient\{MailCategoryKind, MailRight};
use App\Models\Concerns\{BelongsToOrganization, HasSqid};
use App\Models\Platform\User;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Factories\{Factory, HasFactory};
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kategorie eines Postfachs (Feature 209, MVP-2088). Gehört dem Postfach,
 * nicht der Organisation: sichtbar nur mit Leserecht am Konto. Bewusst ohne
 * Audit — Namen ordnen ein privates Postfach und sagen viel über die Arbeit
 * seiner Mitglieder. Zugeordnet wird über `mail_message_categories`
 * (Konto und stabiler Schlüssel).
 *
 * @property int $id
 * @property int $organization_id
 * @property int $mail_account_id
 * @property MailCategoryKind $kind
 * @property string $name
 * @property string|null $color
 * @property int|null $created_by
 * @property int|null $updated_by
 */
class MailCategory extends Model {
    use BelongsToOrganization;
    /** @use HasFactory<Factory<static>> */
    use HasFactory;
    use HasSqid;

    protected $table = 'mail_categories';

    protected $fillable = [
        'organization_id',
        'mail_account_id',
        'kind',
        'name',
        'color',
        'created_by',
        'updated_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'kind' => MailCategoryKind::class,
    ];

    /**
     * @param  Builder<MailCategory>  $query
     * @return Builder<MailCategory>
     */
    public function scopeAccessibleTo(Builder $query, User $user, MailRight $right): Builder {
        return $query->whereIn($this->qualifyColumn('mail_account_id'), MailAccount::contentAccountIds($user, $right));
    }

    /** @return BelongsTo<MailAccount, $this> */
    public function account(): BelongsTo {
        return $this->belongsTo(MailAccount::class, 'mail_account_id');
    }
}
