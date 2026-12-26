<?php
/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : UpdateCustomerTaxNoticeRequest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Requests\Customer;

use Illuminate\Support\Arr;

/**
 * Bescheid bearbeiten (MVP-2111): dieselben Angaben wie beim Erfassen, ohne
 * Kunde, zuständige Person, Prüfauftrag und Dokument — die gehören zur Frist
 * bzw. entstehen nur beim Erfassen.
 */
class UpdateCustomerTaxNoticeRequest extends StoreCustomerTaxNoticeRequest {
    /** @return array<string, mixed> */
    public function rules(): array {
        return Arr::except(parent::rules(), ['customer', 'responsible_user_id', 'review_order', 'document']);
    }
}
