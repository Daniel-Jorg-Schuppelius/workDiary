<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : StalledOutbox.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Integration\Contracts;

use App\Models\Integration\IntegrationOutboxEntry;
use App\Models\Inventory\InventoryOutboxEntry;
use App\Models\MailClient\MailDispatch;
use Carbon\CarbonInterface;

/**
 * Eine Outbox, deren hängende Einträge `integration:report-stalled-outbox` meldet (MVP-1929). Jedes Modul mit eigener
 * Outbox nennt sie in seinem Manifest; der Versandauftrag des Mailclients ist eine (MVP-2041).
 */
interface StalledOutbox {
    /** @return iterable<IntegrationOutboxEntry|InventoryOutboxEntry|MailDispatch> offene Einträge, die seit dem Zeitpunkt niemand angefasst hat */
    public function stalled(CarbonInterface $untouchedSince): iterable;

    /**
     * Gibt den Eintrag auf und meldet ihn an dem Ort, an dem seine gescheiterten Übertragungen stehen.
     *
     * @param bool $neverSent sicher nicht gesendet; sonst ist der Ausgang unklar
     * @return bool false, wenn der Eintrag inzwischen weiterlief
     */
    public function report(IntegrationOutboxEntry|InventoryOutboxEntry|MailDispatch $entry, CarbonInterface $untouchedSince, string $reason, bool $neverSent): bool;
}
