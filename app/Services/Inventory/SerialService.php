<?php
/*
 * Created on   : Tue Jun 16 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SerialService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Enums\Claims\ClaimRmaStatus;
use App\Enums\Inventory\{OwnershipType, SerialSource, SerialStatus, StockState};
use App\Models\Article\{Article, ArticleVariant};
use App\Models\Claims\ClaimRmaReturn;
use App\Models\Customer\Customer;
use App\Models\Inventory\{StockDelivery, StockSerial, Warehouse};
use App\Models\Manufacturing\ManufacturingOrder;
use App\Services\Concerns\AssertsStatusTransition;
use App\Support\DecimalQty;
use CommonToolkit\Helper\Data\NumberHelper;
use Illuminate\Database\Eloquent\{Builder, Collection};
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Lebenslauf von Einzelseriennummern (Feature 047/048, E2): Erzeugen/Erfassen,
 * Ausliefern (Eigentumsübergang + Versandnachweis), Sperren/Entsperren,
 * Rücknahme, Verschrottung sowie Provenienz-/Echtheitsprüfung. Eine Seriennummer
 * existiert genau einmal je Organisation + Artikel (harte Dublettensperre).
 * Jeder Statuswechsel läuft über {@see moveTo()}: unter Zeilensperre, nach der
 * Übergangstabelle; hinter einer Sperre bewegt sich nur der gemerkte Status.
 */
class SerialService {
    use AssertsStatusTransition;

    private const int MATCH_LIMIT = 20;

    /** Rücknahme ins eigene Lager löst die Bindung an Kunde und Auslieferung. */
    private const array UNBOUND = ['customer_id' => null, 'stock_delivery_id' => null, 'shipped_at' => null, 'installed_manufacturing_order_id' => null];

    public function __construct(
        private readonly SerialNumberGenerator $generator,
        private readonly InventoryLedger $ledger,
    ) {}

    /** Registriert eine zugekaufte oder erzeugte Seriennummer; lehnt Duplikate ab. */
    public function register(ArticleVariant $variant, string $serialNo, SerialSource $source, ?Warehouse $warehouse = null, ?ManufacturingOrder $order = null, ?int $createdBy = null): StockSerial {
        $serialNo = trim($serialNo);
        if ($serialNo === '') {
            throw new RuntimeException('Leere Seriennummer.');
        }

        $articleId = (int) $variant->article_id;
        $duplicate = StockSerial::query()
            ->where('organization_id', $variant->organization_id)
            ->where('article_id', $articleId)
            ->where('serial_no', $serialNo)
            ->exists();
        if ($duplicate) {
            throw new RuntimeException('Seriennummer bereits vergeben: ' . $serialNo);
        }

        try {
            return StockSerial::query()->create([
                'organization_id' => $variant->organization_id,
                'article_id' => $articleId,
                'article_variant_id' => $variant->id,
                'serial_no' => $serialNo,
                'status' => ($warehouse !== null ? SerialStatus::InStock : SerialStatus::Created)->value,
                'source' => $source->value,
                'warehouse_id' => $warehouse?->id,
                'manufacturing_order_id' => $order?->id,
                'created_by' => $createdBy,
            ]);
        } catch (UniqueConstraintViolationException $e) {
            // Ein anderer Vorgang hat dieselbe Nummer eben angelegt; der Lesestand oben kannte sie noch nicht.
            throw new RuntimeException('Seriennummer bereits vergeben: ' . $serialNo, previous: $e);
        }
    }

    /**
     * Erzeugt fortlaufende Seriennummern für die Eigenfertigung.
     *
     * @return list<StockSerial>
     */
    public function generate(ArticleVariant $variant, int $count, ?Warehouse $warehouse = null, ?ManufacturingOrder $order = null, ?int $createdBy = null): array {
        if ($count < 1) {
            return [];
        }

        return DB::transaction(function () use ($variant, $count, $warehouse, $order, $createdBy): array {
            // Ein Zähler je Artikel: gleichzeitige Fertigmeldungen zögen sonst dieselbe Nummer. Wie das Anlegen am
            // Wareneingang nach dem Bestand — die Zeile einer bestehenden Nummer sperrt dagegen, wer sie ändert, davor.
            Article::query()->withoutGlobalScopes()->whereKey($variant->article_id)->lockForUpdate()->first();
            $serials = [];
            for ($i = 0; $i < $count; $i++) {
                $no = $this->generator->generateFor($variant);
                $serials[] = $this->register($variant, $no, SerialSource::Manufactured, $warehouse, $order, $createdBy);
            }

            return $serials;
        });
    }

