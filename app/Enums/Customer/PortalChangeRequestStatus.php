<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PortalChangeRequestStatus.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\Customer;

use App\Enums\Concerns\{HasOptions, HasTransitions};
use App\Enums\Contracts\{HasLabel, HasStatusTransitions};

/**
 * Stand einer Änderungsmeldung (Feature 218, MVP-2071). „Bestätigt“ gibt es
 * nur bei der Bankverbindung: die erste Person hat bestätigt, die zweite fehlt.
 */
enum PortalChangeRequestStatus: string implements HasLabel, HasStatusTransitions {
    use HasOptions;
    use HasTransitions;

    case Submitted = 'submitted';
    case Confirmed = 'confirmed';
    case Adopted = 'adopted';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';

    public function label(): string {
        return (string) __('enums.customer.portal_change_status.' . $this->value);
    }

    /** Der Kunde sieht keine Zwischenstufe der internen Prüfung. */
    public function portalLabel(): string {
        return $this->isOpen()
            ? (string) __('portal_changes.portal.in_review')
            : $this->label();
    }

    public function tone(): string {
        return match ($this) {
            self::Submitted => 'info',
            self::Confirmed => 'warning',
            self::Adopted => 'success',
            self::Rejected => 'error',
            self::Withdrawn => 'ghost',
        };
    }

    public function isOpen(): bool {
        return $this === self::Submitted || $this === self::Confirmed;
    }

    /** @return list<string> */
    public static function openValues(): array {
        return [self::Submitted->value, self::Confirmed->value];
    }

    /** @return list<self> */
    public function allowedTransitions(): array {
        return match ($this) {
            self::Submitted => [self::Confirmed, self::Adopted, self::Rejected, self::Withdrawn],
            self::Confirmed => [self::Adopted, self::Rejected, self::Withdrawn],
            self::Adopted, self::Rejected, self::Withdrawn => [],
        };
    }
}
