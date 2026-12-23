<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : InstructedRequest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Ai\Contracts;

use App\Services\Ai\Dto\AiInstructionText;

/** Anfrage, die eine freigegebene Anweisung der Organisation tragen kann (MVP-2076): Formulieren, Zusammenfassen, Übersetzen. */
interface InstructedRequest {
    public function instruction(): ?AiInstructionText;
}
