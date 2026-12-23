<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PortalOrderProgress.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\CustomerPortal;

use App\Enums\Diary\Status;
use App\Models\Classification\EntryType;
use App\Models\Customer\Customer;
use App\Models\Diary\DiaryEntry;
use Carbon\CarbonImmutable;

/**
 * „Wo steht meine Sache?“ (Feature 218, MVP-2072): je Auftrag mit im Portal
 * freigegebener Eintragsart die Stufen und die erreichte Stufe. Ausgegeben
 * werden nur Titel, Stufen, Stand und Ansprechpartner — keine Notizen,
 * keine Beträge, keine weiteren Namen.
 */
final class PortalOrderProgress {
    /** Abgeschlossene Aufträge bleiben so lange sichtbar. */
    private const int CLOSED_MONTHS = 12;

    private const int LIMIT = 50;

    public function __construct(private readonly PortalResponsibility $responsibility) {}

    /**
     * @return list<array{order: DiaryEntry, title: string, stages: list<string>, current: int|null, contact: string|null, closed: bool}>
     */
    public function forCustomer(Customer $customer): array {
        $types = EntryType::query()->withoutGlobalScopes()
            ->where('organization_id', $customer->organization_id)
            ->where('is_portal_visible', true)
            ->get()
            ->keyBy('id');
        if ($types->isEmpty()) {
            return [];
        }

        $closed = [Status::Done->value, Status::AcceptedFinal->value, Status::Invoiced->value];
        $orders = DiaryEntry::query()->withoutGlobalScopes()
            ->where('organization_id', $customer->organization_id)
            ->where('customer_id', $customer->id)
            ->whereIn('entry_type_id', $types->keys()->all())
            ->where('status', '!=', Status::Cancelled->value)
            ->where(static fn ($q) => $q->whereNotIn('status', $closed)
                ->orWhere('updated_at', '>=', CarbonImmutable::now()->subMonths(self::CLOSED_MONTHS)))
            ->with('assignedUser:id,name,deactivated_at,customer_id')
            ->orderByRaw('CASE WHEN status IN (?, ?, ?) THEN 1 ELSE 0 END', $closed)
            ->orderByDesc('updated_at')
            ->limit(self::LIMIT)
            ->get();

        $fallback = null;
        $rows = [];
        foreach ($orders as $order) {
            /** @var EntryType $type */
            $type = $types->get($order->entry_type_id);
            $stages = $type->portalStages();
            $slug = $order->status->slug();
            $current = null;
            foreach ($stages as $index => $stage) {
                if (in_array($slug, $stage['statuses'], true)) {
                    $current = $index;
                }
            }
            $assigned = $order->assignedUser;
            $contact = $assigned !== null && $assigned->deactivated_at === null && $assigned->customer_id === null
                ? $assigned->name
                : ($fallback ??= ($this->responsibility->contactFor($customer)->name ?? ''));

            $rows[] = [
                'order' => $order,
                'title' => $order->title !== null && $order->title !== '' ? $order->title : $type->label,
                'stages' => array_column($stages, 'label'),
                'current' => $current,
                'contact' => $contact !== '' ? $contact : null,
                'closed' => in_array($order->status->value, $closed, true),
            ];
        }

        return $rows;
    }
}
