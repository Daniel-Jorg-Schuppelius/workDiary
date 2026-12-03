<?php
/*
 * Created on   : Fri May 22 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SavePerDiemTripRequest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Http\Requests\Travel;

use App\Http\Requests\BaseFormRequest;
use App\Http\Requests\Concerns\{DecodesSqidInputs, ParsesOrgLocalDateTimes};
use App\Models\Customer\Customer;
use App\Models\Travel\PerDiemTrip;
use Closure;
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class SavePerDiemTripRequest extends BaseFormRequest {
    use DecodesSqidInputs, ParsesOrgLocalDateTimes;

    protected function prepareForValidation(): void {
        $this->mergeOrgLocalToUtc(['started_at', 'ended_at']);
        if ($this->filled('country')) {
            $this->merge(['country' => $this->string('country')->upper()->value()]);
        }
        // Ohne Ort gilt der Ort des gewählten Kunden, das Land nur ohne eigene Angabe (Pilot 2026-11-03).
        if (! $this->filled('location')) {
            $customerId = $this->decodedInputId('customer_id', Customer::class);
            $customer = $customerId !== null ? Customer::query()->find($customerId) : null;
            if ($customer instanceof Customer && StringHelper::trimToNull($customer->address_city) !== null) {
                $this->merge(['location' => $customer->address_city]);
                if (! $this->filled('country') && is_string($customer->country) && strlen($customer->country) === 2) {
                    $this->merge(['country' => strtoupper($customer->country)]);
                }
            }
        }
    }

    /** @var array<string, class-string> */
    protected array $sqidFields = [
        'project_id' => \App\Models\Project\Project::class,
        'customer_id' => \App\Models\Customer\Customer::class,
        'travel_log_id' => \App\Models\Travel\TravelLog::class,
    ];

    /** @return array<string, mixed> */
    public function rules(): array {
        return [
            'country' => ['required', 'string', \Illuminate\Validation\Rule::enum(\CommonToolkit\Enums\CountryCode::class)],
            'purpose' => ['required', 'string', 'max:255'],
            'location' => ['required', 'string', 'max:255'],
            'workplace_key' => ['nullable', 'string', 'max:100'],
            'project_id' => ['nullable', 'integer', new \App\Rules\ExistsInCurrentOrganization('projects')],
            'customer_id' => ['nullable', 'integer', new \App\Rules\ExistsInCurrentOrganization('customers')],
            'travel_log_id' => ['nullable', 'integer', new \App\Rules\ExistsInCurrentOrganization('travel_logs')],
            'started_at' => ['required', 'date'],
            'ended_at' => ['required', 'date', 'after_or_equal:started_at'],
            'accommodation_provided' => ['sometimes', 'boolean'],
            // Fehlt das Feld, bleibt die Angabe offen; das Formular schickt es bei Reisen über Mitternacht immer mit.
            'is_overnight' => ['sometimes', Rule::requiredIf(fn (): bool => $this->crossesMidnight()), 'nullable', 'boolean',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! $this->boolean('is_overnight') && $this->boolean('accommodation_provided') && $this->crossesMidnight()) {
                        $fail((string) __('expenses.per_diem.overnight_conflict'));
                    }
                }],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /** Nach Ortstagen der reisenden Person; die Zeiten stehen hier schon in UTC. */
    private function crossesMidnight(): bool {
        $trip = $this->route('perDiemTrip');
        $probe = new PerDiemTrip(['user_id' => $trip instanceof PerDiemTrip ? $trip->user_id : Auth::id()]);
        try {
            $probe->started_at = Carbon::parse($this->string('started_at')->value(), 'UTC');
            $probe->ended_at = Carbon::parse($this->string('ended_at')->value(), 'UTC');
        } catch (\Throwable) {
            return false; // Die Regel `date` meldet das Feld.
        }

        return $this->filled(['started_at', 'ended_at']) && $probe->crossesMidnight();
    }
}
