<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : StoreCustomerTaxNoticeRequest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Requests\Customer;

use App\Http\Requests\BaseFormRequest;
use App\Models\Platform\User;
use App\Rules\ExistsInCurrentOrganization;
use App\Support\Period\PeriodKey;
use App\Support\Sqid;
use Closure;
use CommonToolkit\Helper\Data\StringHelper;

/**
 * Bescheid erfassen (Feature 197, MVP-2070): Steuerart, Zeitraum, Bescheiddatum,
 * Aufgabe zur Post (Vorgabe: Bescheiddatum), Notiz, zuständige Person und ob
 * ein Prüfauftrag entsteht. Kunde und Steuerart prüft der Controller gegen die
 * Organisation.
 */
class StoreCustomerTaxNoticeRequest extends BaseFormRequest {
    protected function prepareForValidation(): void {
        $period = StringHelper::trimToNull(is_string($this->input('period_key')) ? $this->input('period_key') : null);
        $responsible = $this->input('responsible_user_id');
        $this->merge([
            'period_key' => $period !== null ? (PeriodKey::tryParse($period)?->key() ?? $period) : null,
            'posted_on' => StringHelper::trimToNull(is_string($this->input('posted_on')) ? $this->input('posted_on') : null) ?? $this->input('issued_on'),
            'responsible_user_id' => is_scalar($responsible) && $responsible !== '' ? Sqid::decodeOrNumeric(User::class, (string) $responsible) : null,
            'review_order' => $this->boolean('review_order'),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array {
        return [
            'customer' => ['required', 'string', 'max:64'],
            'product_group_code' => ['required', 'string', 'max:64'],
            'period_key' => ['required', 'string', 'max:10', static function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || PeriodKey::tryParse($value) === null) {
                    $fail((string) __('customer_deadline.error.period'));
                }
            }],
            'issued_on' => ['required', 'date_format:Y-m-d'],
            'posted_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:issued_on'],
            'note' => ['nullable', 'string', 'max:2000'],
            'responsible_user_id' => ['nullable', 'integer', new ExistsInCurrentOrganization()],
            'review_order' => ['boolean'],
            'document' => ['nullable', 'string', 'max:64'],
        ];
    }

    /** Das allgemeine `issued_on` heißt „Rechnungsdatum“; hier ist es das Datum des Bescheids. */
    public function attributes(): array {
        return [
            'issued_on' => (string) __('customer_deadline.notice.issued_on'),
            'posted_on' => (string) __('customer_deadline.notice.posted_on'),
        ];
    }
}