    /**
     * Erfasst eine zugekaufte Seriennummer beim Wareneingang und prüft vorher die
     * Sperrliste: eine organisationsweit gesperrte Nummer (verloren/gestohlen/
     * Rückruf) wird abgewiesen. Kommt ein Stück vom Lieferanten zurück oder wurde
     * sein Eingang gegengebucht (MVP-1927), wird seine Nummer wieder eingelagert
     * statt als Dublette abgewiesen.
     */
    public function captureForReceipt(ArticleVariant $variant, string $serialNo, ?Warehouse $warehouse = null, ?int $createdBy = null): StockSerial {
        $this->assertNotBlocklisted((int) $variant->organization_id, $serialNo);
        $known = $this->lockKnown($variant, $serialNo);
        $reenters = $known?->status === SerialStatus::AtSupplier || ($known?->status === SerialStatus::Created && $known->source === SerialSource::Purchased);
        if ($warehouse instanceof Warehouse && $known instanceof StockSerial && $reenters && (int) $known->article_variant_id === (int) $variant->id) {
            return $this->moveTo($known, SerialStatus::InStock, ['warehouse_id' => $warehouse->id] + self::UNBOUND);
        }

        return $this->register($variant, $serialNo, SerialSource::Purchased, $warehouse, null, $createdBy);
    }

    /**
     * Nummern nacherfassen (MVP-1901): für Ware, die ohne Nummer im Lager liegt, oder deren Nummer noch anderswo steht
     * (umgelagert, vom Lieferanten zurück, aus einem Auftrag ausgebaut). Der Bestand ändert sich nicht; mehr Nummern
     * als Stücke im Lager weist der Dienst ab. Die schon erfassten Nummern zählen dabei nicht mit: frühere
     * Auslieferungen ließen ihre Nummern „auf Lager“ stehen.
     *
     * @param list<string> $serialNos
     * @return list<StockSerial>
     */
    public function capture(ArticleVariant $variant, Warehouse $warehouse, array $serialNos, SerialSource $source, ?int $createdBy = null): array {
        $serialNos = array_values(array_unique(array_filter(array_map(trim(...), $serialNos), static fn (string $no): bool => $no !== '')));

        return DB::transaction(function () use ($variant, $warehouse, $serialNos, $source, $createdBy): array {
            $known = StockSerial::query()->where('article_id', $variant->article_id)->whereIn('serial_no', $serialNos)->orderBy('id')->get()
                ->each(fn (StockSerial $serial): StockSerial => $this->lockAndRefresh($serial))
                ->keyBy('serial_no');
            $physical = $this->ledger->balance($variant, $warehouse, StockState::Physical, OwnershipType::Own);
            if (NumberHelper::comparePrecise((string) count($serialNos), $physical, InventoryLedger::SCALE) > 0) {
                throw new RuntimeException(trans_choice('inventory.serial.capture.error.exceeds_stock', count($serialNos), ['stock' => $this->displayQty($physical), 'warehouse' => $warehouse->name]));
            }

            $captured = [];
            foreach ($serialNos as $no) {
                $serial = $known->get($no);
                if (! $serial instanceof StockSerial) {
                    $this->assertNotBlocklisted((int) $variant->organization_id, $no);
                    $captured[] = $this->register($variant, $no, $source, $warehouse, null, $createdBy);

                    continue;
                }
                $this->assertCapturable($serial, $variant, $warehouse);
                $captured[] = $this->moveTo($serial, SerialStatus::InStock, ['warehouse_id' => $warehouse->id] + self::UNBOUND);
            }

            return $captured;
        });
    }

