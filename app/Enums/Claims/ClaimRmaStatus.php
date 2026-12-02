<?php
/*
 * Created on   : Fri Jul 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ClaimRmaStatus.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\Claims;

use App\Enums\Concerns\{HasOptions, HasTransitions};
use App\Enums\Contracts\HasStatusTransitions;

/** RMA-/Rückläuferstatus (MVP-250). */
enum ClaimRmaStatus: string implements HasStatusTransitions {
    use HasOptions;
    use HasTransitions;

    case Announced = 'announced';
    case Received = 'received';
    case Inspecting = 'inspecting';
    case InRepair = 'in_repair';
    case Completed = 'completed';

    public function label(): string {
        return match ($this) {
            self::Announced => (string) __('enums.claims.claim_rma_status.announced'),
            self::Received => (string) __('enums.claims.claim_rma_status.received'),
            self::Inspecting => (string) __('enums.claims.claim_rma_status.inspecting'),
            self::InRepair => (string) __('enums.claims.claim_rma_status.in_repair'),
            self::Completed => (string) __('enums.claims.claim_rma_status.completed'),
        };
    }

    /** @return list<self> */
    public function allowedTransitions(): array {
        return match ($this) {
            self::Announced => [self::Received],
            self::Received => [self::Inspecting, self::InRepair, self::Completed],
            self::Inspecting => [self::InRepair, self::Completed],
            self::InRepair => [self::Completed],
            // Nur „Reparatur“ von vor MVP-1902: sie schloss ab, obwohl die Ware noch in Quarantäne liegt.
            self::Completed => [self::InRepair],
        };
    }

    /** Eingegangen und noch nicht entschieden: das Stück liegt bei uns in Quarantäne. */
    public function isHeld(): bool {
        return match ($this) {
            self::Received, self::Inspecting, self::InRepair => true,
            self::Announced, self::Completed => false,
        };
    }

    /** @return list<string> */
    public static function heldValues(): array {
        return array_values(array_map(static fn (self $status): string => $status->value, array_filter(self::cases(), static fn (self $status): bool => $status->isHeld())));
    }

    /**
     * Mögliche Verwendungsentscheidungen; aus der Reparatur heraus folgt genau eine andere (MVP-1902).
     *
     * @return list<ClaimRmaDisposition>
     */
    public function allowedDispositions(): array {
        return match ($this) {
            self::Received, self::Inspecting => ClaimRmaDisposition::cases(),
            self::InRepair => array_values(array_filter(ClaimRmaDisposition::cases(), static fn (ClaimRmaDisposition $disposition): bool => $disposition !== ClaimRmaDisposition::Repair)),
            self::Announced, self::Completed => [],
        };
    }
}
