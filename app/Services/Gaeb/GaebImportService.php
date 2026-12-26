<?php
/*
 * Created on   : Sun Jun 28 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : GaebImportService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Gaeb;

use App\Enums\Applications\ApplicationOpportunityStatus;
use App\Enums\Gaeb\{BoqItemStatus, BoqItemType, BoqProgressSource, GaebImportStatus, GaebPhase};
use App\Models\Applications\ApplicationOpportunity;
use App\Models\Gaeb\{BillOfQuantity, BoqCatalog, BoqCatalogAssignment, BoqChangeOrder, BoqItem, BoqItemPriceSnapshot, BoqItemQuantitySplit, BoqSection, GaebImport};
use CommonToolkit\Helper\Data\{CryptoHelper, StringHelper};
use CommonToolkit\ValueObjects\Money;
use ERechnungToolkit\Entities\Gaeb\{GaebBoq, GaebCatalogAssignment, GaebItem, GaebQuantitySplit, GaebTotals};
use ERechnungToolkit\Enums\GaebFormat;
use ERechnungToolkit\Helper\Gaeb\GaebTakeoffCalculator;
use ERechnungToolkit\Parsers\{Gaeb90Parser, GaebReader};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * GAEB-Importstrecke (Feature 049, MVP-081/082): parsen → Preflight → bei
 * sauberem Befund LV-Kopf, Abschnitte, Positionen und Preis-Snapshots schreiben.
 *
 * Ein Lauf mit blockierenden Preflight-Fehlern erzeugt nur ein Protokoll
 * ({@see GaebImport} im Status PreflightFailed) und schreibt keine Positionen.
 * Ein Reimport in ein bestehendes LV darf Positionen mit Ausführungsbezug nicht
 * still überschreiben — solche Fälle brechen mit {@see BoqImportConflictException}
 * ab; der Lauf steht mit Status Conflict und Vergleichsangaben im Protokoll.
 */
class GaebImportService {
    public function __construct(
        private readonly GaebReader $reader,
        private readonly GaebPreflight $preflight,
        private readonly BoqProgressService $progress,
        private readonly GaebTakeoffCalculator $takeoff,
    ) {}

