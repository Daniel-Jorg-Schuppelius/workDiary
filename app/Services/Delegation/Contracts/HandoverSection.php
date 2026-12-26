<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : HandoverSection.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Delegation\Contracts;

use App\Services\Delegation\Dto\{HandoverRows, HandoverScope};

/**
 * Abschnitt des Übergabezettels einer Vertretung (Feature 202, MVP-2056):
 * offene Aufträge, Kundenfristen im Zeitraum, Rückrufbitten, „Wartet auf
 * Kunde“, offene Fragen. Das Modul meldet ihn in `extensions()` seines
 * Manifests; gelesen wird nur für aktive Module. Zeilen nur, die der
 * Betrachter selbst öffnen darf — die übrigen zählt der Abschnitt als
 * verborgen. Die Vertretung bekommt dadurch keine zusätzlichen Rechte.
 */
interface HandoverSection {
    /** Stabiler Schlüssel, zugleich Anker auf der Seite. */
    public function key(): string;

    public function label(): string;

    public function icon(): string;

    /** Reihenfolge auf dem Zettel (kleiner zuerst). */
    public function order(): int;

    public function rows(HandoverScope $scope): HandoverRows;
}
