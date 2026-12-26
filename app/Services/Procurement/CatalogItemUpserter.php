<?php
/*
 * Created on   : Sat Jun 27 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CatalogItemUpserter.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Procurement;

use App\Enums\Procurement\CatalogItemStatus;
use App\Models\Supplier\{SupplierCatalogItem, SupplierCatalogItemPrice, SupplierCatalogSource};
use CommonToolkit\Enums\HashAlgorithm;
use CommonToolkit\Helper\Data\{CryptoHelper, JsonHelper};
use CommonToolkit\ValueObjects\{Decimal, Money};
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Gemeinsame Persistenz für Katalogimporte (Feature 050) — unabhängig vom
 * Quellformat (CSV, DATANORM, …). Nimmt bereits normalisierte Datensätze
 * (Zielfeld => Wert) entgegen und garantiert:
 *  - Idempotenz über einen Rohdaten-Hash je Datensatz,
 *  - historisierte Einkaufspreise (Snapshot bei Erstimport und Preisänderung),
 *  - Abkündigung nicht mehr gelisteter Artikel (ohne Löschung),
 *  - Kalkulationswarnung bei EK-Anstieg unter die Mindestmarge (MVP-094).
 * Der interne Artikelstamm wird nie berührt.
 */
class CatalogItemUpserter {
    public const int SCALE = 4;

    public function __construct(private readonly ?PriceChangeAlertService $alerts = null) {}

