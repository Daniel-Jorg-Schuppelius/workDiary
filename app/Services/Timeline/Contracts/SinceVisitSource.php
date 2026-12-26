<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SinceVisitSource.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Timeline\Contracts;

use App\Models\Platform\User;
use App\Services\Timeline\SinceVisit\SinceVisitGroup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Quelle für „Neu seit letztem Öffnen“ (Feature 213, MVP-2055): was ein
 * Modul seit dem Bezugspunkt an Kunde oder Auftrag Neues hat. Die Quelle
 * prüft Recht und Sichtbarkeit selbst, lässt Eigenes der Person weg und
 * liefert nur Gruppen mit Einträgen.
 */
interface SinceVisitSource {
    public function supports(Model $subject): bool;

    /** @return list<SinceVisitGroup> */
    public function groups(Model $subject, User $viewer, CarbonImmutable $since, int $limit): array;
}
