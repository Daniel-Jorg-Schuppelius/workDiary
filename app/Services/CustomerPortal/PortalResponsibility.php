<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PortalResponsibility.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\CustomerPortal;

use App\Models\Customer\{Customer, CustomerDeadlineProfile};
use App\Models\Diary\DiaryEntry;
use App\Models\Platform\{Organization, User};
use App\Models\Scopes\OrganizationScope;
use App\Support\Tz;

/**
 * Wer für einen Portalkunden zuständig ist (Feature 218): die Person am
 * Auftrag, sonst die Kundenverantwortung der geltenden Fristenfassung, für
 * Rückrufe zuletzt Anleger des Kunden und Inhaber der Organisation. Nur
 * aktive Konten des Teams, nie ein Portalkonto.
 */
final class PortalResponsibility {
    public function contactFor(Customer $customer, ?DiaryEntry $order = null): ?User {
        return $this->firstActive((int) $customer->organization_id, [
            $order?->assigned_user_id,
            ...$this->customerResponsibles($customer),
        ]);
    }

    /** Empfänger einer Rückrufbitte: nie leer, solange die Organisation ein aktives Konto hat. */
    public function callbackRecipient(Customer $customer): ?User {
        $owner = Organization::query()->whereKey($customer->organization_id)->value('owner_id');

        return $this->firstActive((int) $customer->organization_id, [
            ...$this->customerResponsibles($customer),
            $customer->created_by,
            $owner,
        ]);
    }

    /** @return list<int> */
    private function customerResponsibles(Customer $customer): array {
        $organization = Organization::query()->find($customer->organization_id);

        return array_values(CustomerDeadlineProfile::query()->withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $customer->organization_id)
            ->where('customer_id', $customer->id)
            ->whereNotNull('responsible_user_id')
            ->validOn(Tz::today($organization))
            ->orderByDesc('valid_from')
            ->orderByDesc('id')
            ->pluck('responsible_user_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all());
    }

    /** @param list<mixed> $candidates */
    private function firstActive(int $organizationId, array $candidates): ?User {
        $ids = array_values(array_unique(array_map('intval', array_filter($candidates, static fn (mixed $id): bool => is_numeric($id) && (int) $id > 0))));
        if ($ids === []) {
            return null;
        }
        $active = User::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->whereNull('customer_id')
            ->whereNull('deactivated_at')
            ->whereKey($ids)
            ->get()
            ->keyBy('id');
        foreach ($ids as $id) {
            if ($active->has($id)) {
                return $active->get($id);
            }
        }

        return null;
    }
}
