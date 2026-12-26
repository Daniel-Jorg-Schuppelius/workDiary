<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SaveOrderRoutineRequest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Requests\Diary;

use App\Enums\Recurrence\RoutineCustomerSelection;
use App\Http\Requests\Project\SaveRecurrenceRuleRequest;
use App\Models\Classification\EntryType;
use App\Models\Customer\Customer;
use App\Models\Platform\User;
use App\Models\Procedure\ProcedureTemplate;
use App\Rules\ExistsInCurrentOrganization;
use Illuminate\Validation\Rule;

/**
 * Routine (Feature 210, MVP-2048): die Felder der Wiederholungsregel, dazu
 * Kundenauswahl und Prozedurvorlage. Mit Kundenauswahl gibt es keinen
 * festen Kunden; die Optionen der Auswahl prüft der Controller gegen das,
 * was der Dialog angeboten hat.
 */
class SaveOrderRoutineRequest extends SaveRecurrenceRuleRequest {
    /** @var array<string, class-string> */
    protected array $sqidFields = [
        'customer_id' => Customer::class,
        'entry_type_id' => EntryType::class,
        'assigned_user_id' => User::class,
        'procedure_template_id' => ProcedureTemplate::class,
    ];

    protected function prepareForValidation(): void {
        parent::prepareForValidation();
        foreach (['customer_selection_kind', 'procedure_template_id', 'selection_filter', 'selection_trait', 'selection_service'] as $key) {
            if ($this->input($key) === '') {
                $this->merge([$key => null]);
            }
        }
        if ($this->input('customer_selection_kind') !== null) {
            $this->merge(['customer_id' => null]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array {
        $rules = parent::rules();
        $kind = RoutineCustomerSelection::tryFrom((string) $this->input('customer_selection_kind'));
        if ($kind !== null) {
            $rules['customer_id'] = ['nullable', 'integer', new ExistsInCurrentOrganization('customers')];
        }

        return [
            ...$rules,
            'customer_selection_kind' => ['nullable', Rule::enum(RoutineCustomerSelection::class)],
            'selection_filter' => ['nullable', 'string', 'max:64'],
            'selection_trait' => [$kind === RoutineCustomerSelection::DeadlineTrait ? 'required' : 'nullable', 'string', 'max:200'],
            'selection_service' => [$kind === RoutineCustomerSelection::Service ? 'required' : 'nullable', 'string', 'max:200'],
            'procedure_template_id' => ['nullable', 'integer', new ExistsInCurrentOrganization('procedure_templates')],
        ];
    }
}
