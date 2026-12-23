<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailRule.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\MailClient;

use App\Enums\MailClient\MailRuleKind;
use App\Models\Concerns\{BelongsToOrganization, HasSqid};
use App\Models\Platform\User;
use Illuminate\Database\Eloquent\Factories\{Factory, HasFactory};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Regel oder Schnellaktion einer Person an einem Postfach (Feature 209,
 * MVP-2089). Sie wirkt nur mit den Rechten ihrer Eigentümerin, nur in
 * workDiary und nur auf Nachrichten nach `checked_message_id`. Bewusst ohne
 * Audit: Bedingungen nennen Absender und Betreffwörter und sagen viel über
 * die Arbeit im Postfach.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $mail_account_id
 * @property int $owner_user_id
 * @property MailRuleKind $kind
 * @property string $name
 * @property int $priority kleiner zuerst
 * @property bool $is_active
 * @property bool $is_final weitere Regeln danach nicht mehr
 * @property array<string, mixed>|null $conditions Bedingungs-DSL ({@see \App\Automation\ConditionEvaluator})
 * @property list<array<string, mixed>> $actions
 * @property int $checked_message_id höchste ausgewertete `mail_messages.id`
 * @property int|null $created_by
 * @property int|null $updated_by
 */
class MailRule extends Model {
    use BelongsToOrganization;
    /** @use HasFactory<Factory<static>> */
    use HasFactory;
    use HasSqid;

    protected $table = 'mail_rules';

    protected $fillable = [
        'organization_id',
        'mail_account_id',
        'owner_user_id',
        'kind',
        'name',
        'priority',
        'is_active',
        'is_final',
        'conditions',
        'actions',
        'checked_message_id',
        'created_by',
        'updated_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'kind' => MailRuleKind::class,
        'priority' => 'integer',
        'is_active' => 'boolean',
        'is_final' => 'boolean',
        'conditions' => 'array',
        'actions' => 'array',
        'checked_message_id' => 'integer',
    ];

    /** @return BelongsTo<MailAccount, $this> */
    public function account(): BelongsTo {
        return $this->belongsTo(MailAccount::class, 'mail_account_id');
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo {
        return $this->belongsTo(User::class, 'owner_user_id');
    }
}
