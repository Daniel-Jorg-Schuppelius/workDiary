<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RadarProposalDrafter.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Knowledge\Radar\Contracts;

use App\Models\Knowledge\{KnowledgePage, KnowledgeSourceHit};
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * KI-Entwurf eines Radar-Änderungsvorschlags (Feature 191, MVP-2078); die
 * Umsetzung liegt im KI-Modul, ohne KI-Modul antwortet die Null-Bindung.
 */
interface RadarProposalDrafter {
    public const string CAPABILITY = 'knowledge.radar_proposal';

    /**
     * @param  Collection<int, KnowledgeSourceHit>  $hits  in der Reihenfolge der Nummern [1], [2] …
     * @return string|null Änderungshinweise als Markdown; null ohne KI-Modul
     *
     * @throws ValidationException wenn der Aufruf scheitert
     */
    public function draft(KnowledgePage $page, Collection $hits): ?string;
}
