<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : StoreCustomCustomerDeadlineRequest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Requests\Customer;

use App\Http\Requests\BaseFormRequest;
use App\Models\Platform\User;
use App\Rules\ExistsInCurrentOrganization;
use App\Services\Customer\Deadlines\CustomerDeadlineRuleSets;
use App\Support\Sqid;

/**
 * Eigene Kundenfrist anlegen (Feature 197, MVP-2070): Titel, Termin, Vorwarnung
 * in Tagen (leer = Vorgabe der Organisation), zuständige Person, Notiz.
 */
class StoreCustomCustomerDeadlineRequest extends BaseFormRequest {
    protected function prepareForValidation(): void {
        $responsible = $this->input('responsible_user_id');
        $this->merge([
            'responsible_user_id' => is_scalar($responsible) && $responsible !== '' ? Sqid::decodeOrNumeric(User::class, (string) $responsible) : null,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array {
        return [
            'customer' => ['required', 'string', 'max:64'],
            'title' => ['required', 'string', 'max:200'],
            'due_on' => ['required', 'date_format:Y-m-d'],
            'lead_days' => ['nullable', 'integer', 'min:0', 'max:' . CustomerDeadlineRuleSets::MAX_WARN_DAYS],
            'responsible_user_id' => ['nullable', 'integer', new ExistsInCurrentOrganization()],
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
