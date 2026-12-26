<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ForwardWorkQuestionRequest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Requests\WorkQueue;

use App\Http\Requests\BaseFormRequest;
use App\Models\Platform\User;
use App\Rules\ExistsInCurrentOrganization;
use App\Support\Sqid;

/** Frage an eine andere Person weitergeben (Feature 179, MVP-2057). */
class ForwardWorkQuestionRequest extends BaseFormRequest {
    protected function prepareForValidation(): void {
        $value = $this->input('forward_to');
        $this->merge(['forward_to' => is_scalar($value) ? Sqid::decodeOrNumeric(User::class, (string) $value) : null]);
    }

    /** @return array<string, mixed> */
    public function rules(): array {
        return [
            'forward_to' => ['required', 'integer', new ExistsInCurrentOrganization()],
        ];
    }
}
