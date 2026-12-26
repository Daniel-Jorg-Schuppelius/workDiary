<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : StoreWorkQuestionRequest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Requests\WorkQueue;

use App\Http\Requests\BaseFormRequest;
use App\Models\Platform\User;
use App\Rules\ExistsInCurrentOrganization;
use App\Support\Sqid;

/**
 * Frage an eine Person stellen (Feature 179, MVP-2057). Die Person kommt als
 * Sqid, der Vorgang als Verweis `alias:sqid`; ob er sichtbar ist und die
 * Person ihn öffnen kann, prüfen Controller und Dienst.
 */
class StoreWorkQuestionRequest extends BaseFormRequest {
    public const int MAX_TEXT = 2000;

    protected function prepareForValidation(): void {
        $value = $this->input('addressee_user_id');
        $this->merge(['addressee_user_id' => is_scalar($value) ? Sqid::decodeOrNumeric(User::class, (string) $value) : null]);
    }

    /** @return array<string, mixed> */
    public function rules(): array {
        return [
            'subject' => ['required', 'string', 'max:120'],
            'addressee_user_id' => ['required', 'integer', new ExistsInCurrentOrganization()],
            'question' => ['required', 'string', 'min:3', 'max:' . self::MAX_TEXT],
        ];
    }
}
