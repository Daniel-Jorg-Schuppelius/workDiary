<?php
/*
 * Created on   : Sun Sep 27 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RecallService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Enums\Claims\ClaimSource;
use App\Enums\Document\DocumentDispatchStatus;
use App\Enums\Inventory\{RecallItemStatus, RecallStatus, SerialStatus};
use App\Enums\Manufacturing\DeliveryStockStatus;
use App\Enums\Numbering\NumberScope;
use App\Mail\RecallNoticeMail;
use App\Models\Article\ArticleVariant;
use App\Models\Claims\ClaimCase;
use App\Models\Document\DocumentDispatch;
use App\Models\Inventory\{Recall, RecallItem, StockDelivery, StockSerial};
use App\Models\Platform\{Organization, User};
use App\Services\Claims\Contracts\ClaimIntake;
use App\Services\Concerns\AssertsStatusTransition;
use App\Services\Numbering\NumberSequenceService;
use App\Support\Database\DeadlockRetry;
use App\Support\Tz;
use CommonToolkit\Helper\Data\EmailHelper;
use Illuminate\Database\Eloquent\{Builder, Collection};
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{DB, Mail};
use RuntimeException;

/**
 * Rückrufaktionen (MVP-921): Eingrenzung, Ermittlung der betroffenen
 * Auslieferungen und Kunden — auch der Geräte, in denen die Variante verbaut
 * ist ({@see RecallComponents}) —, Sperre der noch im Lager liegenden
 * Seriennummern und Stand je Auslieferung. Einzige Schreibstelle.
 */
final class RecallService {
    use AssertsStatusTransition;

    /** Felder des Entwurfs. */
    public const array EDITABLE = [
        'kind', 'title', 'reason', 'customer_message', 'manufacturing_order_ids', 'delivered_from', 'delivered_until',
        'serial_numbers', 'is_blocking_stock',
    ];

    /** Stand von Seriennummern, die noch nicht beim Kunden sind. */
    public const array HELD_STATUSES = [SerialStatus::Created, SerialStatus::InStock, SerialStatus::Returned, SerialStatus::AtSupplier];

    public function __construct(
        private readonly NumberSequenceService $numbers,
        private readonly SerialService $serials,
        private readonly ClaimIntake $claims,
        private readonly RecallComponents $components,
    ) {}

    /** @param  array<string, mixed>  $data */
    public function create(ArticleVariant $variant, array $data, User $actor): Recall {
        return Recall::query()->create(array_intersect_key($data, array_flip(self::EDITABLE)) + [
            'organization_id' => $variant->organization_id,
            'number' => $this->numbers->next((int) $variant->organization_id, NumberScope::Recall),
            'article_variant_id' => $variant->id,
            'status' => RecallStatus::Draft->value,
            'created_by' => $actor->id,
            'updated_by' => $actor->id,
        ]);
    }

    /** @param  array<string, mixed>  $data */
    public function update(Recall $recall, array $data, User $actor): Recall {
        if ($recall->status !== RecallStatus::Draft) {
            throw new RuntimeException((string) __('recall.error.not_draft'));
        }
        $recall->fill(array_intersect_key($data, array_flip(self::EDITABLE)) + ['updated_by' => $actor->id])->save();

        return $recall;
    }

    /**
     * Betroffene Auslieferungen: Variante und alle gesetzten Eingrenzungen.
     *
     * @return Builder<StockDelivery>
     */
    public function affectedDeliveries(Recall $recall): Builder {
        $orders = array_values(array_filter((array) $recall->manufacturing_order_ids));
        $serials = array_values(array_filter((array) $recall->serial_numbers));

        return StockDelivery::query()
            ->where('organization_id', $recall->organization_id)
            ->where('article_variant_id', $recall->article_variant_id)
            ->where('stock_status', DeliveryStockStatus::Delivered)
            ->when($orders !== [], fn (Builder $q) => $q->whereIn('manufacturing_order_id', $orders))
            // Lieferzeitraum als Ortstage der Organisation, gespeichert ist UTC.
            ->when($recall->delivered_from, fn (Builder $q, Carbon $from) => $q->where('delivered_at', '>=', Tz::parse($from->format('Y-m-d'))))
            ->when($recall->delivered_until, fn (Builder $q, Carbon $until) => $q->where('delivered_at', '<', Tz::parse($until->copy()->addDay()->format('Y-m-d'))))
            ->when($serials !== [], fn (Builder $q) => $q->whereIn('id', StockSerial::query()->whereIn('serial_no', $serials)->whereNotNull('stock_delivery_id')->select('stock_delivery_id')))
            ->orderBy('delivered_at');
    }

