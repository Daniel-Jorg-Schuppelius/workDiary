<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WorkDigestSection.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\WorkQueue\Contracts;

use App\Models\Platform\{Organization, User};
use App\Services\WorkQueue\Dto\WorkDigestBlock;

/**
 * Zusatzabschnitt der Tageskurzfassung (Feature 179, MVP-2057), etwa die
 * Ton-Ampeln aus Feature 216. Das Modul meldet ihn in `extensions()` seines
 * Manifests; gelesen wird nur für aktive Module. Der Abschnitt prüft selbst,
 * was die Person sehen darf, und nennt keine Zahlen zu anderen Personen.
 */
interface WorkDigestSection {
    /** Abschnitt für die Person — null, wenn es nichts zu sagen gibt oder sie es nicht sehen darf. */
    public function section(User $recipient, Organization $organization): ?WorkDigestBlock;
}
