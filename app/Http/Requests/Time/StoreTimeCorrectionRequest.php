<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : StoreTimeCorrectionRequest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Requests\Time;

use App\Http\Requests\BaseFormRequest;
use App\Models\Platform\User;
use App\Models\Time\TimeCorrectionRequest;
use App\Services\TimeApproval\TimeCorrectionService;
use App\Support\{MorphMap, Sqid};
use Illuminate\Validation\Rule;

/**
 * Korrekturantrag anlegen (MVP-1973). Geprüft wird hier nur die Form; was die Werte für den gewählten Eintrag bedeuten,
 * entscheidet {@see \App\Services\TimeApproval\TimeCorrectionItemInput}. `before`/`after` als JSON-Text senden Alt-Clients.
 */
class StoreTimeCorrectionRequest extends BaseFormRequest {
    public function authorize(): bool {
        return $this->user()?->can('create', TimeCorrectionRequest::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array {
        return [
            'user_id' => ['nullable', 'integer'],
            'scope_date' => ['required', 'date'],
            'reason' => ['required', 'string', 'min:' . TimeCorrectionService::REASON_MIN_LENGTH, 'max:4000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.target_type' => ['required', 'string', Rule::in([
                ...TimeCorrectionService::ALLOWED_TARGETS,
                ...array_map(MorphMap::alias(...), TimeCorrectionService::ALLOWED_TARGETS),
            ])],
            'items.*.target_id' => ['nullable', 'integer'],
            'items.*.action' => ['required', 'string', 'in:create,update,delete'],
            'items.*.date' => ['nullable', 'date_format:Y-m-d'],
            'items.*.start' => ['nullable', 'date_format:H:i'],
            'items.*.end' => ['nullable', 'date_format:H:i'],
            'items.*.end_date' => ['nullable', 'date_format:Y-m-d'],
            'items.*.break_minutes' => ['nullable', 'integer', 'min:0'],
            'items.*.minutes' => ['nullable', 'integer', 'min:0'],
            'items.*.description' => ['nullable', 'string'],
            'items.*.project' => ['nullable', 'string', 'max:64'],
            'items.*.task' => ['nullable', 'string', 'max:64'],
            'items.*.diary_entry' => ['nullable', 'string', 'max:64'],
            'items.*.activity_type' => ['nullable', 'string', 'max:32'],
            'items.*.category' => ['nullable', 'string', 'max:64'],
            'items.*.billable' => ['nullable', 'boolean'],
            'items.*.note' => ['nullable', 'string'],
            'items.*.before' => ['nullable', 'string'],
            'items.*.after' => ['nullable', 'string'],
        ];
    }

    /**
     * Sqids nur für die Prüfung auflösen; die Eingabe selbst bleibt, damit das Formular nach einem Fehler dieselbe
     * Auswahl zeigt. Unlesbares wird 0 und findet nichts, statt still „mich selbst“ oder „neu“ zu bedeuten.
     *
     * @return array<string, mixed>
     */
    public function validationData(): array {
        $data = parent::validationData();
        if (is_scalar($data['user_id'] ?? null) && (string) $data['user_id'] !== '') {
            $data['user_id'] = Sqid::decodeOrNumeric(User::class, (string) $data['user_id'], 0);
        }
        $data['items'] = array_map(static function (mixed $row): mixed {
            // Auf der Leitung sind Alias und Klassenname erlaubt (Alt-Clients).
            $class = is_array($row) && is_scalar($row['target_type'] ?? null) ? TimeCorrectionService::targetClass((string) $row['target_type']) : null;
            if ($class !== null && is_scalar($row['target_id'] ?? null) && (string) $row['target_id'] !== '') {
                $row['target_id'] = Sqid::decodeOrNumeric($class, (string) $row['target_id'], 0);
            }

            return $row;
        }, (array) ($data['items'] ?? []));

        return $data;
    }
}
