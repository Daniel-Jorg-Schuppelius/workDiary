<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ReceiptConversion.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Inventory;

use CommonToolkit\ValueObjects\{Decimal, Money};

/**
 * Herkunft eines umgerechneten Einstands (MVP-1874): Stückwert je Basiseinheit in der Währung des Belegs und der
 * Kurs, zu dem er ins Bewertungsbuch ging — Einheiten der Belegwährung je Einheit der Buchwährung.
 */
final readonly class ReceiptConversion {
    public function __construct(
        public Money $unitCost,
        public Decimal $rate,
    ) {}
}
