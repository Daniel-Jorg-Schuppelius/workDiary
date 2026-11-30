<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : StockOwner.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Customer\Customer;
use App\Support\MorphMap;

/**
 * Eigentümer von Kundenware an der Lagerbewegung (`owner_ref`, MVP-1877): `<alias>:<id>`. Mit Eigentümer prüfen
 * Abgang und Reservierung dessen Ware; Bewegungen ohne Eigentümer zählen nur in der Eigentumsart.
 */
final class StockOwner {
    public static function ref(Customer $customer): string {
        return MorphMap::alias(Customer::class) . ':' . $customer->getKey();
    }

    /** Kunden-ID einer Referenz, null für leere oder fremde Formen. */
    public static function customerId(?string $ref): ?int {
        $prefix = MorphMap::alias(Customer::class) . ':';

        return $ref !== null && str_starts_with($ref, $prefix) && ctype_digit(substr($ref, strlen($prefix)))
            ? (int) substr($ref, strlen($prefix))
            : null;
    }
}
