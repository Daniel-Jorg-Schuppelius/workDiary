<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ResolvesEntryTypeReport.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Reporting\Concerns;

use App\Enums\Diary\Status;
use App\Models\Classification\EntryType;
use App\Models\Customer\Customer;
use App\Models\Platform\User;
use App\Services\Reporting\ReportFilters;
use App\Support\Sqid;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Filter der Auftragstypanalyse, gemeinsam mit ihren Detailseiten (MVP-1922):
 * Zahl und Link zeigen dieselbe Menge — samt Projekt und ausgeblendeten Kunden.
 */
trait ResolvesEntryTypeReport {
    use ResolvesStandardReportFilters;

    /** Typwert der Zeile „Ohne Auftragstyp“; ohne Parameter gilt jeder Typ. */
    protected const string WITHOUT_ENTRY_TYPE = 'none';

    /** @var list<string> */
    protected const array ENTRY_TYPE_FILTER_FIELDS = ['customer', 'project', 'user', 'status', 'include_excluded'];

    protected function entryTypeFilters(Request $request, CarbonImmutable $from, CarbonImmutable $to): ReportFilters {
        $statusValues = array_map(static fn (Status $status): string => (string) $status->value, Status::cases());
        $filters = $this->standardFilters($request, self::ENTRY_TYPE_FILTER_FIELDS, $from, $to, $statusValues);

        // Legacy-Parameter (customer_id/user_id — alte Bookmarks) ins Standard-Set
        // übernehmen, damit Partial, Links und Audit denselben Stand sehen.
        $customerId = $filters->customerId ?? Sqid::decodeOrNumeric(Customer::class, $request->query('customer_id'));
        $userId = $filters->userId ?? Sqid::decodeOrNumeric(User::class, $request->query('user_id'));
        if ($customerId === $filters->customerId && $userId === $filters->userId) {
            return $filters;
        }

        return new ReportFilters(
            from: $from,
            to: $to,
            customerId: $customerId,
            projectId: $filters->projectId,
            userId: $userId,
            status: $filters->status,
            excludedCustomerIds: $filters->excludedCustomerIds,
            includeExcludedCustomers: $filters->includeExcludedCustomers,
        );
    }

    /**
     * Parameter der Detailseiten einer Zeile; $entryTypeId 0 = „Ohne Auftragstyp“.
     *
     * @return array<string, string>
     */
    protected function entryTypeDrilldownParams(int $entryTypeId, ReportFilters $filters): array {
        return [
            'entry_type_id' => $entryTypeId > 0 ? Sqid::encode(EntryType::class, $entryTypeId) : self::WITHOUT_ENTRY_TYPE,
        ] + $filters->toQueryParams();
    }
}
