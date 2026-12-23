<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PortalAgenda.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\CustomerPortal;

use App\Enums\Calendar\AppointmentRequestStatus;
use App\Enums\Customer\CustomerDeadlineStatus;
use App\Enums\CustomerPortal\PortalCapability;
use App\Enums\Diary\{DocumentApprovalStatus, DocumentRequestStatus, Status};
use App\Models\Calendar\AppointmentRequest;
use App\Models\Customer\{Customer, CustomerDeadline};
use App\Models\Diary\{DiaryEntry, DocumentApprovalRequest, OrderDocumentRequest};
use App\Models\Platform\Organization;
use App\Services\Customer\Deadlines\CustomerDeadlineRuleSets;
use App\Support\Query\DateRange;
use App\Support\Tz;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * „Was steht an“ (Feature 218, MVP-2072): nur Daten des eigenen Kunden und
 * je Abschnitt nur mit dessen Bereichsfreigabe — Fristen zusätzlich nur in
 * den freigegebenen Fristarten, Unterlagen nur angeforderte.
 */
final class PortalAgenda {
    private const int LIMIT = 20;

    public function __construct(
        private readonly PortalVisibility $visibility,
        private readonly CustomerDeadlineRuleSets $ruleSets,
    ) {}

    /**
     * @return array{deadlines: list<array{label: string, period: string, due_on: CarbonImmutable}>, appointments: Collection<int, AppointmentRequest>, documents: Collection<int, OrderDocumentRequest>, approvals: Collection<int, DocumentApprovalRequest>, shows: array<string, bool>}
     */
    public function forCustomer(Customer $customer): array {
        $shows = [
            'deadlines' => $this->ruleSets->portalKinds((int) $customer->organization_id) !== [],
            'appointments' => $this->visibility->allows($customer, PortalCapability::Appointments),
            'documents' => $this->visibility->allows($customer, PortalCapability::DocumentRequests),
            'approvals' => $this->visibility->allows($customer, PortalCapability::Approvals),
        ];

        return [
            'deadlines' => $shows['deadlines'] ? $this->deadlines($customer) : [],
            'appointments' => $shows['appointments'] ? $this->appointments($customer) : new Collection,
            'documents' => $shows['documents'] ? $this->documentRequests($customer)->take(self::LIMIT) : new Collection,
            'approvals' => $shows['approvals'] ? $this->approvals($customer) : new Collection,
            'shows' => $shows,
        ];
    }

    /**
     * Angeforderte Positionen offener Aufträge des Kunden, nach Auftrag.
     *
     * @return Collection<int, OrderDocumentRequest>
     */
    public function documentRequests(Customer $customer, bool $withReceived = false): Collection {
        $statuses = $withReceived ? [DocumentRequestStatus::Requested->value, DocumentRequestStatus::Received->value] : [DocumentRequestStatus::Requested->value];

        return OrderDocumentRequest::query()->withoutGlobalScopes()
            ->where('organization_id', $customer->organization_id)
            ->whereNotNull('requested_at')
            ->whereIn('status', $statuses)
            ->whereIn('diary_entry_id', $this->openOrders($customer))
            ->with('diaryEntry:id,title,customer_id,organization_id')
            ->orderBy('diary_entry_id')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /** @return list<array{label: string, period: string, due_on: CarbonImmutable}> */
    private function deadlines(Customer $customer): array {
        $organization = Organization::query()->findOrFail($customer->organization_id);
        $released = $this->ruleSets->portalKinds($organization);
        $rows = CustomerDeadline::query()->withoutGlobalScopes()
            ->where('organization_id', $customer->organization_id)
            ->where('customer_id', $customer->id)
            ->whereIn('status', CustomerDeadlineStatus::openValues())
            ->where('due_on', '>=', DateRange::day(Tz::today($organization)))
            ->orderBy('due_on')
            ->limit(200)
            ->get();

        $out = [];
        foreach ($rows as $deadline) {
            if (! CustomerDeadlineRuleSets::isPortalKind($released, $deadline->rule_set, $deadline->kind)) {
                continue;
            }
            $set = $this->ruleSets->get($organization, $deadline->rule_set);
            $out[] = [
                'label' => $set?->kindLabel($deadline->kind) ?? $deadline->kind,
                'period' => $deadline->period_key->label(),
                'due_on' => CarbonImmutable::instance($deadline->due_on),
            ];
            if (count($out) >= self::LIMIT) {
                break;
            }
        }

        return $out;
    }

    /** @return Collection<int, AppointmentRequest> */
    private function appointments(Customer $customer): Collection {
        return AppointmentRequest::query()->withoutGlobalScopes()
            ->where('organization_id', $customer->organization_id)
            ->where('customer_id', $customer->id)
            ->where('status', AppointmentRequestStatus::Confirmed->value)
            ->where('start_at', '>=', CarbonImmutable::now())
            ->orderBy('start_at')
            ->limit(self::LIMIT)
            ->get(['id', 'organization_id', 'customer_id', 'status', 'start_at', 'end_at', 'service_label', 'location']);
    }

    /** @return Collection<int, DocumentApprovalRequest> */
    private function approvals(Customer $customer): Collection {
        return DocumentApprovalRequest::query()
            ->forPortalCustomer((int) $customer->organization_id, (int) $customer->id)
            ->whereIn('status', DocumentApprovalStatus::pendingValues())
            ->orderBy('created_at')
            ->limit(self::LIMIT)
            ->get();
    }

    /**
     * Aufträge des Kunden, die im Portal noch etwas annehmen: nicht storniert, nicht abgerechnet.
     *
     * @return Builder<DiaryEntry>
     */
    public function openOrders(Customer $customer): Builder {
        return DiaryEntry::query()->withoutGlobalScopes()
            ->select('id')
            ->where('organization_id', $customer->organization_id)
            ->where('customer_id', $customer->id)
            ->whereNotIn('status', [Status::Cancelled->value, Status::Invoiced->value]);
    }
}
