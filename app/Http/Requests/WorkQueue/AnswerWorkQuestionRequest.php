<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AnswerWorkQuestionRequest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Requests\WorkQueue;

use App\Enums\WorkQueue\WorkQuestionAnswer;
use App\Http\Requests\BaseFormRequest;
use Illuminate\Validation\Rule;

/** Schnellantwort auf eine Frage: Ja, Nein oder Notiz (Feature 179, MVP-2057). */
class AnswerWorkQuestionRequest extends BaseFormRequest {
    /** @return array<string, mixed> */
    public function rules(): array {
        return [
            'answer_kind' => ['required', Rule::enum(WorkQuestionAnswer::class)],
            'answer' => ['nullable', 'string', 'max:' . StoreWorkQuestionRequest::MAX_TEXT, 'required_if:answer_kind,' . WorkQuestionAnswer::Note->value],
        ];
    }
}
