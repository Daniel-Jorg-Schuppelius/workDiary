<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PortalChangeKind.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\Customer;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

/** Art einer Änderungsmeldung aus dem Kundenportal (Feature 218, MVP-2071). */
enum PortalChangeKind: string implements HasLabel {
    use HasOptions;

    case Address = 'address';
    case ShippingAddress = 'shipping_address';
    case BankAccount = 'bank_account';
    case Contact = 'contact';
    case ContactPersons = 'contact_persons';

    public function label(): string {
        return (string) __('enums.customer.portal_change_kind.' . $this->value);
    }

    public function icon(): string {
        return match ($this) {
            self::Address => 'home',
            self::ShippingAddress => 'local_shipping',
            self::BankAccount => 'account_balance',
            self::Contact => 'contact_phone',
            self::ContactPersons => 'groups',
        };
    }

    /** Kontobetrug: eine neue Bankverbindung übernimmt erst eine zweite, andere Person. */
    public function requiresSecondConfirmation(): bool {
        return $this === self::BankAccount;
    }

    /**
     * Felder der Meldung; die Ansprechpartner tragen zusätzlich die Liste `contact_persons`.
     *
     * @return list<string>
     */
    public function fields(): array {
        return match ($this) {
            self::Address => ['address_street', 'address_zip', 'address_city', 'country'],
            self::ShippingAddress => ['shipping_street', 'shipping_supplement', 'shipping_zip', 'shipping_city', 'shipping_country'],
            self::BankAccount => ['bank_account_holder', 'bank_iban', 'bank_bic', 'bank_name'],
            self::Contact => ['email', 'phone', 'mobile', 'fax', 'homepage'],
            self::ContactPersons => ['contact_salutation', 'contact_title', 'contact_first_name', 'contact_middle_names', 'contact_last_name'],
        };
    }
}
