<?php
/*
 * Created on   : Sun Aug 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : BillingPositionBuilder.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Finance;

use App\Enums\Finance\TransferChannel;
use App\Enums\TimeEntry\TimeEntryKind;
use App\Models\Customer\ForeignCustomer;
use App\Models\Finance\{BillingTransfer, BillingTransferPosition};
use App\Models\Material\MaterialUsage;
use App\Models\Project\{Project, ProjectTimeShortfall};
use App\Models\Time\TimeEntry;
use App\Modules\ModuleRegistry;
use App\Services\Billing\DocumentTotalsCalculator;
use App\Services\Finance\Contracts\TransferSource;
use App\Services\Invoicing\{BillableTimeAggregator, BlockPrice, BlockPriceResolver, FlatRateRepeats, ServiceDefaultResolver, TargetTopUps, TextCorrectionService};
use App\Support\MorphMap;
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Erzeugt die Rechnungssicht einer Übergabe (MVP-487): Taktung und
 * Zusammenfassung über den {@see BillableTimeAggregator}, Preis über den
 * {@see BlockPriceResolver}, Bezeichnung/Einheit/Standardtext über den
 * {@see ServiceDefaultResolver}.
 *
 * `build()` liefert die Positionen unpersistiert (Vorschau im Entwurf),
 * `freeze()` schreibt exakt dieselben fest — dadurch zeigt die Vorschau, was
 * später gesendet wird. Nach dem Einfrieren sind die Positionen die Quelle
 * aller Ziele; die Quell-Zuordnung bleibt in `billing_transfer_items`.
 */
class BillingPositionBuilder {
    public function __construct(
        private readonly BillableTimeAggregator $aggregator,
        private readonly BlockPriceResolver $prices,
        private readonly ServiceDefaultResolver $services,
        private readonly TextCorrectionService $corrections,
        private readonly TargetTopUps $topUps,
        private readonly FlatRateRepeats $flatRepeats,
    ) {}

    /**
     * Positionen des Transfers: eingefrorene, falls vorhanden, sonst frisch
     * berechnet.
     *
     * @return Collection<int, BillingTransferPosition>
     */
    public function positionsFor(BillingTransfer $transfer): Collection {
        $frozen = $transfer->positions()->get();

        return $frozen->isNotEmpty() ? $frozen : $this->build($transfer);
    }

    /**
     * Berechnet die Positionen, ohne sie zu speichern.
     *
     * @return Collection<int, BillingTransferPosition>
     */
    public function build(BillingTransfer $transfer): Collection {
        return match ($transfer->channel) {
            TransferChannel::Time => $this->buildTimePositions($transfer)->concat($this->buildTargetTopUpPositions($transfer))->values(),
            TransferChannel::Material => $this->buildMaterialPositions($transfer),
            default => $this->sourceFor($transfer->channel)->positions($transfer),
        };
    }

    /** Übergabequelle eines Modulkanals (Feature 185, MVP-1422); ohne Quelle keine Positionen. */
    private function sourceFor(TransferChannel $channel): TransferSource {
        foreach (app(ModuleRegistry::class)->extensions(TransferSource::class) as $class) {
            $source = app($class);
            if ($source instanceof TransferSource && $source->channel() === $channel) {
                return $source;
            }
        }

        throw new \RuntimeException('No transfer source for channel: ' . $channel->value);
    }

    /**
     * Schreibt die Positionen fest (idempotent: ersetzt eine frühere Fassung).
     *
     * @return Collection<int, BillingTransferPosition>
     */
    public function freeze(BillingTransfer $transfer): Collection {
        $positions = $this->build($transfer);

        return DB::transaction(function () use ($transfer, $positions): Collection {
            $transfer->positions()->delete();
            foreach ($positions as $position) {
                $position->save();
            }

            return $transfer->positions()->get();
        });
    }

