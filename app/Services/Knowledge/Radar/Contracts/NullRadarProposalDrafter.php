<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : NullRadarProposalDrafter.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Knowledge\Radar\Contracts;

use App\Models\Knowledge\KnowledgePage;
use Illuminate\Database\Eloquent\Collection;

final class NullRadarProposalDrafter implements RadarProposalDrafter {
    public function draft(KnowledgePage $page, Collection $hits): ?string {
        return null;
    }
}
