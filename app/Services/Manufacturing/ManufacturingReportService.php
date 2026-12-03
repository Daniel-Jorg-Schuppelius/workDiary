<?php
/*
 * Created on   : Tue Jun 16 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ManufacturingReportService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Manufacturing;

use App\Models\Manufacturing\{ManufacturingOrder, ManufacturingOrderReport};
use App\Support\Database\DeadlockRetry;
use App\Support\DecimalQty;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Teilrückmeldungen eines Fertigungsauftrags (Feature 047, MVP-065): erfasst
 * produzierte, Gut-, Ausschuss- und Nacharbeitsmenge je Rückmeldung und lagert
 * die Gutmenge optional sofort als Fertigerzeugnis ein.
 */
class ManufacturingReportService {
    public const int SCALE = 4;

    public function __construct(private readonly ManufacturingInventoryService $inventory) {}

    public function report(
        ManufacturingOrder $order,
        string $producedQty,
        string $goodQty,
        string $scrapQty = '0',
        string $reworkQty = '0',
        ?int $reportedBy = null,
        ?string $note = null,
        bool $receiveGood = true,
    ): ManufacturingOrderReport {
        $good = DecimalQty::positive($goodQty);
        $scrap = DecimalQty::positive($scrapQty);

        return DB::transaction(function () use ($order, $producedQty, $good, $scrap, $reworkQty, $reportedBy, $note, $receiveGood): ManufacturingOrderReport {
            // Vor der Rückmeldung: ihr Fremdschlüssel hielte den Auftrag schon geteilt, und zwei Rückmeldungen warteten
            // beim Einlagern gegenseitig auf seine Sperre (MVP-1926).
            $order->newQueryWithoutScopes()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            /** @var ManufacturingOrderReport $report */
            $report = $order->reports()->create([
                'produced_qty' => DecimalQty::positive($producedQty),
                'good_qty' => $good,
                'scrap_qty' => $scrap,
                'rework_qty' => DecimalQty::positive($reworkQty),
                'note' => $note,
                'reported_by' => $reportedBy,
                'reported_at' => Carbon::now(),
            ]);

            if ($receiveGood && bccomp($good, '0', self::SCALE) > 0 && $order->warehouse_id !== null) {
                $this->inventory->receiveFinishedGood($order, $good);
            }

            // Ausschuss zusätzlich als Journalbewegung festhalten (MVP-071).
            if (bccomp($scrap, '0', self::SCALE) > 0) {
                $this->inventory->recordScrap($order, $scrap, (int) $report->id);
            }

            return $report;
        }, DeadlockRetry::ATTEMPTS);
    }
}
