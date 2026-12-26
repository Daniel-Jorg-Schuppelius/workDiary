<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ReadsInstructionChoice.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Ai\Concerns;

use Illuminate\Http\Request;

/**
 * Gewählte Anweisung (`ai_instruction`, Sqid) aus der Anfrage (MVP-2076).
 * Ob sie freigegeben ist, prüft die Anweisungsbibliothek beim Auflösen.
 */
trait ReadsInstructionChoice {
    protected function instructionChoice(Request $request): ?string {
        $value = $request->validate(['ai_instruction' => ['nullable', 'string', 'max:64']])['ai_instruction'] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
