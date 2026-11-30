<?php
/*
 * Created on   : Fri May 15 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TimeExporter.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Plugins\Contracts;

use App\Models\Customer\Customer;
use Carbon\CarbonImmutable;

/**
 * Plugins implementing this contract can transmit recorded times for a
 * customer within a date range to the external system (e.g. as a Lexoffice
 * voucher representing a service transaction).
 */
interface TimeExporter {
    /**
     * Export all (matching) time entries of $customer in [$from, $to].
     *
     * `warnings` nennt, was der Nutzer am angelegten Beleg prüfen soll.
     *
     * @return array{external_id: string, external_type: string, payload?: array<string, mixed>, warnings?: list<string>}
     */
    public function exportCustomerTime(Customer $customer, CarbonImmutable $from, CarbonImmutable $to): array;
}