    /**
     * @param array{
     *     project_id?: int|null,
     *     diary_entry_id?: int|null,
     *     created_by?: int|null,
     *     bill_of_quantity_id?: int|null,
     *     name?: string|null
     * } $options
     */
    public function import(string $content, string $filename, int $organizationId, array $options = []): GaebImport {
        // Der Hash beschreibt die Datei, wie sie hereinkam — vor jeder
        // Umkodierung, damit derselbe Upload denselben Hash behält.
        $fileHash = CryptoHelper::hash($content);

        try {
            // Alle drei Formatfamilien: die Familie kommt aus dem Inhalt, nicht
            // aus der Endung, und die alte Codepage wird dabei aufgelöst.
            $format = $this->reader->detect($content, $filename);
            $parsed = $this->reader->read($content, $filename);
        } catch (InvalidArgumentException $e) {
            return GaebImport::query()->create([
                'organization_id' => $organizationId,
                'filename' => $filename,
                'file_hash' => $fileHash,
                'status' => GaebImportStatus::PreflightFailed,
                'preflight' => ['ok' => false, 'errors' => [$e->getMessage()], 'warnings' => [], 'meta' => []],
                'created_by' => $options['created_by'] ?? null,
            ]);
        }

        $report = $this->preflight->check($parsed);
        $report['warnings'] = array_merge($report['warnings'], $parsed->getWarnings(), $this->vendorRecordWarnings($content, $format));

        if (!$report['ok']) {
            return GaebImport::query()->create([
                'organization_id' => $organizationId,
                'filename' => $filename,
                'source_format' => $format->value,
                'file_hash' => $fileHash,
                'gaeb_version' => $parsed->getVersion(),
                'phase' => GaebPhase::fromCode($parsed->getPhaseCode()),
                'status' => GaebImportStatus::PreflightFailed,
                'section_count' => $parsed->countSections(),
                'item_count' => $parsed->countItems(),
                'preflight' => $report,
                'created_by' => $options['created_by'] ?? null,
            ]);
        }

        $targetId = $options['bill_of_quantity_id'] ?? null;
        $target = $targetId !== null
            ? BillOfQuantity::query()->findOrFail($targetId)
            : null;

        // Der abgewiesene Reimport bleibt im Protokoll (MVP-1582): der Eintrag entsteht
        // vor der Import-Transaktion und überlebt den Abbruch.
        $conflicts = $target !== null ? $this->reimportConflicts($target, $parsed) : [];
        if ($target !== null && $conflicts !== []) {
            $refs = array_column($conflicts, 'ref');
            $report['ok'] = false;
            $report['errors'][] = (string) __('gaeb.flash.conflict', ['refs' => implode(', ', $refs)]);
            $report['conflicts'] = $conflicts;

            throw new BoqImportConflictException($refs, GaebImport::query()->create([
                'organization_id' => $organizationId,
                'bill_of_quantity_id' => $target->id,
                'filename' => $filename,
                'source_format' => $format->value,
                'file_hash' => $fileHash,
                'gaeb_version' => $parsed->getVersion(),
                'phase' => GaebPhase::fromCode($parsed->getPhaseCode()),
                'status' => GaebImportStatus::Conflict,
                'section_count' => $parsed->countSections(),
                'item_count' => $parsed->countItems(),
                'preflight' => $report,
                'created_by' => $options['created_by'] ?? null,
            ]));
        }

        return DB::transaction(function () use ($parsed, $filename, $organizationId, $options, $fileHash, $report, $target, $format): GaebImport {
            $boq = $target ?? BillOfQuantity::query()->create([
                'organization_id' => $organizationId,
                'project_id' => $options['project_id'] ?? null,
                'diary_entry_id' => $options['diary_entry_id'] ?? null,
                'name' => $options['name'] ?? ($parsed->getProjectName() ?? $filename),
                'external_id' => $parsed->getExternalId(),
                'gaeb_version' => $parsed->getVersion(),
                // Die Gegenseite erwartet das Herkunftsformat zurück (D6).
                'source_format' => $format->value,
                'ordinal_mask' => $this->ordinalMask($parsed),
                'up_components' => $this->mapUpComponents($parsed),
                'totals' => $this->mapTotals($parsed->getTotals()),
                'preamble' => $parsed->getPreamble() !== [] ? $parsed->getPreamble() : null,
                'is_bid_comment_permitted' => $parsed->isBidCommentPermitted(),
                'phase' => GaebPhase::fromCode($parsed->getPhaseCode()),
                'status' => BoqItemStatus::Imported,
                'created_by' => $options['created_by'] ?? null,
            ]);

            if ($target !== null) {
                // Die Vorbemerkungen gehören zur Datei wie die Positionen (MVP-1303). Die
                // Freischaltung der Bieterkommentare steht nur in der Aufforderung; ein
                // Angebot (X84) sagt dazu nichts und lässt sie stehen (MVP-1298).
                $boq->update([
                    'preamble' => $parsed->getPreamble() !== [] ? $parsed->getPreamble() : null,
                    'is_bid_comment_permitted' => $parsed->isBidCommentPermitted() ?? $boq->is_bid_comment_permitted,
                    'ordinal_mask' => $this->ordinalMask($parsed) ?? $boq->ordinal_mask,
                ]);
                // Reimport ohne Ausführungsbezug: alte Struktur ersetzen.
                $boq->items()->delete();
                $boq->sections()->delete();
                $knownTypes = $boq->catalogs()->pluck('type', 'catalog_key')->all();
                $boq->catalogs()->delete();
                $boq->catalogAssignments()->delete();
            }

            $this->persistCatalogs($boq, $organizationId, $parsed, $knownTypes ?? []);
            $this->persistCostTypes($boq, $organizationId, $parsed);
            $this->persistChangeOrders($boq, $organizationId, $parsed);

            // Kommentare ohne Freischaltung werden nicht übernommen (MVP-1298) — der Befund steht im Protokoll.
            $dropped = $boq->is_bid_comment_permitted === false
                ? count(array_filter($parsed->getItems(), static fn (GaebItem $item): bool => $item->getBidderComment() !== null))
                : 0;
            if ($dropped > 0) {
                $report['warnings'][] = (string) __('gaeb.preflight.bid_comment_not_permitted', ['count' => $dropped]);
            }

            $import = GaebImport::query()->create([
                'organization_id' => $organizationId,
                'bill_of_quantity_id' => $boq->id,
                'filename' => $filename,
                'source_format' => $format->value,
                'file_hash' => $fileHash,
                'gaeb_version' => $parsed->getVersion(),
                'phase' => GaebPhase::fromCode($parsed->getPhaseCode()),
                'status' => GaebImportStatus::Imported,
                'section_count' => $parsed->countSections(),
                'item_count' => $parsed->countItems(),
                'preflight' => $report,
                'created_by' => $options['created_by'] ?? null,
            ]);

            $sectionMap = $this->persistSections($boq, $organizationId, $parsed);
            $takeoffWarnings = $this->persistItems($boq, $import, $organizationId, $parsed, $sectionMap, $options['created_by'] ?? null);
            if ($takeoffWarnings !== []) {
                $report['warnings'] = [...$report['warnings'], ...$takeoffWarnings];
                $import->update(['preflight' => $report]);
            }
            $this->recordAward($boq, $import, $options['created_by'] ?? null);

            return $import;
        });
    }