    private function assertCapturable(StockSerial $serial, ArticleVariant $variant, Warehouse $warehouse): void {
        if ((int) $serial->article_variant_id !== (int) $variant->id) {
            throw new RuntimeException((string) __('inventory.serial.capture.error.other_variant', ['serial' => $serial->serial_no]));
        }
        $elsewhere = match ($serial->status) {
            SerialStatus::InStock => (int) $serial->warehouse_id !== (int) $warehouse->id,
            // „Zurückgenommen“ gehört zu einer Rücksendung; erst wenn über alle entschieden ist, ist das Stück frei.
            SerialStatus::Returned => ! $this->inOpenReturn($serial),
            SerialStatus::Created, SerialStatus::AtSupplier, SerialStatus::Installed => true,
            SerialStatus::Shipped, SerialStatus::Blocked, SerialStatus::Scrapped => false,
        };
        if (! $elsewhere) {
            throw new RuntimeException((string) __('inventory.serial.capture.error.status', ['serial' => $serial->serial_no, 'status' => $serial->status->label()]));
        }
    }

    /**
     * Die schon erfasste Nummer dieses Artikels, gesperrt. Gesucht wird ungesperrt: eine Sperre auf eine Nummer, die es
     * noch nicht gibt, hielte gleichzeitige Wareneingänge auf.
     */
    public function lockKnown(ArticleVariant $variant, string $serialNo): ?StockSerial {
        $serial = StockSerial::query()->where('article_id', $variant->article_id)->where('serial_no', trim($serialNo))->first();

        return $serial instanceof StockSerial ? $this->lockAndRefresh($serial) : null;
    }

    /** Wirft, wenn die Seriennummer organisationsweit gesperrt ist. */
    public function assertNotBlocklisted(int $organizationId, string $serialNo): void {
        $blocked = StockSerial::query()
            ->where('organization_id', $organizationId)
            ->where('serial_no', trim($serialNo))
            ->where('status', SerialStatus::Blocked->value)
            ->exists();
        if ($blocked) {
            throw new RuntimeException('Seriennummer gesperrt: ' . trim($serialNo));
        }
    }

