<?php
/*
 * Created on   : Sat Aug 16 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : BoqDocumentFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Gaeb;

use App\Enums\Gaeb\GaebPhase;
use App\Models\Gaeb\{BillOfQuantity, BoqCatalogAssignment, BoqItem, BoqSection};
use App\Services\Takeoff\TakeoffService;
use CommonToolkit\Enums\CurrencyCode;
use CommonToolkit\ValueObjects\Money;
use ERechnungToolkit\Entities\Gaeb\{GaebBoq, GaebCatalog, GaebCatalogAssignment, GaebChangeOrder, GaebCostApproach, GaebCostType, GaebItem, GaebQuantitySplit, GaebSection, GaebSubDescription, GaebTextComplement, GaebTotals, GaebUpComponent};
use ERechnungToolkit\Enums\{GaebChangeOrderInitiator, GaebChangeOrderPhase, GaebChangeOrderStatus, GaebItemType, GaebMarkupType};

/**
 * Übersetzt ein gespeichertes Leistungsverzeichnis in das formatneutrale
 * Dokument des erechnung-toolkits (Feature 108). Die Formatlogik selbst liegt
 * im Toolkit — hier steht nur die Zuordnung der eigenen Datenhaltung.
 */
class BoqDocumentFactory {
    /** Beträge mit der Skala der Modelle: GAEB-Einheitspreise tragen 1/10 Cent. */
    private const int PRICE_SCALE = 4;

    public function __construct(private readonly TakeoffService $takeoffs) {}

    public function fromModel(BillOfQuantity $boq, GaebPhase $phase): GaebBoq {
        $boq->loadMissing(['sections', 'items', 'changeOrders']);

        $sections = [];
        foreach ($boq->sections->sortBy('position') as $section) {
            $sections[] = $this->section($section, $boq);
        }

        $items = [];
        foreach ($boq->items->sortBy('position') as $item) {
            $items[] = $this->item($item, $boq, $phase);
        }

        $components = [];
        foreach ($boq->up_components ?? [] as $component) {
            $components[] = new GaebUpComponent(
                no: (int) $component['no'],
                label: $component['label'] ?? null,
                category: $component['category'] ?? null,
            );
        }

        return new GaebBoq(
            version: $boq->gaeb_version ?? '3.3',
            phaseCode: $phase->value,
            projectName: $boq->name,
            externalId: $boq->external_id,
            sections: $sections,
            items: $items,
            upComponents: $components,
            totals: $this->totals($boq->totals, $boq->currency),
            currency: $boq->currency,
            catalogs: $this->catalogs($boq),
            changeOrders: $this->changeOrders($boq),
            costTypes: $this->costTypes($boq),
            preamble: $boq->preamble ?? [],
            bidCommentPermitted: $boq->is_bid_comment_permitted,
            ordinalMask: $boq->ordinal_mask,
        );
    }

    private function section(BoqSection $section, BillOfQuantity $boq): GaebSection {
        $parent = $section->parent_id !== null
            ? $boq->sections->firstWhere('id', $section->parent_id)
            : null;

        return new GaebSection(
            reference: $section->reference_no,
            parentReference: $parent?->reference_no,
            label: $section->label,
            position: $section->position,
            totals: $this->totals($section->totals, $boq->currency),
            externalId: $section->external_id,
            catalogAssignments: $this->assignments($section->catalogAssignments),
        );
    }

    private function item(BoqItem $item, BillOfQuantity $boq, GaebPhase $phase): GaebItem {
        $section = $item->boq_section_id !== null
            ? $boq->sections->firstWhere('id', $item->boq_section_id)
            : null;

        $complements = [];
        foreach ($item->text_complements ?? [] as $complement) {
            $complements[] = new GaebTextComplement(
                mark: (string) $complement['mark'],
                kind: $complement['kind'] ?? null,
                caption: $complement['caption'] ?? null,
                body: $complement['body'] ?? null,
                tail: $complement['tail'] ?? null,
            );
        }

        $subDescriptions = [];
        foreach ($item->sub_descriptions ?? [] as $sub) {
            $subDescriptions[] = new GaebSubDescription(
                no: $sub['no'] ?? null,
                quantity: $sub['quantity'] ?? null,
                unit: $sub['unit'] ?? null,
            );
        }

        return new GaebItem(
            reference: $item->reference_no,
            sectionReference: $section?->reference_no,
            type: GaebItemType::from($item->type->value),
            shortText: $item->short_text,
            longText: $item->long_text,
            quantity: $item->quantity?->getNumericValue(),
            unit: $item->unit,
            unitPrice: $item->unit_price,
            totalPrice: $item->total_price,
            provisionKind: $item->provision_kind,
            alternativeGroup: $item->alternative_group,
            alternativeNo: $item->alternative_no,
            markupType: GaebMarkupType::tryFrom((string) $item->markup_type),
            textComplements: $complements,
            subDescriptions: $subDescriptions,
            unitPriceComponents: $this->shares($item->unit_price_components, $item->currency),
            changeOrderNo: $item->change_order_no,
            changeOrderStatus: $item->change_order_status !== null
                ? GaebChangeOrderStatus::from($item->change_order_status->value)
                : null,
            notOffered: $item->not_offered,
            notApplicable: $item->not_applicable,
            quantityToBeDetermined: $item->free_quantity,
            hourlyItem: $item->hourly_item,
            discountPercent: $item->discount_percent,
            vatRate: $item->vat_rate,
            // Ohne Freischaltung des Auftraggebers kein Bieterkommentar in der Datei (MVP-1298).
            bidderComment: $boq->is_bid_comment_permitted === false ? null : $item->bidder_comment,
            alternativeBidStatus: $item->alternative_bid_status,
            externalId: $item->external_id,
            position: $item->position,
            catalogAssignments: $this->assignments($item->catalogAssignments),
            quantitySplits: $this->splits($item),
            costApproaches: $this->costApproaches($item),
            // MVP-1058: Aufmaß nach REB 23.003 nur in der Mengenermittlung (X31).
            takeoffLines: $phase === GaebPhase::QuantitySurvey ? $this->takeoffs->gaebLinesFor($item) : [],
        );
    }