    /**
     * @param  list<array<string, mixed>>  $records  normalisierte Datensätze (Zielfeld => Wert)
     * @param  bool  $snapshot  true = Datei ist ein Voll-Snapshot (nicht enthaltene
     *                          Artikel werden abgekündigt); false = Delta/Änderungsdatei
     *                          (Feature 107: DATANORM-.002/DATPREIS), Bestand bleibt.
     * @return array{rows: int, created: int, updated: int, unchanged: int, price_changed: int, discontinued: int}
     */
    public function persist(SupplierCatalogSource $source, array $records, string $rawContent, bool $snapshot = true): array {
        $now = Carbon::now();

        return DB::transaction(function () use ($source, $records, $rawContent, $now, $snapshot): array {
            $summary = ['rows' => 0, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'price_changed' => 0, 'discontinued' => 0];
            $seen = [];

            foreach ($records as $values) {
                /** @var list<array{min_qty: mixed, unit_price: mixed}>|null $tiers */
                $tiers = is_array($values['tiers'] ?? null) ? $values['tiers'] : null;
                unset($values['tiers']); // kein Modellfeld; separat als Staffeln gepflegt

                $externalNo = trim((string) ($values['external_no'] ?? ''));
                if ($externalNo === '') {
                    continue; // Datensatz ohne Schlüssel wird übersprungen.
                }
                $summary['rows']++;

                // Attribute deterministisch in den Hash (Array-Werte, MVP-541):
                // ksort macht ihn unabhängig von der Mapping-Reihenfolge.
                if (is_array($values['extra_attributes'] ?? null)) {
                    ksort($values['extra_attributes']);
                }
                // Staffeln gehen in den Hash ein, damit reine Staffeländerungen erkannt werden.
                $hash = CryptoHelper::hash(implode('|', array_map(fn ($v) => is_array($v) ? JsonHelper::encode($v) : (string) $v, $values)) . '#' . $this->tierSignature($tiers), HashAlgorithm::SHA1);

                $item = SupplierCatalogItem::query()
                    ->where('supplier_catalog_source_id', $source->id)
                    ->where('external_no', $externalNo)
                    ->first();

                if ($item === null) {
                    $item = new SupplierCatalogItem($values);
                    $item->organization_id = $source->organization_id;
                    $item->supplier_catalog_source_id = $source->id;
                    $item->supplier_id = $source->supplier_id;
                    $item->status = CatalogItemStatus::New;
                    $item->raw_hash = $hash;
                    $item->last_seen_at = $now;
                    $item->save();
                    $seen[$item->id] = true;
                    $this->snapshotPrice($item, $now);
                    $this->syncTiers($item, $tiers);
                    $summary['created']++;

                    continue;
                }

                $seen[$item->id] = true;
                $item->last_seen_at = $now;

                if ($snapshot && $item->raw_hash === $hash) {
                    if ($item->status === CatalogItemStatus::Discontinued) {
                        $item->status = CatalogItemStatus::New;
                    }
                    $item->save();
                    $summary['unchanged']++;

                    continue;
                }

                $oldPrice = $item->purchase_price?->getAmount();
                $oldGtin = $item->gtin;
                $oldAvailability = $item->availability;
                $wasLinked = $item->article_id !== null;
                $item->fill($values);

                if (! $snapshot) {
                    // Delta-Läufe (Änderungsdatei/DATPREIS/RAB, Feature 107) tragen nur
                    // Teilfelder: Idempotenz über den Ist-Vergleich statt Datei-Hash,
                    // und raw_hash bleibt der des letzten Voll-Snapshots — sonst
                    // kippte der Hash bei jedem Wechsel der Dateiart hin und her
                    // (aufgeblähte „updated"-Zähler ohne fachliche Änderung).
                    if (! $this->deltaChanged($item, $values) && ! $this->tiersChanged($item, $tiers)) {
                        if ($item->status === CatalogItemStatus::Discontinued) {
                            $item->status = CatalogItemStatus::New;
                        }
                        $item->save();
                        $summary['unchanged']++;

                        continue;
                    }
                    // Fachliche Änderung per Delta: den Snapshot-Hash invalidieren
                    // (Spalte ist not-null → Leerstring), damit der nächste
                    // Vollimport den Artikel neu bewertet und z. B. einen
                    // zwischenzeitlich geänderten Preis zurücksetzt.
                    $item->raw_hash = '';
                } else {
                    $item->raw_hash = $hash;
                }
                if ($item->status === CatalogItemStatus::Discontinued) {
                    $item->status = CatalogItemStatus::New;
                }
                // Konflikt: ein verknüpfter Artikel ändert seine Identität (EAN/GTIN)
                // — keine stille Mutation, sondern manuelle Prüfung (MVP-094).
                if ($wasLinked && $this->gtinChanged($oldGtin, $item->gtin)) {
                    $item->status = CatalogItemStatus::Conflict;
                }
                $item->save();

                if ($this->priceChanged($oldPrice, $item->purchase_price?->getAmount())) {
                    $this->snapshotPrice($item, $now);
                    $summary['price_changed']++;
                    ($this->alerts ?? app(PriceChangeAlertService::class))
                        ->evaluate($item, $oldPrice, $item->purchase_price?->getAmount() ?? '0');
                }

                // Verfügbarkeitsänderung eines verknüpften Artikels → Warnung,
                // sofern offene Vorgänge betroffen sind (MVP-094).
                if (trim((string) $oldAvailability) !== trim((string) $item->availability)) {
                    ($this->alerts ?? app(PriceChangeAlertService::class))
                        ->evaluateAvailability($item, $oldAvailability, $item->availability);
                }
                $this->syncTiers($item, $tiers);
                $summary['updated']++;
            }

            if ($snapshot) {
                $summary['discontinued'] = $this->discontinue(array_values(array_filter(
                    $source->items()->pluck('id')->all(),
                    static fn (int $id): bool => ! isset($seen[$id])
                )));
            }

            $source->forceFill([
                'last_imported_at' => $now,
                'last_file_hash' => CryptoHelper::hash($rawContent, HashAlgorithm::SHA1),
            ])->save();

            return [
                'rows' => (int) $summary['rows'],
                'created' => (int) $summary['created'],
                'updated' => (int) $summary['updated'],
                'unchanged' => (int) $summary['unchanged'],
                'price_changed' => (int) $summary['price_changed'],
                'discontinued' => (int) $summary['discontinued'],
            ];
        });
    }

    /**
     * Kündigt Katalogartikel ab. Verknüpfte werden NICHT still abgekündigt,
     * sondern als Konflikt markiert (lokale Referenz vorhanden).
     *
     * @param  list<int>  $itemIds
     * @return int abgekündigte Artikel, ohne die Konflikte
     */
    public function discontinue(array $itemIds): int {
        $discontinued = 0;
        // Große Kataloge führen mehr Artikel, als MySQL Platzhalter je Abfrage nimmt (65.535).
        foreach (array_chunk($itemIds, 1000) as $ids) {
            SupplierCatalogItem::query()
                ->whereIn('id', $ids)
                ->whereNotNull('article_id')
                ->where('status', '!=', CatalogItemStatus::Conflict->value)
                ->update(['status' => CatalogItemStatus::Conflict->value]);

            $discontinued += SupplierCatalogItem::query()
                ->whereIn('id', $ids)
                ->whereNull('article_id')
                ->where('status', '!=', CatalogItemStatus::Discontinued->value)
                ->update(['status' => CatalogItemStatus::Discontinued->value]);
        }

        return $discontinued;
    }