    /** Aufteilung der Ordnungszahl; eine überlange Angabe gilt als keine — gekürzt meinte sie eine andere. */
    private function ordinalMask(GaebBoq $parsed): ?string {
        $mask = StringHelper::trimToNull($parsed->getOrdinalMask());

        return $mask !== null && mb_strlen($mask) <= 32 ? $mask : null;
    }

    /**
     * @return array<string, int> Map Ordnungszahl-Knoten → boq_sections.id
     */
    private function persistSections(BillOfQuantity $boq, int $organizationId, GaebBoq $parsed): array {
        $map = [];
        foreach ($parsed->getSections() as $section) {
            $parentRef = $section->getParentReference();
            $created = BoqSection::query()->create([
                'organization_id' => $organizationId,
                'bill_of_quantity_id' => $boq->id,
                'parent_id' => $parentRef !== null ? ($map[$parentRef] ?? null) : null,
                'reference_no' => $section->getReference(),
                'label' => $section->getLabel(),
                'external_id' => $section->getExternalId(),
                'totals' => $this->mapTotals($section->getTotals()),
                'position' => $section->getPosition(),
            ]);
            $map[$section->getReference()] = $created->id;
            $this->persistAssignments($boq, $organizationId, $created, $section->getCatalogAssignments());
        }

        return $map;
    }

    /**
     * Katalogdefinitionen des Kopfes (Feature 109). Ohne sie wäre eine
     * Zuordnung ein Schlüssel ohne Bedeutung — der Typ trägt die Ausgabe der
     * DIN 276.
     */
    /**
     * Nachtragsköpfe (`COInfo`). Ein LV sammelt sie über die Laufzeit: N1 kann
     * genehmigt sein, während N2 noch angeboten ist. Deshalb wird je Nummer
     * aktualisiert statt ersetzt — ein späterer Stand überschreibt nur den
     * betroffenen Nachtrag.
     */
    private function persistChangeOrders(BillOfQuantity $boq, int $organizationId, GaebBoq $parsed): void {
        foreach ($parsed->getChangeOrders() as $order) {
            BoqChangeOrder::query()->updateOrCreate(
                ['bill_of_quantity_id' => $boq->id, 'number' => $order->getNumber()],
                [
                    'organization_id' => $organizationId,
                    'phase' => $order->getPhase()?->value,
                    'status' => $order->getStatus()?->value,
                    'initiator' => $order->getInitiator()?->value,
                    'reason' => $order->getReason(),
                    'contract_reference' => $order->getContractReference(),
                    'date' => $order->getDate(),
                ]
            );
        }
    }

