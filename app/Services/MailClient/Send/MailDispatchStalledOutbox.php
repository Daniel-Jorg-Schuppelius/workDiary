<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailDispatchStalledOutbox.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Send;

use App\Enums\MailClient\MailDispatchStatus;
use App\Models\Integration\IntegrationOutboxEntry;
use App\Models\Inventory\InventoryOutboxEntry;
use App\Models\MailClient\MailDispatch;
use App\Services\Concerns\AssertsStatusTransition;
use App\Services\Integration\Contracts\StalledOutbox;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Hängende Versandaufträge (MVP-2041): Ihr Job ging verloren, etwa weil das
 * Modul abgeschaltet war oder der Worker die Queue verlor. Was nie
 * übergeben wurde, wird abgewiesen; was in der Übergabe hing, wird Klärfall.
 * Beides steht dann im Postausgang der Person — nie wird automatisch
 * gesendet, auch nicht nach dem Einschalten des Moduls. Ein geplanter
 * Auftrag (MVP-2090) zählt erst ab seinem Termin.
 */
final class MailDispatchStalledOutbox implements StalledOutbox {
    use AssertsStatusTransition;

    public function stalled(CarbonInterface $untouchedSince): iterable {
        return MailDispatch::query()->withoutGlobalScopes()
            ->whereIn('status', [MailDispatchStatus::Queued->value, MailDispatchStatus::Sending->value])
            ->where('updated_at', '<', $untouchedSince)
            ->where(static fn (Builder $q) => $q->whereNull('scheduled_at')->orWhere('scheduled_at', '<', $untouchedSince))
            ->lazyById(200);
    }

    /** Der Grund des Melde-Laufs ist ein Text; am Auftrag steht ein Code für die Oberfläche. */
    public function report(IntegrationOutboxEntry|InventoryOutboxEntry|MailDispatch $entry, CarbonInterface $untouchedSince, string $reason, bool $neverSent): bool {
        if (! $entry instanceof MailDispatch) {
            return false;
        }

        return DB::transaction(function () use ($entry, $untouchedSince): bool {
            $locked = MailDispatch::query()->withoutGlobalScopes()->whereKey($entry->getKey())->lockForUpdate()->first();
            if (! $locked instanceof MailDispatch || $locked->updated_at === null || ! $locked->updated_at->lessThan($untouchedSince)
                || ($locked->scheduled_at !== null && ! $locked->scheduled_at->lessThan($untouchedSince))) {
                return false;
            }
            $target = match ($locked->status) {
                MailDispatchStatus::Queued => [MailDispatchStatus::Rejected, 'stalled'],
                MailDispatchStatus::Sending => [MailDispatchStatus::Unknown, 'interrupted'],
                default => null,
            };
            if ($target === null) {
                return false;
            }
            $this->assertStatusTransition($locked->status, $target[0]);
            $locked->forceFill(['status' => $target[0], 'error_code' => $target[1]])->save();

            return true;
        });
    }
}
