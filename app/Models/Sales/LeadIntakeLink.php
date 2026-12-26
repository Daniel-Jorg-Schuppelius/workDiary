<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : LeadIntakeLink.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Sales;

use App\Models\Concerns\{BelongsToOrganization, HasAccessToken, HasSqid};
use App\Models\Contracts\AutosavesFieldDocument;
use App\Models\Platform\User;
use App\Services\Fields\{FieldSchema, FieldValues};
use App\Services\Sales\Intake\ExternalIntakeForm;
use Database\Factories\Sales\LeadIntakeLinkFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Befristeter, widerrufbarer Link zum Aufnahmebogen (Feature 219, MVP-2075):
 * gespeichert ist nur der Abdruck des Tokens. Als Träger des Speicherns je
 * Feld (Feature 203) schreibt der Link in die Akte — aber nur die Felder, die
 * {@see ExternalIntakeForm} freigibt. Den internen Endpunkt erreicht er nicht
 * (Policy ohne `autosave`); der öffentliche ruft den Speicherdienst direkt.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $lead_intake_id
 * @property string $token_hash
 * @property Carbon $expires_at
 * @property Carbon|null $revoked_at
 * @property int|null $revoked_by
 * @property Carbon|null $completed_at
 * @property Carbon|null $last_used_at
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class LeadIntakeLink extends Model implements AutosavesFieldDocument {
    use BelongsToOrganization;
    use HasAccessToken;
    /** @use HasFactory<LeadIntakeLinkFactory> */
    use HasFactory;
    use HasSqid;

    protected $fillable = [
        'organization_id',
        'lead_intake_id',
        'token_hash',
        'expires_at',
        'revoked_at',
        'revoked_by',
        'completed_at',
        'last_used_at',
        'created_by',
    ];

    /** @var list<string> */
    protected $hidden = ['token_hash'];

    /** @var array<string, string> */
    protected $casts = [
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
        'completed_at' => 'datetime',
        'last_used_at' => 'datetime',
    ];

    /** Akte unter der Sperre des Speicherdienstes (einmal je gesperrter Instanz). */
    private ?LeadIntake $lockedIntake = null;

    /** @return BelongsTo<LeadIntake, $this> */
    public function intake(): BelongsTo {
        return $this->belongsTo(LeadIntake::class, 'lead_intake_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Offen: weder widerrufen noch abgeschlossen noch abgelaufen. */
    public function isUsable(): bool {
        return $this->revoked_at === null && $this->completed_at === null && $this->expires_at->isFuture();
    }

    // ── AutosavesFieldDocument (Feature 203) ──────────────────────────

    public function fieldDocumentSchema(): FieldSchema {
        $intake = $this->intakeForWrite();

        return $intake === null ? new FieldSchema([]) : app(ExternalIntakeForm::class)->schema($intake);
    }

    /** Alle Werte der Akte — geschrieben wird nur ein Feld aus dem Schema, die übrigen bleiben. */
    public function fieldDocumentValues(): FieldValues {
        return $this->intakeForWrite()?->fieldDocumentValues() ?? new FieldValues;
    }

    public function fieldDocumentVersion(): int {
        return (int) ($this->intakeForWrite()->version ?? 0);
    }

    public function acceptsFieldAutosave(): bool {
        return $this->isUsable() && ($this->intakeForWrite()?->acceptsFieldAutosave() ?? false);
    }

    public function storeFieldAutosave(FieldValues $values, int $version): void {
        $intake = $this->intakeForWrite();
        if ($intake === null) {
            return;
        }
        $intake->fillValues($values);
        $intake->forceFill(['version' => $version])->saveQuietly();
        $this->forceFill(['last_used_at' => Carbon::now()])->saveQuietly();
    }

    /**
     * Die Akte gesperrt neu lesen — der Speicherdienst sperrt nur den Link;
     * Sperrfolge Link → Akte wie beim Abschluss.
     */
    private function intakeForWrite(): ?LeadIntake {
        return $this->lockedIntake ??= LeadIntake::query()->withoutGlobalScopes()
            ->where('organization_id', $this->organization_id)
            ->whereKey($this->lead_intake_id)
            ->lockForUpdate()
            ->first();
    }
}
