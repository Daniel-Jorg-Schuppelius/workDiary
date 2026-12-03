<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : IntegrationStalledOutbox.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Integration;

use App\Models\Integration\IntegrationOutboxEntry;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\{Builder, Model};

/**
 * Hängende Übertragungen der Integrations-Outbox (MVP-1907): Fall im Integrations-Eingang.
 *
 * @extends AbstractStalledOutbox<IntegrationOutboxEntry>
 */
final class IntegrationStalledOutbox extends AbstractStalledOutbox {
    public function __construct(
        private readonly IntegrationOutboxService $outbox,
        private readonly OutboxFailureCases $cases,
    ) {}

    protected function entries(): Builder {
        return IntegrationOutboxEntry::query();
    }

    protected function giveUp(Model $entry, CarbonInterface $untouchedSince, string $reason): bool {
        return $this->outbox->giveUpStalled($entry, $untouchedSince, $reason);
    }

    protected function openCase(Model $entry, string $reason, bool $neverSent): void {
        $this->cases->report($entry, $reason, $neverSent);
    }
}
