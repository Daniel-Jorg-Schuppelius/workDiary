<?php
/*
 * Created on   : Tue Jun 16 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SerialStatus.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\Inventory;

use App\Enums\Concerns\{HasOptions, HasTransitions};
use App\Enums\Contracts\HasStatusTransitions;

/**
 * Lebenslauf einer Einzelseriennummer (Feature 047/048, E2). Lückenlos auditiert,
 * eine Seriennummer existiert genau einmal je Organisation + Artikel.
 */
enum SerialStatus: string implements HasStatusTransitions {
    use HasOptions;
    use HasTransitions;

    case Created = 'created';     // erzeugt, noch nicht eingelagert
    case InStock = 'in_stock';    // auf Lager, verfügbar
    case Shipped = 'shipped';     // ausgeliefert (Eigentum beim Kunden)
    case Returned = 'returned';   // zurückgenommen
    case AtSupplier = 'at_supplier'; // an den Lieferanten zurückgegeben
    case Installed = 'installed'; // in einem Fertigungsauftrag verbaut
    case Blocked = 'blocked';     // gesperrt (verloren/gestohlen/Rückruf)
    case Scrapped = 'scrapped';   // verschrottet (terminal)

    public function label(): string {
        return __('inventory.serial.status.' . $this->value);
    }

    /**
     * Übergänge der vorhandenen Wege (MVP-1903). Entscheidungen über einen Rückläufer gelten auch für Nummern, deren
     * Eingang ohne Lager-Modul nur dokumentiert wurde: sie stehen dann noch auf „erzeugt“, „auf Lager“ oder
     * „ausgeliefert“. Eine Gegenbuchung nimmt einen Schritt zurück und prüft ihn in Gegenrichtung.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array {
        return match ($this) {
            self::Created => [self::InStock, self::Shipped, self::Returned, self::AtSupplier, self::Blocked, self::Scrapped],
            self::InStock => [self::Shipped, self::Returned, self::AtSupplier, self::Installed, self::Blocked, self::Scrapped],
            self::Shipped => [self::InStock, self::Returned, self::AtSupplier, self::Blocked, self::Scrapped],
            self::Returned => [self::InStock, self::Shipped, self::AtSupplier, self::Blocked, self::Scrapped],
            self::AtSupplier, self::Installed => [self::InStock, self::Returned, self::Blocked, self::Scrapped],
            // Entsperren stellt den Status vor der Sperre wieder her.
            self::Blocked => [self::Created, self::InStock, self::Shipped, self::Returned, self::AtSupplier, self::Installed, self::Scrapped],
            self::Scrapped => [],
        };
    }

    /** Darf die Seriennummer ausgeliefert werden? */
    public function isShippable(): bool {
        return $this === self::InStock;
    }

    /** Endzustand ohne weitere Übergänge. */
    public function isTerminal(): bool {
        return $this === self::Scrapped;
    }
}