    /**
     * Seriennummern der Eingrenzung, die noch nicht beim Kunden sind.
     *
     * @return Collection<int, StockSerial>
     */
    public function stockSerials(Recall $recall): Collection {
        $orders = array_values(array_filter((array) $recall->manufacturing_order_ids));
        $serials = array_values(array_filter((array) $recall->serial_numbers));

        return StockSerial::query()
            ->where('organization_id', $recall->organization_id)
            ->where('article_variant_id', $recall->article_variant_id)
            ->whereIn('status', self::HELD_STATUSES)
            ->when($orders !== [], fn (Builder $q) => $q->whereIn('manufacturing_order_id', $orders))
            ->when($serials !== [], fn (Builder $q) => $q->whereIn('serial_no', $serials))
            ->orderBy('id')
            ->get();
    }

    /** Aktivieren: betroffene Auslieferungen festschreiben, Lagerbestand sperren. */
    public function activate(Recall $recall, User $actor): Recall {
        return DB::transaction(function () use ($recall, $actor): Recall {
            // Rückruf vor den Seriennummern sperren: zwei Aufrufe sperrten oder entsperrten sonst doppelt.
            $this->lockAndRefresh($recall);
            $this->assertStatusTransition($recall->status, RecallStatus::Active);
            $serialFilter = array_values(array_filter((array) $recall->serial_numbers));
            foreach ($this->affectedDeliveries($recall)->get() as $delivery) {
                $shipped = StockSerial::query()
                    ->where('stock_delivery_id', $delivery->id)
                    ->where('article_variant_id', $recall->article_variant_id)
                    ->when($serialFilter !== [], fn (Builder $q) => $q->whereIn('serial_no', $serialFilter))
                    ->get();
                if ($shipped->isEmpty()) {
                    $this->item($recall, $delivery, null, $delivery->quantity?->getNumericValue());
                }
                foreach ($shipped as $serial) {
                    $this->item($recall, $delivery, $serial, '1');
                }
            }
            // Ein Bauteil: auch die Geräte, in denen es verbaut ist (MVP-1928).
            $causes = $this->components->causes($recall);
            foreach ($this->components->deliveredDevices($recall, $causes) as $device) {
                $this->item($recall, $device['delivery'], $device['serial'], $device['quantity'], $device['causes']);
            }
            if ($recall->is_blocking_stock) {
                foreach ($this->stockSerials($recall)->merge($this->components->stockDevices($recall, $causes))->sortBy('id') as $serial) {
                    $this->hold($recall, $serial, $causes);
                }
            }
            $recall->forceFill(['status' => RecallStatus::Active->value, 'activated_at' => now(), 'updated_by' => $actor->id])->save();

            return $recall;
        }, DeadlockRetry::ATTEMPTS);
    }

    /**
     * Sperrt ein Stück, das noch nicht beim Kunden ist — gesperrt neu gelesen: geht es gerade raus (die Auslieferung
     * war beim Ermitteln noch nicht fertig), gehört es in die Liste statt auf „gesperrt“ (MVP-1957). Eine fremde Sperre
     * bleibt, wie sie ist.
     *
     * @param array<int, list<array{part: string, serials: list<string>, order: string, certain: bool}>> $causes
     */
    private function hold(Recall $recall, StockSerial $serial, array $causes): void {
        $this->serials->lockAndRefresh($serial);
        if (in_array($serial->status, self::HELD_STATUSES, true)) {
            $this->serials->block($serial, $this->blockReason($recall));

            return;
        }
        // Lesend gesperrt: der Lesestand der Transaktion ist älter als diese Auslieferung.
        $delivery = $serial->stock_delivery_id !== null ? StockDelivery::query()->whereKey($serial->stock_delivery_id)->sharedLock()->first() : null;
        if ($delivery instanceof StockDelivery && $delivery->stock_status === DeliveryStockStatus::Delivered && $this->components->inPeriod($recall, $delivery)) {
            $isComponent = (int) $serial->article_variant_id !== (int) $recall->article_variant_id;
            $this->item($recall, $delivery, $serial, '1', $isComponent ? ($causes[(int) $serial->manufacturing_order_id] ?? null) : null);
        }
    }

