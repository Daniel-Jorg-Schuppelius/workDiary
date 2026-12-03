<?php
/*
 * Created on   : Tue Jul 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : StoreProtocolRequest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Requests\Protocol;

use App\Enums\Protocol\{ProtocolType, ProtocolVisibility};
use App\Http\Controllers\Protocol\ProtocolController;
use App\Http\Requests\BaseFormRequest;
use App\Http\Requests\Concerns\{DecodesSqidOrNumericInputs, ParsesOrgLocalDateTimes};
use App\Models\Protocol\ProtocolTemplate;

/**
 * Validierung für das Anlegen eines Protokolls. Die Auflösung des Subjekts
 * (Typ-Whitelist {@see ProtocolController::SUBJECT_MAP} + Existenz) und die
 * Tag-Synchronisation bleiben im Controller. Berechtigung trägt der
 * Controller (ProtocolPolicy).
 */
class StoreProtocolRequest extends BaseFormRequest {
    use DecodesSqidOrNumericInputs;
    use ParsesOrgLocalDateTimes;

    /**
     * Der Anlegedialog (MVP-883) schickt den Bezug als Sqid, die API als ID.
     *
     * @return array<string, class-string>
     */
    protected function sqidFields(): array {
        $class = ProtocolController::SUBJECT_MAP[(string) $this->input('subject_kind')] ?? null;

        return ['template_id' => ProtocolTemplate::class] + ($class !== null ? ['subject_id' => $class] : []);
    }

    protected function prepareForValidation(): void {
        $this->mergeOrgLocalToUtc(['occurred_at']);
    }

    /** @return array<string, mixed> */
    public function rules(): array {
        return [
            'subject_kind' => ['required', 'string', 'in:' . implode(',', array_keys(ProtocolController::SUBJECT_MAP))],
            'subject_id' => ['required', 'integer', 'min:1'],
            // Rule::enum statt Handliste (Vollaudit 2026-07, N48).
            'type' => ['required', 'string', \Illuminate\Validation\Rule::enum(ProtocolType::class)],
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:10000'],
            'state_initial' => ['nullable', 'string', 'max:10000'],
            'occurred_at' => ['nullable', 'date', new \App\Rules\TimestampRange()],
            'template_id' => ['nullable', 'integer', new \App\Rules\ExistsInCurrentOrganization('protocol_templates')],
            'visibility' => ['nullable', 'string', \Illuminate\Validation\Rule::enum(ProtocolVisibility::class)],
            'tag_ids' => ['nullable', 'array'],
            'tag_ids.*' => ['nullable', 'string', 'max:64'],
            'new_tags' => ['nullable', 'string', 'max:500'],
        ];
    }
}