    /** @param  array<string, string|null>  $knownTypes  Katalogtypen vor dem Reimport */
    private function persistCatalogs(BillOfQuantity $boq, int $organizationId, GaebBoq $parsed, array $knownTypes): void {
        foreach ($parsed->getCatalogs() as $catalog) {
            $type = $catalog->getType();
            $known = $knownTypes[$catalog->getId()] ?? null;
            // Nennt die Datei wieder keine Ausgabe, gilt die von Hand zugeordnete weiter.
            if (str_starts_with((string) $type, 'cost group') && ! BoqCatalog::typeStatesEdition($type)
                && str_starts_with((string) $known, 'cost group') && BoqCatalog::typeStatesEdition($known)) {
                $type = $known;
            }
            BoqCatalog::query()->updateOrCreate(
                ['bill_of_quantity_id' => $boq->id, 'catalog_key' => $catalog->getId()],
                [
                    'organization_id' => $organizationId,
                    'type' => $type,
                    'name' => $catalog->getName(),
                    'assign_type' => $catalog->getAssignType(),
                ]
            );
        }
    }

    /**
     * Kostenarten der Kalkulationsdaten (X52, MVP-647) — sie stehen im Kopf,
     * weil ein Betrieb nach Kostenart zuschlägt, nicht je Position.
     */
    private function persistCostTypes(BillOfQuantity $boq, int $organizationId, GaebBoq $parsed): void {
        $position = 0;
        foreach ($parsed->getCostTypes() as $costType) {
            \App\Models\Gaeb\BoqCostType::query()->updateOrCreate(
                ['bill_of_quantity_id' => $boq->id, 'cost_key' => $costType->getKey()],
                [
                    'organization_id' => $organizationId,
                    'description' => $costType->getDescription(),
                    'unit' => $costType->getUnit(),
                    'markup_percent' => $costType->getMarkup(),
                    'position' => $position++,
                ]
            );
        }
    }

    /**
     * Kostenansätze einer Position (X52) — was jede Kostenart beiträgt.
     *
     * @param list<\ERechnungToolkit\Entities\Gaeb\GaebCostApproach> $approaches
     */
    private function persistCostApproaches(int $organizationId, BoqItem $item, array $approaches): void {
        $position = 0;
        foreach ($approaches as $approach) {
            \App\Models\Gaeb\BoqItemCostApproach::query()->create([
                'organization_id' => $organizationId,
                'boq_item_id' => $item->id,
                'cost_key' => $approach->getCostTypeKey(),
                'quantity' => $approach->getQuantity(),
                'unit' => $approach->getUnit(),
                'performance' => $approach->getPerformance(),
                'value' => $approach->getValue(),
                'position' => $position++,
            ]);
        }
    }

    /**
     * Zuordnungen eines Knotens — Position, Abschnitt oder Teilmenge.
     *
     * @param  list<GaebCatalogAssignment>  $assignments
     */
    private function persistAssignments(BillOfQuantity $boq, int $organizationId, Model $assignable, array $assignments): void {
        foreach ($assignments as $assignment) {
            $code = self::sanitizeCatalogCode((string) $assignment->getCode());
            if ($code === '') {
                continue;
            }

            BoqCatalogAssignment::query()->create([
                'organization_id' => $organizationId,
                'bill_of_quantity_id' => $boq->id,
                'assignable_type' => $assignable->getMorphClass(),
                'assignable_id' => $assignable->getKey(),
                'catalog_key' => $assignment->getCatalogId(),
                'code' => $code,
                'quantity' => $assignment->getQuantity(),
                'source' => 'import',
            ]);
        }
    }

    /**
     * Katalogcodes kommen aus einer fremden GAEB-Datei und landen in Ansicht
     * und Auswertung. Erlaubt sind nur Ziffern, Buchstaben, Punkt, Bindestrich,
     * Unterstrich, Schrägstrich und Leerzeichen — alles andere wird verworfen
     * (Sicherheitsaudit 2026-09-17, xss-4). Bleibt nichts übrig, entsteht keine
     * Zuordnung; der Import bricht deshalb nicht ab.
     */
    private static function sanitizeCatalogCode(string $code): string {
        $clean = (string) preg_replace('/[^0-9A-Za-zÄÖÜäöüß.\-_\/ ]/u', '', trim($code));

        return mb_substr($clean, 0, 40);
    }

