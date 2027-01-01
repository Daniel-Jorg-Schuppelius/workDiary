<?php
/*
 * Created on   : Fri May 22 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : Expense.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Models\Travel;

use App\Casts\{MoneyCast, PercentageCast};
use App\Enums\Expense\{ExpenseStatus, PaymentMethod};
use App\Models\Attachments\Attachment;
use App\Models\Concerns\{Auditable, BelongsToOrganization, HasAttachments, HasSqid};
use App\Models\Contracts\GuardsAttachments;
use App\Models\Customer\Customer;
use App\Models\Invoicing\InvoiceItem;
use App\Models\Platform\User;
use App\Models\Project\{Project, Task};
use App\Models\Time\Attendance;
use CommonToolkit\Enums\CurrencyCode;
use CommonToolkit\ValueObjects\{Decimal, Money, Percentage};
use Database\Factories\Travel\ExpenseFactory;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $organization_id
 * @property int $user_id
 * @property int|null $expense_category_id
 * @property int|null $project_id
 * @property int|null $customer_id
 * @property int|null $task_id
 * @property int|null $attendance_id
 * @property Carbon $date
 * @property string|null $vendor
 * @property string $description
 * @property PaymentMethod $payment_method
 * @property \CommonToolkit\Enums\CurrencyCode $currency
 * @property \CommonToolkit\ValueObjects\Money|null $amount_net
 * @property \CommonToolkit\ValueObjects\Percentage|null $tax_rate
 * @property \CommonToolkit\ValueObjects\Money|null $tax_amount
 * @property \CommonToolkit\ValueObjects\Money|null $amount_gross
 * @property bool $billable
 * @property ExpenseStatus $status
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $reject_reason
 * @property Carbon|null $reimbursed_at
 * @property string|null $reimbursement_reference
 * @property int|null $corrects_expense_id
 * @property string|null $correction_reason
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Expense extends Model implements GuardsAttachments {
    use Auditable;

    use BelongsToOrganization;
    use HasAttachments;
    /** @use HasFactory<ExpenseFactory> */
    use HasFactory;
    use HasSqid;

    protected $fillable = [
        'organization_id',
        'user_id',
        'expense_category_id',
        'project_id',
        'customer_id',
        'task_id',
        'attendance_id',
        'date',
        'vendor',
        'description',
        'payment_method',
        'currency',
        'amount_net',
        'tax_rate',
        'tax_amount',
        'amount_gross',
        'billable',
        'status',
        'decided_by',
        'decided_at',
        'reject_reason',
        'reimbursed_at',
        'reimbursement_reference',
        'corrects_expense_id',
        'correction_reason',
        'created_by',
        'updated_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'currency' => \CommonToolkit\Enums\CurrencyCode::class,
        'date' => 'date',
        'amount_net' => MoneyCast::class . ':currency,2',
        'tax_rate' => PercentageCast::class . ':2',
        'tax_amount' => MoneyCast::class . ':currency,2',
        'amount_gross' => MoneyCast::class . ':currency,2',
        'billable' => 'boolean',
        'decided_at' => 'datetime',
        'reimbursed_at' => 'datetime',
        'status' => ExpenseStatus::class,
        'payment_method' => PaymentMethod::class,
    ];

    protected static function booted(): void {
        static::saving(function (self $expense): void {
            $expense->recalculateAmounts();
        });
    }

    /**
     * Der Belegbetrag (Brutto) führt: Netto = Brutto ÷ (1 + Satz), Steuer = Brutto − Netto.
     * Das Netto führt nur, wenn es allein geändert wurde oder beim Anlegen kein Brutto vorliegt.
     */
    public function recalculateAmounts(): void {
        $grossChanged = $this->isDirty('amount_gross');
        $netChanged = $this->isDirty('amount_net');
        if ($this->exists && ! $grossChanged && ! $netChanged && ! $this->isDirty(['tax_rate', 'tax_amount'])) {
            return;
        }

        $zero = Money::zero($this->currency ?? CurrencyCode::Euro);
        $net = $this->amount_net ?? $zero;
        $rate = $this->tax_rate ?? Percentage::of('0');
        $gross = $this->amount_gross ?? $zero;

        // Ein geleertes Netto-Feld heißt „ausrechnen“, nicht „Brutto null“.
        $netLeads = ! $net->isZero() && ($this->exists ? $netChanged && ! $grossChanged : $gross->isZero());
        if ($netLeads) {
            $gross = $net->plus($rate->amountOf($net));
        } else {
            $net = $rate->isPositive()
                ? $gross->dividedBy($rate->asFactor()->plus(Decimal::one())->getValue())
                : $gross;
        }

        $this->amount_net = $net;
        $this->amount_gross = $gross;
        // Nie Netto × Satz: Netto + Steuer wichen sonst vom Beleg ab (10,05 bei 19 % ergäbe 10,06).
        $this->tax_amount = $gross->minus($net);
    }

    /**
     * Ursprüngliche Auslage, die diese per Gegenbeleg korrigiert (MVP-802).
     *
     * @return BelongsTo<self, $this>
     */
    public function corrects(): BelongsTo {
        return $this->belongsTo(self::class, 'corrects_expense_id');
    }

    /** @return \Illuminate\Database\Eloquent\Relations\HasMany<self, $this> */
    public function corrections(): \Illuminate\Database\Eloquent\Relations\HasMany {
        return $this->hasMany(self::class, 'corrects_expense_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<ExpenseCategory, $this> */
    public function category(): BelongsTo {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    /** @return \Illuminate\Database\Eloquent\Relations\HasOne<PerDiemTrip, $this> Reise, deren Pauschale diese Auslage ist */
    public function perDiemTrip(): \Illuminate\Database\Eloquent\Relations\HasOne {
        return $this->hasOne(PerDiemTrip::class);
    }

    /** Belegpflicht der Kategorie; zu einer Verpflegungspauschale gibt es keinen Beleg. */
    public function requiresReceipt(): bool {
        return $this->category?->requires_receipt === true && ! $this->perDiemTrip()->exists();
    }

    /** Einreichen lassen sich nur Entwürfe und abgelehnte Spesen. */
    public function isSubmittable(): bool {
        return $this->status->canTransitionTo(ExpenseStatus::Pending);
    }

    // ── GuardsAttachments ─────────────────────────────────────────────

    /**
     * Hochladen bleibt offen (ein Beleg trifft oft später ein). Löschen: eingereicht
     * nicht den letzten Pflichtbeleg, ab der Genehmigung keinen mehr.
     */
    public function attachmentsLocked(?Attachment $attachment = null): bool {
        if ($attachment === null) {
            return false;
        }

        return match ($this->status) {
            ExpenseStatus::Draft, ExpenseStatus::Rejected => false,
            ExpenseStatus::Pending => $this->attachments()->count() <= 1 && $this->requiresReceipt(),
            // Entschieden storniert: Die Auslage war schon genehmigt und bleibt Nachweis.
            ExpenseStatus::Cancelled => $this->decided_at !== null,
            ExpenseStatus::Approved, ExpenseStatus::Reimbursed, ExpenseStatus::Invoiced => true,
        };
    }

    /** Kein eigenes Journal: Anlegen und Löschen stehen im Audit des Anhangs. */
    public function attachmentAdded(Attachment $attachment, ?User $actor): void {}

    public function attachmentRemoved(Attachment $attachment, ?User $actor): void {}

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo {
        return $this->belongsTo(Task::class);
    }

    /** @return BelongsTo<Attendance, $this> */
    public function attendance(): BelongsTo {
        return $this->belongsTo(Attendance::class);
    }

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function updatedBy(): BelongsTo {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** @return \Illuminate\Database\Eloquent\Relations\HasOne<InvoiceItem, $this> */
    public function invoiceItem(): \Illuminate\Database\Eloquent\Relations\HasOne {
        return $this->hasOne(InvoiceItem::class);
    }

    /**
     * @param  Builder<Expense>  $query
     * @return Builder<Expense>
     */
    public function scopeForUser(Builder $query, int $userId): Builder {
        return $query->where('user_id', $userId);
    }

    /**
     * @param  Builder<Expense>  $query
     * @return Builder<Expense>
     */
    public function scopeWithStatus(Builder $query, ExpenseStatus|string $status): Builder {
        $value = $status instanceof ExpenseStatus ? $status->value : $status;

        return $query->where('status', $value);
    }
}