    /**
     * Auslieferbare Nummern der Variante in diesem Lager, gesperrt gelesen — vor dem Bestand (Sperrfolge
     * Seriennummer → Bestand → Buch). Jede genannte ID muss passen; eine unbekannte oder fremde ist ein Fehler.
     * Mit `$required` müssen es so viele sein wie die Menge, sonst höchstens so viele.
     *
     * @param list<int> $serialIds
     * @return Collection<int, StockSerial>
     */
    public function lockForIssue(ArticleVariant $variant, Warehouse $warehouse, array $serialIds, string $qty, bool $required): Collection {
        $serialIds = array_values(array_unique($serialIds));
        $qty = DecimalQty::positive($qty);
        if ($required && NumberHelper::comparePrecise($qty, NumberHelper::roundPrecise($qty, 0), InventoryLedger::SCALE) !== 0) {
            throw new RuntimeException((string) __('inventory.serial.issue.error.whole_qty'));
        }

        // Nur über den Schlüssel gesucht: die Organisation als Bedingung sperrte über ihren Index fremde Nummern mit (MVP-1944).
        $serials = StockSerial::query()->withoutGlobalScopes()
            ->whereKey($serialIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->where('organization_id', $variant->organization_id)
            ->values();
        if ($serials->count() !== count($serialIds)) {
            throw new RuntimeException((string) __('inventory.serial.issue.error.unknown'));
        }
        foreach ($serials as $serial) {
            if ((int) $serial->article_variant_id !== (int) $variant->id || (int) $serial->warehouse_id !== (int) $warehouse->id) {
                throw new RuntimeException((string) __('inventory.serial.issue.error.not_here', ['serial' => $serial->serial_no, 'warehouse' => $warehouse->name]));
            }
            $this->assertShippable($serial);
        }

        $count = (string) $serials->count();
        $surplus = NumberHelper::comparePrecise($count, $qty, InventoryLedger::SCALE);
        if ($surplus > 0) {
            throw new RuntimeException(trans_choice('inventory.serial.issue.error.too_many', (int) $count, ['chosen' => $count, 'qty' => $this->displayQty($qty)]));
        }
        if ($required && $surplus < 0) {
            $available = $this->shippable($variant, $warehouse)->count();
            // Sind zu wenige Nummern erfasst, nennt die Meldung das Nacherfassen — sonst säße die Ware fest.
            $key = NumberHelper::comparePrecise((string) $available, $qty, InventoryLedger::SCALE) < 0 ? 'missing' : 'too_few';
            throw new RuntimeException(trans_choice('inventory.serial.issue.error.' . $key, $key === 'missing' ? $available : (int) $count, ['chosen' => $count, 'qty' => $this->displayQty($qty), 'available' => $available, 'warehouse' => $warehouse->name]));
        }

        return $serials;
    }

    /** @return Builder<StockSerial> */
    public function shippable(ArticleVariant $variant, Warehouse $warehouse): Builder {
        return StockSerial::query()
            ->where('article_variant_id', $variant->id)
            ->where('warehouse_id', $warehouse->id)
            ->where('status', SerialStatus::InStock->value);
    }

    /** Bindet eine Seriennummer an eine Auslieferung und überträgt das Eigentum an den Kunden. */
    public function ship(StockSerial $serial, StockDelivery $delivery, ?Customer $customer = null): StockSerial {
        return DB::transaction(function () use ($serial, $delivery, $customer): StockSerial {
            $this->assertShippable($this->lockAndRefresh($serial));
            // Ein Packstück je Nummer: das einer früheren, wieder eingelagerten Auslieferung gilt nicht mehr.
            $serial->parcels()->detach();

            return $this->moveTo($serial, SerialStatus::Shipped, [
                'customer_id' => $customer instanceof Customer ? $customer->id : $delivery->customer_id,
                'stock_delivery_id' => $delivery->id,
                'warehouse_id' => null,
                'shipped_at' => Carbon::now(),
            ]);
        });
    }

    public function assertShippable(StockSerial $serial): void {
        if (! $serial->status->isShippable()) {
            throw new RuntimeException((string) __('inventory.serial.issue.error.status', ['serial' => $serial->serial_no, 'status' => $serial->status->label()]));
        }
    }

    /** Verbaut ein Stück in einem Fertigungsauftrag (MVP-1904). */
    public function install(StockSerial $serial, ManufacturingOrder $order): StockSerial {
        return $this->moveTo($serial, SerialStatus::Installed, ['warehouse_id' => null, 'installed_manufacturing_order_id' => $order->id]);
    }

    /** Umlagerung des Stücks: der Lagerort folgt, der Status bleibt. */
    public function relocate(StockSerial $serial, Warehouse $to): StockSerial {
        $this->lockAndRefresh($serial)->forceFill(['warehouse_id' => $to->id])->save();

        return $serial;
    }

    /** Sperrt eine Seriennummer (verloren/gestohlen/Rückruf) – kann nicht ausgeliefert werden. */
    public function block(StockSerial $serial, string $reason): StockSerial {
        return DB::transaction(function () use ($serial, $reason): StockSerial {
            $this->lockAndRefresh($serial);
            $this->assertStatusTransition($serial->status, SerialStatus::Blocked);
            $serial->forceFill(['status' => SerialStatus::Blocked, 'blocked_from_status' => $serial->status, 'blocked_reason' => $reason])->save();

            return $serial;
        });
    }

    /** Die Sperre bleibt, ihr Grund wechselt (ein anderer Rückruf hält das Stück). */
    public function changeBlockReason(StockSerial $serial, string $reason): StockSerial {
        return DB::transaction(function () use ($serial, $reason): StockSerial {
            $this->lockAndRefresh($serial);
            if ($serial->status !== SerialStatus::Blocked) {
                throw new RuntimeException((string) __('inventory.serial.error.not_blocked', ['serial' => $serial->serial_no, 'status' => $serial->status->label()]));
            }
            $serial->forceFill(['blocked_reason' => $reason])->save();

            return $serial;
        });
    }

    /** Hebt die Sperre auf und stellt den Status her, der dahinter steht (MVP-1903). */
    public function unblock(StockSerial $serial): StockSerial {
        return DB::transaction(function () use ($serial): StockSerial {
            $this->lockAndRefresh($serial);
            if ($serial->status !== SerialStatus::Blocked) {
                throw new RuntimeException((string) __('inventory.serial.error.not_blocked', ['serial' => $serial->serial_no, 'status' => $serial->status->label()]));
            }
            $serial->forceFill(['status' => $this->effectiveStatus($serial), 'blocked_from_status' => null, 'blocked_reason' => null])->save();

            return $serial;
        });
    }

    /** Status ohne die Sperre. Vor MVP-1903 gesperrte Nummern merkten ihn nicht; er folgt dann aus dem Datensatz. */
    public function effectiveStatus(StockSerial $serial): SerialStatus {
        if ($serial->status !== SerialStatus::Blocked) {
            return $serial->status;
        }

        return $serial->blocked_from_status ?? match (true) {
            $serial->warehouse_id === null => $serial->stock_delivery_id !== null ? SerialStatus::Shipped : SerialStatus::Created,
            default => $this->inOpenReturn($serial) ? SerialStatus::Returned : SerialStatus::InStock,
        };
    }

    private function inOpenReturn(StockSerial $serial): bool {
        return ClaimRmaReturn::query()->withoutGlobalScopes()
            ->where('stock_serial_id', $serial->id)
            ->whereIn('status', ClaimRmaStatus::heldValues())
            ->exists();
    }

    /**
     * Sperrt die Seriennummer und liest sie neu — vor dem Bestand (Sperrfolge Seriennummer → Bestand → Buch).
     * Nur in einer Transaktion sinnvoll.
     */
    public function lockAndRefresh(StockSerial $serial): StockSerial {
        $locked = $serial->newQueryWithoutScopes()->whereKey($serial->getKey())->lockForUpdate()->firstOrFail();
        $serial->setRawAttributes($locked->getAttributes())->syncOriginal();

        return $serial;
    }

    /**
     * Nimmt die Seriennummer einen Rückläufer an (MVP-1897)? „Verschrottet“ ist Endzustand. „Auf Lager“ bleibt
     * zulässig: Stücke, die vor MVP-1901 ausgeliefert wurden, stehen so im Bestand.
     */
    public function assertReturnable(StockSerial $serial): void {
        if ($serial->status === SerialStatus::Scrapped) {
            throw new RuntimeException((string) __('inventory.serial.return_rejected.scrapped', ['serial' => $serial->serial_no]));
        }
    }

    /** Rücknahme ins Lager; eine gesperrte Nummer (Rückruf, Verlust) bleibt gesperrt. */
    public function returnSerial(StockSerial $serial, ?Warehouse $warehouse = null): StockSerial {
        return DB::transaction(function () use ($serial, $warehouse): StockSerial {
            $this->assertReturnable($this->lockAndRefresh($serial));

            return $this->moveTo($serial, SerialStatus::Returned, [
                'warehouse_id' => $warehouse instanceof Warehouse ? $warehouse->id : $serial->warehouse_id,
                'installed_manufacturing_order_id' => null,
            ]);
        });
    }

    /** Wiedereinlagerung: „auf Lager“, ohne Kunden — eine gesperrte Nummer gibt nur das ausdrückliche Entsperren frei. */
    public function restock(StockSerial $serial, ?Warehouse $warehouse = null): StockSerial {
        return $this->moveTo($serial, SerialStatus::InStock, ($warehouse instanceof Warehouse ? ['warehouse_id' => $warehouse->id] : []) + self::UNBOUND);
    }

    /** Rücksendung an den Lieferanten; der Kunde bleibt als Herkunft vermerkt. */
    public function returnToSupplier(StockSerial $serial): StockSerial {
        return $this->moveTo($serial, SerialStatus::AtSupplier, ['warehouse_id' => null]);
    }

    /** Zurück an den Kunden (MVP-1902), etwa nach der Reparatur; eine gesperrte Nummer geht nicht hinaus. */
    public function returnToCustomer(StockSerial $serial, ?int $customerId): StockSerial {
        return DB::transaction(function () use ($serial, $customerId): StockSerial {
            if ($this->lockAndRefresh($serial)->status === SerialStatus::Blocked) {
                throw new RuntimeException((string) __('inventory.serial.error.blocked_to_customer', ['serial' => $serial->serial_no, 'reason' => (string) $serial->blocked_reason]));
            }

            return $this->moveTo($serial, SerialStatus::Shipped, ['warehouse_id' => null, 'customer_id' => $customerId ?? $serial->customer_id, 'shipped_at' => Carbon::now()]);
        });
    }

    public function scrap(StockSerial $serial): StockSerial {
        return $this->moveTo($serial, SerialStatus::Scrapped, ['warehouse_id' => null]);
    }

    /**
     * Nimmt einen Schritt zurück, dessen Lagerbuchung gegengebucht ist (MVP-1903): erlaubt, wenn der Schritt selbst
     * erlaubt war — deshalb kommt auch ein verschrottetes Stück zurück.
     *
     * @param array<string, mixed> $attributes
     */
    public function takeBack(StockSerial $serial, SerialStatus $previous, array $attributes = []): StockSerial {
        return DB::transaction(function () use ($serial, $previous, $attributes): StockSerial {
            $this->lockAndRefresh($serial);
            if ($previous === SerialStatus::InStock) {
                $attributes += self::UNBOUND;
            }
            if ($serial->status === SerialStatus::Blocked) {
                $serial->forceFill($attributes + ['blocked_from_status' => $previous])->save();

                return $serial;
            }
            if ($serial->status !== $previous) {
                $this->assertStatusTransition($previous, $serial->status);
            }
            $serial->forceFill($attributes + ['status' => $previous])->save();

            return $serial;
        });
    }

    /**
     * Statuswechsel unter der Zeilensperre. Eine gesperrte Nummer bleibt gesperrt, nur der Status dahinter wandert —
     * einzig das Verschrotten beendet auch die Sperre.
     *
     * @param array<string, mixed> $attributes
     */
    private function moveTo(StockSerial $serial, SerialStatus $target, array $attributes = []): StockSerial {
        return DB::transaction(function () use ($serial, $target, $attributes): StockSerial {
            $this->lockAndRefresh($serial);
            if ($serial->status === SerialStatus::Blocked && $target !== SerialStatus::Scrapped) {
                $serial->forceFill($attributes + ['blocked_from_status' => $target])->save();

                return $serial;
            }
            if ($serial->status !== $target) {
                $this->assertStatusTransition($serial->status, $target);
            }
            $serial->forceFill($attributes + ['status' => $target, 'blocked_from_status' => null])->save();

            return $serial;
        });
    }

    /** @param numeric-string $qty */
    private function displayQty(string $qty): string {
        return NumberHelper::toGermanFormat($qty, InventoryLedger::SCALE, trimTrailingZeros: true);
    }

    /** Betrugs-/Garantieprüfung: wurde diese Seriennummer tatsächlich an diesen Kunden ausgeliefert? */
    public function wasShippedTo(int $organizationId, string $serialNo, Customer $customer): bool {
        return StockSerial::query()
            ->where('organization_id', $organizationId)
            ->where('serial_no', trim($serialNo))
            ->where('customer_id', $customer->id)
            ->whereIn('status', [SerialStatus::Shipped->value, SerialStatus::Returned->value, SerialStatus::AtSupplier->value])
            ->exists();
    }

    /**
     * Geräte-Pass: alle Seriennummern dieses Texts (Echtheits-/Statusprüfung). Eindeutig ist eine Nummer nur je
     * Artikel — bei mehreren Treffern entscheidet der Aufrufer, geraten wird nicht.
     *
     * @return Collection<int, StockSerial>
     */
    public function matches(int $organizationId, string $serialNo): Collection {
        return StockSerial::query()
            ->where('organization_id', $organizationId)
            ->where('serial_no', trim($serialNo))
            ->orderBy('id')
            ->limit(self::MATCH_LIMIT)
            ->get();
    }
}