    /**
     * Teilmengen einer Position samt ihrer eigenen Zuordnungen. Sie sind der
     * Träger, wenn eine Position auf mehrere Kostengruppen entfällt.
     *
     * @param  list<GaebQuantitySplit>  $splits
     */
    private function persistSplits(BillOfQuantity $boq, int $organizationId, BoqItem $item, array $splits): void {
        foreach ($splits as $index => $split) {
            $created = BoqItemQuantitySplit::query()->create([
                'organization_id' => $organizationId,
                'boq_item_id' => $item->id,
                'quantity' => $split->getQuantity(),
                'percent' => $split->getPercent(),
                'position' => $index,
            ]);
            $this->persistAssignments($boq, $organizationId, $created, $split->getCatalogAssignments());
        }
    }

    /**
     * @param array<string, int> $sectionMap
     * @return list<string> Hinweise fürs Importprotokoll
     */
    private function persistItems(BillOfQuantity $boq, GaebImport $import, int $organizationId, GaebBoq $parsed, array $sectionMap, ?int $createdBy = null): array {
        $phase = GaebPhase::fromCode($parsed->getPhaseCode());

        // Aufmaß-Adressen gelten dokumentweit: Eine Position darf die Zwischensumme
        // einer anderen übernehmen, auch einer späteren (REB 23.003 Ausgabe 2009).
        $surveys = $this->takeoff->document($parsed);
        $warnings = [];

        foreach ($parsed->getItems() as $item) {
            $sectionRef = $item->getSectionReference();
            $subDescriptions = [];
            foreach ($item->getSubDescriptions() as $sub) {
                $subDescriptions[] = ['no' => $sub->getNo(), 'quantity' => $sub->getQuantity(), 'unit' => $sub->getUnit()];
            }
            $complements = [];
            foreach ($item->getTextComplements() as $complement) {
                $complements[] = [
                    'mark' => $complement->getMark(),
                    'kind' => $complement->getKind(),
                    'caption' => $complement->getCaption(),
                    'body' => $complement->getBody(),
                    'tail' => $complement->getTail(),
                ];
            }

            $created = BoqItem::query()->create([
                'organization_id' => $organizationId,
                'bill_of_quantity_id' => $boq->id,
                'boq_section_id' => $sectionRef !== null ? ($sectionMap[$sectionRef] ?? null) : null,
                'reference_no' => $item->getReference(),
                // Beide Enums teilen dieselben Werte; das Toolkit kennt die Labels nicht.
                'type' => BoqItemType::from($item->getType()->value),
                'provision_kind' => $item->getProvisionKind(),
                'alternative_group' => $item->getAlternativeGroup(),
                'alternative_no' => $item->getAlternativeNo(),
                'markup_type' => $item->getMarkupType(),
                'status' => BoqItemStatus::Imported,
                'short_text' => $item->getShortText(),
                'long_text' => $item->getLongText(),
                'sub_descriptions' => $subDescriptions === [] ? null : $subDescriptions,
                'text_complements' => $complements === [] ? null : $complements,
                'quantity' => $item->getQuantity(),
                'unit' => $item->getUnit(),
                'unit_price' => $item->getUnitPrice(),
                'unit_price_components' => $this->shares($item->getUnitPriceComponents()),
                'total_price' => $item->getTotalPrice(),
                'is_addendum' => $item->isAddendum(),
                'change_order_no' => $item->getChangeOrderNo(),
                'change_order_status' => $item->getChangeOrderStatus()?->value,
                'not_offered' => $item->isNotOffered(),
                'not_applicable' => $item->isNotApplicable(),
                'free_quantity' => $item->hasFreeQuantity(),
                'hourly_item' => $item->isHourlyItem(),
                'discount_percent' => $item->getDiscountPercent(),
                'vat_rate' => $item->getVatRate(),
                'bidder_comment' => $boq->is_bid_comment_permitted === false ? null : $item->getBidderComment(),
                'alternative_bid_status' => $item->getAlternativeBidStatus(),
                'external_id' => $item->getExternalId(),
                'position' => $item->getPosition(),
            ]);

            if ($item->getUnitPrice() !== null || $item->getTotalPrice() !== null) {
                BoqItemPriceSnapshot::query()->create([
                    'boq_item_id' => $created->id,
                    'gaeb_import_id' => $import->id,
                    'phase' => $phase,
                    'unit_price' => $item->getUnitPrice(),
                    'total_price' => $item->getTotalPrice(),
                    'captured_at' => $created->freshTimestamp(),
                ]);
            }

            $this->persistAssignments($boq, $organizationId, $created, $item->getCatalogAssignments());
            $this->persistCostApproaches($organizationId, $created, $item->getCostApproaches());
            $this->persistSplits($boq, $organizationId, $created, $item->getQuantitySplits());
            $warning = $this->persistTakeoff($created, $item, $createdBy, $surveys[$item->getReference()]);
            if ($warning !== null) {
                $warnings[] = $warning;
            }
        }

        return $warnings;
    }