    /**
     * Ob ein Delta-Record den Bestand fachlich ändert. Nur die gelieferten
     * Felder zählen (last_seen_at ist immer dirty), und numerische Werte
     * werden wertgleich verglichen — SQLite normalisiert Dezimal-Strings
     * („2.0950" → „2.095"), was einen rohen String-Vergleich täuschen würde.
     *
     * @param  array<string, mixed>  $values
     */
    private function deltaChanged(SupplierCatalogItem $item, array $values): bool {
        foreach ($item->getDirty() as $key => $newValue) {
            if (! array_key_exists($key, $values)) {
                continue;
            }
            $old = $item->getRawOriginal($key);
            $oldValue = (string) (is_scalar($old) ? $old : '');
            $new = (string) (is_scalar($newValue) ? $newValue : '');
            if (is_numeric($oldValue) && is_numeric($new) && bccomp($oldValue, $new, self::SCALE) === 0) {
                continue;
            }

            return true;
        }

        return false;
    }

    /**
     * Ob ein Delta-Record die Staffeln ändert; null heißt „nicht übertragen".
     *
     * @param  list<array{min_qty: mixed, unit_price: mixed}>|null  $tiers
     */
    private function tiersChanged(SupplierCatalogItem $item, ?array $tiers): bool {
        if ($tiers === null) {
            return false;
        }

        $parts = static function (iterable $rows): array {
            $out = [];
            foreach ($rows as $row) {
                $price = $row['unit_price'] instanceof Money ? $row['unit_price']->getAmount() : $row['unit_price'];
                $out[] = Decimal::ofNullable((string) $row['min_qty'], self::SCALE)?->getValue() . ':' . Decimal::ofNullable((string) $price, self::SCALE)?->getValue();
            }
            sort($out);

            return $out;
        };

        return $parts($tiers) !== $parts($item->priceTiers()->get());
    }

    /** Identitätsänderung: beide GTIN gesetzt und unterschiedlich (Neuvergabe ≠ Anreicherung). */
    private function gtinChanged(?string $old, ?string $new): bool {
        $old = trim((string) $old);
        $new = trim((string) $new);

        return $old !== '' && $new !== '' && $old !== $new;
    }

    private function priceChanged(?string $old, ?string $new): bool {
        if ($old === null || $new === null || ! is_numeric($old) || ! is_numeric($new)) {
            return $old !== $new;
        }

        return bccomp($old, $new, self::SCALE) !== 0;
    }

    /**
     * Signatur der Staffeln für die Hash-Bildung (sortiert, deterministisch).
     *
     * @param  list<array{min_qty: mixed, unit_price: mixed}>|null  $tiers
     */
    private function tierSignature(?array $tiers): string {
        if ($tiers === null || $tiers === []) {
            return '';
        }
        $parts = array_map(
            fn (array $t): string => trim((string) ($t['min_qty'] ?? '')) . ':' . trim((string) ($t['unit_price'] ?? '')),
            $tiers,
        );
        sort($parts);

        return implode(';', $parts);
    }

    /**
     * Synchronisiert die Preisstaffeln (ersetzen). null = das Format pflegt keine
     * Staffeln → bestehende bleiben unangetastet; [] = leeren.
     *
     * @param  list<array{min_qty: mixed, unit_price: mixed}>|null  $tiers
     */
    private function syncTiers(SupplierCatalogItem $item, ?array $tiers): void {
        if ($tiers === null) {
            return;
        }

        $item->priceTiers()->delete();
        foreach ($tiers as $tier) {
            $minQty = trim((string) ($tier['min_qty'] ?? ''));
            $unitPrice = trim((string) ($tier['unit_price'] ?? ''));
            if (! is_numeric($minQty) || ! is_numeric($unitPrice)) {
                continue;
            }
            $item->priceTiers()->create([
                'min_qty' => $minQty,
                'unit_price' => $unitPrice,
                'currency' => $item->currency ?? 'EUR',
            ]);
        }
    }

    private function snapshotPrice(SupplierCatalogItem $item, Carbon $at): void {
        if ($item->purchase_price === null) {
            return;
        }

        SupplierCatalogItemPrice::query()->create([
            'supplier_catalog_item_id' => $item->id,
            'purchase_price' => $item->purchase_price,
            'currency' => $item->currency ?? 'EUR',
            'captured_at' => $at,
        ]);
    }
}
