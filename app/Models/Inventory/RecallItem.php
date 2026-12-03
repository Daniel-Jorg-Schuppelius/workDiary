<?php
/*
 * Created on   : Sun Sep 27 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RecallItem.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Inventory;

use App\Enums\Inventory\RecallItemStatus;
use App\Models\Claims\ClaimCase;
use App\Models\Concerns\{Auditable, BelongsToOrganization, HasSqid};
use App\Models\Customer\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Betroffene Auslieferung (bzw. Seriennummer) einer Rückrufaktion (MVP-921).
 *
 * @property int $id
 * @property int $organization_id
 * @property int $recall_id
 * @property int|null $stock_delivery_id
 * @property int|null $customer_id
 * @property int|null $stock_serial_id
 * @property int|null $claim_case_id
 * @property string|null $quantity
 * @property list<array{part: string, serials: list<string>, order: string, certain: bool}>|null $components verbaute Bauteile, wegen der das Gerät betroffen ist (MVP-1928)
 * @property RecallItemStatus $status
 * @property \Illuminate\Support\Carbon|null $notified_at
 * @property \Illuminate\Support\Carbon|null $returned_at
 * @property \Illuminate\Support\Carbon|null $resolved_at
 * @property string|null $note
 */
class RecallItem extends Model {
    use Auditable;
    use BelongsToOrganization;
    use HasSqid;

    protected $fillable = [
        'organization_id', 'recall_id', 'stock_delivery_id', 'customer_id', 'stock_serial_id', 'claim_case_id', 'quantity', 'components',
        'status', 'notified_at', 'returned_at', 'resolved_at', 'note',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'status' => RecallItemStatus::class,
        'quantity' => 'decimal:4',
        'components' => 'array',
        'notified_at' => 'datetime',
        'returned_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    /**
     * Warum ein Gerät betroffen ist, je verbautem Bauteil ein Satz.
     *
     * @param list<array{part: string, serials: list<string>, order: string, certain: bool}> $components
     * @return list<string>
     */
    public static function describeComponents(array $components): array {
        return array_map(static fn (array $component): string => (string) __($component['certain'] ? 'recall.component.certain' : 'recall.component.possible', [
            'part' => $component['part'],
            'serials' => implode(', ', $component['serials']),
            'order' => $component['order'],
        ]), $components);
    }

    /** Bezeichnung des Geräts beim Kunden; ohne Bauteilbezug die Rückrufvariante selbst. */
    public function deviceName(): ?string {
        return $this->components === null ? null : ($this->serial?->article->name ?? $this->delivery?->name_snapshot);
    }

    /** @return BelongsTo<Recall, $this> */
    public function recall(): BelongsTo {
        return $this->belongsTo(Recall::class);
    }

    /** @return BelongsTo<StockDelivery, $this> */
    public function delivery(): BelongsTo {
        return $this->belongsTo(StockDelivery::class, 'stock_delivery_id');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<StockSerial, $this> */
    public function serial(): BelongsTo {
        return $this->belongsTo(StockSerial::class, 'stock_serial_id');
    }

    /**
     * Reklamation für den Rücklauf (MVP-922).
     *
     * @return BelongsTo<ClaimCase, $this>
     */
    public function claimCase(): BelongsTo {
        return $this->belongsTo(ClaimCase::class);
    }
}