    /**
     * Aufmaß aus der X31 als Mengenfortschritt (MVP-571). Die Ansätze werden
     * **nachgerechnet**, nicht übernommen: Bei der Mengenermittlung gilt die
     * selbst errechnete Summe (GAEB-Regel). Zeilen, die das Rechenwerk nicht
     * rechnen kann (unbekannte Formel, unlesbarer Wert), stehen in der Notiz und
     * im Importprotokoll — die Menge wäre sonst still zu klein.
     *
     * @param array{quantity: float, lines: int, skipped: list<string>, results: array<string, float>} $result
     * @return string|null Hinweis fürs Importprotokoll, wenn Zeilen ohne Ergebnis blieben
     */
    private function persistTakeoff(BoqItem $created, GaebItem $item, ?int $createdBy, array $result): ?string {
        if ($item->getTakeoffLines() === []) {
            return null;
        }

        $warning = $result['skipped'] === [] ? null : (string) __('gaeb.preflight.takeoff_skipped', [
            'ref' => $item->getReference(),
            'count' => count($result['skipped']),
            'reason' => $result['skipped'][0],
        ]);
        if ($result['lines'] === 0) {
            return $warning;
        }

        $note = __('gaeb.progress.from_takeoff', ['lines' => $result['lines']]);
        if ($result['skipped'] !== []) {
            $note .= ' ' . __('gaeb.progress.takeoff_skipped', ['count' => count($result['skipped'])]);
        }

        $this->progress->record($created, (string) $result['quantity'], [
            'source' => BoqProgressSource::Measurement,
            'note' => $note,
            'created_by' => $createdBy,
        ]);

        return $warning;
    }

    /**
     * Zuschlag (MVP-628): Eine importierte **Auftragserteilung** schließt den
     * Vergabevorgang, an dem das Leistungsverzeichnis hängt.
     *
     * Der Zuschlag kommt als Datei, nicht als Klick — ihn dort zu erkennen, wo
     * er eintrifft, erspart den Doppelgriff und hält Akte und Verzeichnis
     * beieinander. Ein bereits entschiedener Vorgang bleibt unangetastet: Eine
     * erneute X86 (etwa nach einem Nachtrag) darf keine zweite Entscheidung
     * schreiben.
     */
    private function recordAward(BillOfQuantity $boq, GaebImport $import, ?int $createdBy): void {
        if ($import->phase !== GaebPhase::Award) {
            return;
        }

        $tender = ApplicationOpportunity::query()
            ->where('bill_of_quantity_id', $boq->id)
            ->whereIn('status', ApplicationOpportunityStatus::open())
            ->first();

        if ($tender === null) {
            return;
        }

        $tender->forceFill(['status' => ApplicationOpportunityStatus::Won])->save();
        $tender->audit('tender.awarded', [
            'gaeb_import_id' => $import->id,
            'filename' => $import->filename,
            'bill_of_quantity_id' => $boq->id,
            'created_by' => $createdBy,
        ]);
    }