    /**
     * Kostenarten des LV (X52, MVP-647) — sie stehen im Kopf, weil ein Betrieb
     * nach Kostenart zuschlägt, nicht je Position.
     *
     * @return list<GaebCostType>
     */
    private function costTypes(BillOfQuantity $boq): array {
        $types = [];
        foreach ($boq->costTypes as $type) {
            $types[] = new GaebCostType(
                key: $type->cost_key,
                description: $type->description,
                unit: $type->unit,
                markup: $type->markup_percent === null ? null : (string) $type->markup_percent,
            );
        }

        return $types;
    }

    /**
     * Kostenansätze einer Position (X52).
     *
     * @return list<GaebCostApproach>
     */
    private function costApproaches(BoqItem $item): array {
        $approaches = [];
        foreach ($item->costApproaches as $approach) {
            $approaches[] = new GaebCostApproach(
                costTypeKey: $approach->cost_key,
                quantity: $approach->quantity === null ? null : (string) $approach->quantity,
                unit: $approach->unit,
                performance: $approach->performance === null ? null : (string) $approach->performance,
                value: $approach->value === null ? null : (string) $approach->value,
            );
        }

        return $approaches;
    }

    /**
     * Nachtragsköpfe des LV. Ein LV trägt mehrere nebeneinander; die Positionen
     * verweisen über ihre Nachtragsnummer darauf.
     *
     * @return list<GaebChangeOrder>
     */
    private function changeOrders(BillOfQuantity $boq): array {
        $orders = [];
        foreach ($boq->changeOrders as $order) {
            $orders[] = new GaebChangeOrder(
                number: $order->number,
                phase: $order->phase !== null ? GaebChangeOrderPhase::from($order->phase->value) : null,
                status: $order->status !== null ? GaebChangeOrderStatus::from($order->status->value) : null,
                initiator: $order->initiator !== null ? GaebChangeOrderInitiator::from($order->initiator->value) : null,
                reason: $order->reason,
                contractReference: $order->contract_reference,
                date: $order->date?->format('Y-m-d'),
            );
        }

        return $orders;
    }

    /**
     * Katalogdefinitionen des LV — ohne sie wäre eine Zuordnung ein Schlüssel
     * ohne Bedeutung.
     *
     * @return list<GaebCatalog>
     */
    private function catalogs(BillOfQuantity $boq): array {
        $catalogs = [];
        foreach ($boq->catalogs as $catalog) {
            $catalogs[] = new GaebCatalog(
                id: $catalog->catalog_key,
                type: $catalog->type,
                name: $catalog->name,
                assignType: $catalog->assign_type,
            );
        }

        return $catalogs;
    }

    /**
     * @param  iterable<BoqCatalogAssignment>  $assignments
     * @return list<GaebCatalogAssignment>
     */
    private function assignments(iterable $assignments): array {
        $out = [];
        foreach ($assignments as $assignment) {
            $out[] = new GaebCatalogAssignment(
                catalogId: $assignment->catalog_key,
                code: $assignment->code,
                quantity: $assignment->quantity,
            );
        }

        return $out;
    }

    /**
     * Teilmengen mit ihren eigenen Zuordnungen.
     *
     * @return list<GaebQuantitySplit>
     */
    private function splits(BoqItem $item): array {
        $splits = [];
        foreach ($item->quantitySplits as $split) {
            $splits[] = new GaebQuantitySplit(
                quantity: $split->quantity,
                percent: $split->percent,
                catalogAssignments: $this->assignments($split->catalogAssignments),
            );
        }

        return $splits;
    }

    /** @param array<string, string|null>|null $totals */
    private function totals(?array $totals, CurrencyCode $currency): ?GaebTotals {
        if ($totals === null) {
            return null;
        }

        return new GaebTotals(
            total: $this->money($totals['total'] ?? null, $currency),
            discountPercent: $totals['discount_percent'] ?? null,
            discountAmount: $this->money($totals['discount_amount'] ?? null, $currency),
            totalAfterDiscount: $this->money($totals['total_after_discount'] ?? null, $currency),
            vatRate: $totals['vat_rate'] ?? null,
            totalNet: $this->money($totals['total_net'] ?? null, $currency),
            vatAmount: $this->money($totals['vat_amount'] ?? null, $currency),
            totalGross: $this->money($totals['total_gross'] ?? null, $currency),
        );
    }

    /** Betrag aus dem gespeicherten Summen-JSON; Beträge sind dort Dezimalstrings. */
    private function money(mixed $value, CurrencyCode $currency): ?Money {
        return is_string($value) || is_int($value)
            ? Money::ofNullable((string) $value, $currency, self::PRICE_SCALE)
            : null;
    }

    /**
     * Einheitspreisanteile: im Modell Dezimalstrings, im Toolkit Money.
     *
     * @param  array<int|string, mixed>|null  $components
     * @return list<Money>
     */
    private function shares(?array $components, CurrencyCode $currency): array {
        $shares = [];
        foreach (array_values($components ?? []) as $value) {
            $share = $this->money($value, $currency);
            if ($share !== null) {
                $shares[] = $share;
            }
        }

        return $shares;
    }
}