    public function complete(Recall $recall, User $actor): Recall {
        return DB::transaction(function () use ($recall, $actor): Recall {
            // Wie beim Abbrechen: sonst schlössen beide, und der Rückruf wäre fertig, seine Nummern aber wieder frei.
            $this->lockAndRefresh($recall);
            $this->assertStatusTransition($recall->status, RecallStatus::Completed);
            $recall->forceFill(['status' => RecallStatus::Completed->value, 'completed_at' => now(), 'updated_by' => $actor->id])->save();

            return $recall;
        }, DeadlockRetry::ATTEMPTS);
    }

    /** Abbrechen hebt die Sperren dieses Rückrufs auf und stellt den Status davor her; hält ein anderer Rückruf das Stück, geht die Sperre an ihn über (MVP-1966). */
    public function cancel(Recall $recall, User $actor): Recall {
        return DB::transaction(function () use ($recall, $actor): Recall {
            $this->lockAndRefresh($recall);
            $this->assertStatusTransition($recall->status, RecallStatus::Cancelled);
            // Lesend gesperrt: Wird der andere gerade auch abgebrochen, bliebe das Stück sonst an ihm gesperrt.
            $others = Recall::query()
                ->where('organization_id', $recall->organization_id)
                ->whereKeyNot($recall->id)
                ->where('is_blocking_stock', true)
                ->whereIn('status', [RecallStatus::Active->value, RecallStatus::Completed->value])
                ->orderBy('id')
                ->sharedLock()
                ->get();
            $causes = [];
            StockSerial::query()
                ->where('organization_id', $recall->organization_id)
                ->where('status', SerialStatus::Blocked->value)
                ->where('blocked_reason', $this->blockReason($recall))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->each(function (StockSerial $serial) use ($others, &$causes): void {
                    $holder = $others->first(function (Recall $other) use ($serial, &$causes): bool {
                        $causes[$other->id] ??= $this->components->causes($other);

                        return $this->holds($other, $serial, $causes[$other->id]);
                    });
                    $holder instanceof Recall ? $this->serials->changeBlockReason($serial, $this->blockReason($holder)) : $this->serials->unblock($serial);
                });
            $recall->forceFill(['status' => RecallStatus::Cancelled->value, 'completed_at' => now(), 'updated_by' => $actor->id])->save();

            return $recall;
        }, DeadlockRetry::ATTEMPTS);
    }

    /**
     * Fällt das Stück in die Eingrenzung des Rückrufs, selbst oder über ein verbautes Bauteil?
     *
     * @param array<int, list<array{part: string, serials: list<string>, order: string, certain: bool}>> $causes
     */
    private function holds(Recall $recall, StockSerial $serial, array $causes): bool {
        if ((int) $serial->article_variant_id !== (int) $recall->article_variant_id) {
            return isset($causes[(int) $serial->manufacturing_order_id]);
        }
        $orders = array_map(intval(...), array_values(array_filter((array) $recall->manufacturing_order_ids)));
        $serials = array_map(strval(...), array_values(array_filter((array) $recall->serial_numbers)));

        return ($orders === [] || in_array((int) $serial->manufacturing_order_id, $orders, true))
            && ($serials === [] || in_array((string) $serial->serial_no, $serials, true));
    }

    public function setItemStatus(RecallItem $item, RecallItemStatus $to, User $actor, ?string $note = null): RecallItem {
        return DB::transaction(function () use ($item, $to, $note): RecallItem {
            $this->lockAndRefresh($item);
            $this->assertStatusTransition($item->status, $to);
            $item->status = $to;
            $stamp = match ($to) {
                RecallItemStatus::Notified => 'notified_at',
                RecallItemStatus::Returned => 'returned_at',
                RecallItemStatus::Resolved => 'resolved_at',
                RecallItemStatus::Open => null,
            };
            if ($stamp !== null) {
                $item->setAttribute($stamp, now());
            }
            if ($note !== null && trim($note) !== '') {
                $item->note = trim($note);
            }
            $item->save();

            return $item;
        }, DeadlockRetry::ATTEMPTS);
    }

