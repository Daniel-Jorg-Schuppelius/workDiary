<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SaveWebInquiryFormRequest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Requests\Sales;

use App\Enums\User\Permission;
use App\Http\Requests\BaseFormRequest;
use App\Http\Requests\Concerns\DecodesSqidInputs;
use App\Models\Invoicing\TextBlock;
use App\Models\Platform\Team;
use App\Rules\ExistsInCurrentOrganization;
use Illuminate\Support\Facades\Gate;

/** Anfrageformular der Website anlegen oder ändern (Feature 219, MVP-2074). */
final class SaveWebInquiryFormRequest extends BaseFormRequest {
    use DecodesSqidInputs;

    /** @var array<string, class-string> */
    protected array $sqidFields = [
        'team_id' => Team::class,
        'confirmation_text_block_id' => TextBlock::class,
        'decline_text_block_id' => TextBlock::class,
    ];

    public function authorize(): bool {
        return Gate::allows(Permission::LeadsWebformManage->value);
    }

    protected function prepareForValidation(): void {
        foreach (array_keys($this->sqidFields) as $key) {
            if ($this->input($key) === '' || $this->input($key) === '0') {
                $this->merge([$key => null]);
            }
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array {
        return [
            'name' => ['required', 'string', 'max:160'],
            'team_id' => ['nullable', 'integer', new ExistsInCurrentOrganization('teams')],
            'confirmation_text_block_id' => ['nullable', 'integer', new ExistsInCurrentOrganization('text_blocks')],
            'decline_text_block_id' => ['nullable', 'integer', new ExistsInCurrentOrganization('text_blocks')],
            'privacy_notice' => ['nullable', 'string', 'max:5000'],
            'embed_origins' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],
            'fields' => ['nullable', 'array'],
            'fields.*' => ['array'],
            'fields.*.key' => ['nullable', 'string', 'max:64'],
            'fields.*.label' => ['nullable', 'string', 'max:160'],
            'fields.*.type' => ['nullable', 'string', 'max:32'],
            'fields.*.required' => ['nullable'],
            'fields.*.options' => ['nullable', 'string', 'max:2000'],
            'fields.*.help' => ['nullable', 'string', 'max:500'],
            'fields.*.unit' => ['nullable', 'string', 'max:20'],
            'fields.*.min' => ['nullable', 'numeric'],
            'fields.*.max' => ['nullable', 'numeric'],
            'fields.*.visible_if' => ['nullable', 'array'],
            'fields.*.visible_if.field' => ['nullable', 'string', 'max:160'],
            'fields.*.visible_if.op' => ['nullable', 'string', 'max:16'],
            'fields.*.visible_if.value' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array {
        return [
            'name' => (string) __('web_inquiry.admin.field.name'),
            'team_id' => (string) __('web_inquiry.admin.field.team'),
            'confirmation_text_block_id' => (string) __('web_inquiry.admin.field.confirmation_block'),
            'decline_text_block_id' => (string) __('web_inquiry.admin.field.decline_block'),
            'privacy_notice' => (string) __('web_inquiry.admin.field.privacy_notice'),
            'embed_origins' => (string) __('web_inquiry.admin.field.embed_origins'),
            'is_active' => (string) __('web_inquiry.admin.field.is_active'),
        ];
    }
}