    /**
     * EP-Anteilsvorgaben des Auftraggebers als schlichte Struktur ablegen.
     *
     * @return list<array{no: int, label: ?string, category: ?string}>|null
     */
    /**
     * GAEB 90 lässt den Satzarten-Bereich **70–89 herstellerfrei**; manche
     * Systeme legen dort Kostengruppen ab. Eine feste Bedeutung hat keine
     * dieser Zeilenarten — geraten wird deshalb nichts, aber wer eine Datei
     * einliest, soll erfahren, dass sie etwas trägt, das hier niemand deutet.
     *
     * @return list<string>
     */
    private function vendorRecordWarnings(string $content, GaebFormat $format): array {
        if ($format !== GaebFormat::Gaeb90) {
            return [];
        }

        $parser = new Gaeb90Parser;
        $decoded = $this->reader->decode($content, $format);
        $unknown = $parser->unknownRecordTypes($decoded);
        if ($unknown === []) {
            return [];
        }

        // Gemeldet wird jede Satzart, die der Leser nicht deutet (P9-10): Lose
        // (10/33), EP-Aufgliederung (06/30) und Kopfsätze. Hinweistexte (20),
        // Gruppenende (31) und Vorbemerkungen (T0/T1/T9) liest er seit
        // erechnung-toolkit 0.19 selbst.
        $vendor = $parser->vendorRecordTypes($decoded);

        $warnings = [];
        foreach ($unknown as $type => $count) {
            $key = array_key_exists($type, $vendor)
                ? 'gaeb.preflight.vendor_record_type'
                : 'gaeb.preflight.unhandled_record_type';
            $warnings[] = (string) __($key, ['type' => $type, 'count' => $count]);
        }

        return $warnings;
    }

    /**
     * Vorgabe der EP-Aufgliederung aus dem LV-Kopf.
     *
     * @return list<array{no: int, label: ?string, category: ?string}>|null
     */
    private function mapUpComponents(GaebBoq $parsed): ?array {
        $components = [];
        foreach ($parsed->getUpComponents() as $component) {
            $components[] = ['no' => $component->getNo(), 'label' => $component->getLabel(), 'category' => $component->getCategory()];
        }

        return $components === [] ? null : $components;
    }

    /**
     * Summen mit Nachlass unverändert übernehmen — nachgerechnet wird bewusst
     * nicht, die gelieferten Werte sind der Stand der Gegenseite.
     *
     * @return array<string, string|null>|null
     */
    private function mapTotals(?GaebTotals $totals): ?array {
        if ($totals === null) {
            return null;
        }

        return [
            'total' => $totals->getTotal()?->getAmount(),
            'discount_percent' => $totals->getDiscountPercent(),
            'discount_amount' => $totals->getDiscountAmount()?->getAmount(),
            'total_after_discount' => $totals->getTotalAfterDiscount()?->getAmount(),
            'vat_rate' => $totals->getVatRate(),
            'total_net' => $totals->getTotalNet()?->getAmount(),
            'vat_amount' => $totals->getVatAmount()?->getAmount(),
            'total_gross' => $totals->getTotalGross()?->getAmount(),
        ];
    }

    /**
     * Einheitspreisanteile als Dezimalstrings ins JSON-Feld — Money bleibt der
     * Typ im Toolkit, das Modell speichert die Zahl.
     *
     * @param  list<Money>  $shares
     * @return list<string>|null
     */
    private function shares(array $shares): ?array {
        if ($shares === []) {
            return null;
        }

        return array_map(static fn (Money $share): string => $share->getAmount(), $shares);
    }

    /**
     * Positionen mit Ausführungs-/Abrechnungsbezug, die ein Reimport berühren
     * würde — je Position der Bestand neben dem Stand der Datei.
     *
     * @return list<array{ref: string, status: string, quantity: array{current: ?string, incoming: ?string}, unit_price: array{current: ?string, incoming: ?string}}>
     */
    private function reimportConflicts(BillOfQuantity $target, GaebBoq $parsed): array {
        $incoming = [];
        foreach ($parsed->getItems() as $item) {
            $incoming[$item->getReference()] = $item;
        }

        $conflicts = [];
        foreach ($target->items()->get() as $existing) {
            $item = $incoming[$existing->reference_no] ?? null;
            if ($item === null || ! $existing->status->hasExecutionReference()) {
                continue;
            }
            $conflicts[] = [
                'ref' => (string) $existing->reference_no,
                'status' => $existing->status->value,
                'quantity' => [
                    'current' => $existing->quantity?->getValue()->getValue(),
                    'incoming' => $item->getQuantity(),
                ],
                'unit_price' => [
                    'current' => $existing->unit_price?->getAmount(),
                    'incoming' => $item->getUnitPrice()?->getAmount(),
                ],
            ];
        }

        return $conflicts;
    }
}