    /**
     * Anschreiben an alle Kunden mit offenen Positionen (MVP-922): je Kunde
     * ein Versandnachweis und eine Mail; die Positionen gelten dann als
     * informiert. Kunden ohne gültige E-Mail bleiben offen und werden gemeldet.
     *
     * @return array{sent: int, without_email: list<string>}
     */
    public function sendNotices(Recall $recall, User $actor): array {
        if ($recall->status !== RecallStatus::Active) {
            throw new RuntimeException((string) __('recall.error.not_active'));
        }
        $open = $recall->items()->with('customer')->where('status', RecallItemStatus::Open->value)->whereNotNull('customer_id')->get()->groupBy('customer_id');
        $sent = 0;
        $withoutEmail = [];
        foreach ($open as $items) {
            $customer = $items->first()?->customer;
            if ($customer === null) {
                continue;
            }
            $email = trim((string) $customer->email);
            if (! EmailHelper::isEmail($email)) {
                $withoutEmail[] = (string) $customer->name;

                continue;
            }
            $isSent = DB::transaction(function () use ($recall, $customer, $email, $items, $actor): bool {
                // Je Kunde neu gesperrt gelesen: ein zweiter Klick oder ein Abbruch dazwischen schriebe ihn sonst noch einmal an.
                $this->lockAndRefresh($recall);
                $items = RecallItem::query()->whereKey($items->modelKeys())->where('status', RecallItemStatus::Open->value)->orderBy('id')->lockForUpdate()->get();
                if ($recall->status !== RecallStatus::Active || $items->isEmpty()) {
                    return false;
                }
                $dispatch = DocumentDispatch::query()->create([
                    'organization_id' => $recall->organization_id,
                    'document_kind' => Recall::DOCUMENT_KIND,
                    'document_id' => $recall->id,
                    'channel' => DocumentDispatch::CHANNEL_EMAIL,
                    'status' => DocumentDispatchStatus::Queued,
                    'recipient' => $email,
                    'meta' => ['customer_id' => $customer->id, 'item_ids' => $items->pluck('id')->all()],
                    'created_by' => $actor->id,
                ]);
                Mail::to($email)->queue(new RecallNoticeMail((int) $recall->id, (int) $customer->id, (int) $dispatch->id));
                foreach ($items as $item) {
                    $this->setItemStatus($item, RecallItemStatus::Notified, $actor);
                }

                return true;
            });
            $sent += (int) $isSent;
        }

        return ['sent' => $sent, 'without_email' => $withoutEmail];
    }

    /** Rücklauf über die Reklamation (MVP-922): Fall eröffnen und an der Position vermerken; die RMA läuft in der Akte. */
    public function openClaim(RecallItem $item, User $actor): ClaimCase {
        return DB::transaction(function () use ($item, $actor): ClaimCase {
            // Gesperrt neu gelesen: zwei Klicks legten sonst zwei Reklamationen an.
            $this->lockAndRefresh($item);
            if ($item->claim_case_id !== null && $item->claimCase !== null) {
                return $item->claimCase;
            }
            $recall = $item->recall()->firstOrFail();
            $organization = Organization::query()->withoutGlobalScopes()->findOrFail($item->organization_id);
            $claim = $this->claims->open($organization, $actor, array_filter([
                'title' => (string) __('recall.claim.title', ['number' => (string) $recall->number, 'title' => $recall->title]),
                'description' => $recall->reason,
                'source' => ClaimSource::Internal->value,
                'priority' => 'high',
                'severity' => 'major',
                'customer_id' => $item->customer_id,
                'stock_serial_id' => $item->stock_serial_id,
                'serial_no' => $item->serial?->serial_no,
            ], static fn (mixed $v): bool => $v !== null));
            $item->forceFill(['claim_case_id' => $claim->id])->save();

            return $claim;
        }, DeadlockRetry::ATTEMPTS);
    }

    /** Gesperrt neu gelesen; die Beziehungen des alten Stands gelten danach nicht mehr. */
    private function lockAndRefresh(Recall|RecallItem $model): void {
        $model->setRawAttributes($model->newQueryWithoutScopes()->whereKey($model->getKey())->lockForUpdate()->firstOrFail()->getAttributes())->syncOriginal();
        $model->unsetRelations();
    }

    /** @param list<array{part: string, serials: list<string>, order: string, certain: bool}>|null $components */
    private function item(Recall $recall, StockDelivery $delivery, ?StockSerial $serial, ?string $quantity, ?array $components = null): RecallItem {
        return RecallItem::query()->firstOrCreate(
            ['recall_id' => $recall->id, 'stock_delivery_id' => $delivery->id, 'stock_serial_id' => $serial?->id],
            [
                'organization_id' => $recall->organization_id,
                'customer_id' => $serial->customer_id ?? $delivery->customer_id,
                'quantity' => $quantity,
                'components' => $components,
                'status' => RecallItemStatus::Open->value,
            ],
        );
    }

    /** Sprachunabhängig, damit der Abbruch genau diese Sperren wiederfindet. */
    private function blockReason(Recall $recall): string {
        return (string) $recall->number;
    }
}