    /**
     * Aufträge der Übergabe, die schon abgerechnet sind und erneut eine
     * Pauschale erhalten (MVP-1850) — als Warnung vor dem Übertragen.
     *
     * @return list<string>
     */
    public function repeatedFlatRateOrders(BillingTransfer $transfer): array {
        if ($transfer->channel !== TransferChannel::Time) {
            return [];
        }

        return $this->flatRepeats->orderTitles($this->aggregator->aggregate($this->timeEntriesOf($transfer), $transfer->organization));
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, TimeEntry> */
    private function timeEntriesOf(BillingTransfer $transfer): \Illuminate\Database\Eloquent\Collection {
        $ids = $transfer->items->where('source_type', MorphMap::alias(TimeEntry::class))->pluck('source_id')->all();

        return TimeEntry::query()
            ->whereIn('id', $ids)
            ->with(['user:id,name', 'project.parent', 'project.customer', 'project.foreignCustomer'])
            ->orderBy('date')
            ->get();
    }

    /** @return Collection<int, BillingTransferPosition> */
    private function buildTimePositions(BillingTransfer $transfer): Collection {
        $entries = $this->timeEntriesOf($transfer);
        $entriesById = $entries->keyBy('id');

        $positions = new Collection;
        $index = 0;

        foreach ($this->aggregator->aggregate($entries, $transfer->organization) as $block) {
            $quantity = $block->quantity();
            if ($quantity <= 0) {
                continue;
            }

            /** @var TimeEntry|null $primary */
            $primary = $entriesById->get($block->primaryEntryId);
            $service = $this->services->resolve(
                $transfer->organization,
                $block->project,
                $block->kind?->value,
            );
            $price = $this->prices->resolve(
                $block,
                $primary,
                $transfer->customer,
                $service,
                (int) $transfer->organization_id,
            );

            /** @var Collection<int, TimeEntry> $blockEntries */
            $blockEntries = collect($block->entryIds)
                ->map(fn(int $id): ?TimeEntry => $entriesById->get($id))
                ->filter();

            $from = $block->firstStart?->toDateString() ?? $primary?->date?->toDateString();
            $to = $block->lastEnd?->toDateString() ?? $from;
            $endCustomer = $this->endCustomerName($block->project);

            $positions->push(new BillingTransferPosition([
                'organization_id' => $transfer->organization_id,
                'billing_transfer_id' => $transfer->id,
                'position' => ++$index,
                'source_kind' => BillingTransferPosition::KIND_TIME,
                'project_id' => $block->project?->id,
                'kind' => $block->kind?->value,
                'source_ids' => $block->entryIds,
                'primary_source_id' => $block->primaryEntryId,
                'name' => $this->positionName($block, $transfer, $service?->name, $endCustomer),
                'description' => $this->positionText($service?->standardText, $blockEntries, $from, $to, (int) $transfer->organization_id, $endCustomer),
                'quantity' => round($quantity, 3),
                'unit_name' => $service?->unitName ?: $this->timeUnit($transfer),
                'unit_price' => round($price->rate, 4),
                'vat_rate' => $service?->vatRate,
                'amount' => DocumentTotalsCalculator::lineNet($quantity, $price->rate)->withScale(2)->toFloat(),
                'article_ref' => $service?->articleRef,
                'service_source' => $service?->source,
                'price_source' => $price->source,
                'service_from' => $from,
                'service_to' => $to,
            ]));
        }

        return $positions;
    }

    /**
     * Auffüllung auf das Projekt-Soll (Feature 194, MVP-1470): je Befund eine
     * Position „Vereinbarte Einsatzzeit“ mit Person und Datum über
     * {@see TargetTopUps::lines()}, dieselbe Bepreisung wie in der lokalen
     * Rechnung. Hat eine Rechnung oder ein Zeitbeleg den Befund inzwischen
     * berechnet, entfällt die Position.
     *
     * @return Collection<int, BillingTransferPosition>
     */
    private function buildTargetTopUpPositions(BillingTransfer $transfer): Collection {
        $ids = $transfer->items->where('source_type', MorphMap::alias(ProjectTimeShortfall::class))->pluck('source_id')->all();
        $positions = new Collection;
        if ($ids === []) {
            return $positions;
        }
        $shortfalls = ProjectTimeShortfall::query()
            ->whereIn('id', $ids)
            ->whereNull('invoice_item_id')
            ->whereNull('external_reference_id')
            ->orderBy('date')
            ->orderBy('user_id')
            ->get();
        // Die Nummerierung schließt an die Zeitpositionen an.
        $index = $transfer->items->where('source_type', MorphMap::alias(TimeEntry::class))->isNotEmpty()
            ? $this->buildTimePositions($transfer)->count()
            : 0;
        foreach ($this->topUps->lines($shortfalls, $transfer->customer, $transfer->organization) as $line) {
            $service = $line->service;
            $date = $line->shortfall->date->toDateString();
            $positions->push(new BillingTransferPosition([
                'organization_id' => $transfer->organization_id,
                'billing_transfer_id' => $transfer->id,
                'position' => ++$index,
                'source_kind' => BillingTransferPosition::KIND_TARGET,
                'project_id' => $line->shortfall->project_id,
                'kind' => TimeEntryKind::Work->value,
                'source_ids' => [(int) $line->shortfall->id],
                'primary_source_id' => (int) $line->shortfall->id,
                'name' => $line->name,
                'description' => $line->detail,
                'quantity' => round($line->hours, 3),
                'unit_name' => $service?->unitName ?: $this->timeUnit($transfer),
                'unit_price' => round($line->price->rate, 4),
                'vat_rate' => $service?->vatRate,
                'amount' => DocumentTotalsCalculator::lineNet($line->hours, $line->price->rate)->withScale(2)->toFloat(),
                'article_ref' => $service?->articleRef,
                'service_source' => $service?->source,
                'price_source' => $line->price->source,
                'service_from' => $date,
                'service_to' => $date,
            ]));
        }

        return $positions;
    }

    /** @return Collection<int, BillingTransferPosition> */
    private function buildMaterialPositions(BillingTransfer $transfer): Collection {
        $items = $transfer->items->where('source_type', MorphMap::alias(MaterialUsage::class))->keyBy('source_id');

        $usages = MaterialUsage::query()
            ->whereIn('id', $items->keys()->all())
            ->with(['timesheet:id,work_date,project_id', 'timesheet.project:id,name,foreign_customer_id', 'timesheet.project.foreignCustomer', 'variant:id,article_id,sku,name'])
            ->get()
            ->sortBy(fn(MaterialUsage $u): string => $u->timesheet?->work_date?->toDateString() ?? '')
            ->values();

        $positions = new Collection;
        $index = 0;

        foreach ($usages as $usage) {
            $item = $items->get($usage->id);
            $itemQuantity = $item !== null ? $item->quantity : null;
            $quantity = round((float) ($itemQuantity ?? ($usage->quantity?->getValue()->toFloat() ?? 0.0)), 3);
            $unitPrice = $usage->unit_price?->toFloat() ?? 0.0;
            $date = $usage->timesheet?->work_date?->toDateString();
            $endCustomer = $this->endCustomerName($usage->timesheet?->project);

            // Gewählte Variante wie bei der Auslieferung in der Bezeichnung (MVP-1690).
            $name = (string) $this->corrections->apply($usage->billingDescription(), (int) $transfer->organization_id) ?: (string) __('Material');
            $descriptionParts = [];
            if ($endCustomer !== null) {
                $descriptionParts[] = (string) __('Endkunde :name', ['name' => $endCustomer]);
            }
            if ($date !== null) {
                $descriptionParts[] = (string) __('finance.position.service_date', ['date' => \Illuminate\Support\Carbon::parse($date)->format('d.m.Y')]);
            }

            $positions->push(new BillingTransferPosition([
                'organization_id' => $transfer->organization_id,
                'billing_transfer_id' => $transfer->id,
                'position' => ++$index,
                'source_kind' => BillingTransferPosition::KIND_MATERIAL,
                'project_id' => $usage->timesheet?->project_id,
                'kind' => null,
                'source_ids' => [(int) $usage->id],
                'primary_source_id' => (int) $usage->id,
                'name' => $endCustomer !== null ? __('Endkunde :name', ['name' => $endCustomer]) . ' · ' . $name : $name,
                'description' => $descriptionParts === [] ? null : implode("\n", $descriptionParts),
                'quantity' => $quantity,
                'unit_name' => trim((string) ($usage->unit ?? '')) ?: (string) __('invoicing.unit_piece'),
                'unit_price' => round($unitPrice, 4),
                'vat_rate' => $usage->tax_rate !== null ? round((float) $usage->tax_rate->getNumericValue(), 2) : null,
                'amount' => $item !== null && $item->amount !== null
                    ? round((float) $item->amount, 2)
                    : DocumentTotalsCalculator::lineNet($quantity, $unitPrice)->withScale(2)->toFloat(),
                'article_ref' => null,
                'service_source' => null,
                'price_source' => $unitPrice > 0.0 ? BlockPrice::SOURCE_ENTRY : BlockPrice::SOURCE_NONE,
                'service_from' => $date,
                'service_to' => $date,
            ]));
        }

        return $positions;
    }

    /** Zeit-Einheit der Organisation (`invoicing.time_unit`), Default „h". */
    private function timeUnit(BillingTransfer $transfer): string {
        $unit = trim((string) ($transfer->organization?->invoicingSettings()['time_unit'] ?? ''));

        return $unit !== '' ? $unit : (string) __('invoicing.unit_hour');
    }

    /**
     * Bezeichnung: Name der Standardleistung, sonst wie bisher
     * Projekt + Tätigkeitsart + Zeitraum; eine Pauschale nennt ihren Auftrag.
     * Hat das Projekt einen Fremdkunden, wird der Endkunde vorangestellt
     * (analog {@see \App\Services\Invoicing\InvoiceGenerator}).
     */
    private function positionName(\App\Services\Invoicing\BillingBlock $block, BillingTransfer $transfer, ?string $serviceName, ?string $endCustomer): string {
        $serviceName = trim((string) $serviceName);
        $name = $serviceName !== '' ? $serviceName : $block->displayName($transfer);
        if ($block->orderTitle !== null) {
            $name .= ' · ' . $block->orderTitle;
        }

        return $endCustomer !== null ? __('Endkunde :name', ['name' => $endCustomer]) . ' · ' . $name : $name;
    }

    /**
     * Anzeigename des Endkunden (Fremdkunde des Projekts): Firma vor Name —
     * dieselbe Auflösung wie in der Direktrechnung (InvoiceGenerator).
     */
    private function endCustomerName(?Project $project): ?string {
        $foreign = $project?->foreignCustomer;
        if (! $foreign instanceof ForeignCustomer) {
            return null;
        }

        $name = trim((string) ($foreign->displayLabel()));

        return $name !== '' ? $name : null;
    }

    /**
     * Positionstext: Endkunde (falls das Projekt einen Fremdkunden hat), dann
     * Standardtext der Leistung, darunter der Leistungstext aus den
     * Zeiteinträgen (dedupliziert) und das Leistungsdatum. Der Leistungstext
     * ist die Grundlage für den KI-Vorschlag (MVP-488).
     *
     * @param  Collection<int, TimeEntry>  $entries
     */
    private function positionText(?string $standardText, Collection $entries, ?string $from, ?string $to, int $organizationId, ?string $endCustomer = null): ?string {
        $parts = [];

        if ($endCustomer !== null) {
            $parts[] = (string) __('Endkunde :name', ['name' => $endCustomer]);
        }

        $standardText = trim((string) $standardText);
        if ($standardText !== '') {
            $parts[] = $standardText;
        }

        // Wörterbuch vor unique(): korrigierte Duplikate fallen zusammen.
        // Standardtext (kuratierte Stammdaten) und Datums-Label bleiben unkorrigiert.
        $work = $entries
            ->map(fn(TimeEntry $e): string => (string) $this->corrections->apply(StringHelper::normalizeWhitespace((string) $e->description), $organizationId))
            ->filter(fn(string $text): bool => $text !== '')
            ->unique()
            ->implode('; ');
        if ($work !== '') {
            $parts[] = $work;
        }

        $date = self::serviceDateLabel($from, $to);
        if ($date !== null) {
            $parts[] = $date;
        }

        return $parts === [] ? null : implode("\n", $parts);
    }

    /** „(Leistungsdatum 12.05.2026)" bzw. „(Leistungszeitraum 12.05.–14.05.2026)". */
    public static function serviceDateLabel(?string $from, ?string $to): ?string {
        if ($from === null) {
            return null;
        }

        $start = \Illuminate\Support\Carbon::parse($from);
        $end = $to !== null ? \Illuminate\Support\Carbon::parse($to) : $start;

        return $start->toDateString() === $end->toDateString()
            ? (string) __('finance.position.service_date', ['date' => $start->format('d.m.Y')])
            : (string) __('finance.position.service_period', ['from' => $start->format('d.m.Y'), 'to' => $end->format('d.m.Y')]);
    }
}
