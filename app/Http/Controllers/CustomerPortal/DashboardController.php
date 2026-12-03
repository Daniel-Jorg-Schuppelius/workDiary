<?php
/*
 * Created on   : Sat May 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DashboardController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Http\Controllers\CustomerPortal;

use App\Enums\Customer\IntakeStatus;
use App\Enums\CustomerPortal\PortalCapability;
use App\Enums\Invoicing\InvoiceStatus;
use App\Http\Controllers\Concerns\ResolvesPortalUser;
use App\Http\Controllers\Controller;
use App\Models\Customer\CustomerIntake;
use App\Models\Diary\{DiaryEntry, OpenIssue};
use App\Models\Invoicing\Invoice;
use App\Models\Project\Project;
use App\Models\Reselling\ResaleSubscription;
use App\Services\Billing\Contracts\ExternalRevenue;
use App\Services\Billing\Dto\ExternalInvoiceQuery;
use App\Services\Customer\Intake\CustomerIntakeStages;
use App\Services\CustomerPortal\Contracts\PortalNoticeSource;
use App\Services\CustomerPortal\{PortalInsights, PortalNavigation, PortalTimeEntries, PortalVisibility};
use App\Services\Licensing\ModuleExtensions;
use App\Support\{MorphMap, Tz};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

class DashboardController extends Controller {
    use ResolvesPortalUser;

    public function __invoke(PortalVisibility $visibility, ModuleExtensions $extensions, CustomerIntakeStages $stages, PortalTimeEntries $portalTimes, PortalNavigation $navigation): View {
        $user = $this->portalUser();
        $customerId = (int) $user->customer_id;
        $customer = $this->portalCustomer();

        // Kacheln/Zähler nur für freigegebene Bereiche (MVP-511) — nicht
        // Freigegebenes wird weder gezählt noch verlinkt.
        $stats = [];
        if ($visibility->allows($customer, PortalCapability::Diary)) {
            $stats['diary'] = DiaryEntry::query()->where('customer_id', $customerId)->count();
        }
        if ($visibility->timeDetail($customer) !== \App\Enums\CustomerPortal\PortalTimeDetail::None) {
            // Dieselbe Grundmenge wie die Liste (MVP-1237): Stunden des laufenden Jahres, Einträge gesamt.
            $stats['time_minutes'] = (int) $portalTimes->yearQuery($customer, Tz::today()->year)->sum('time_entries.minutes');
            $stats['time_entries'] = $portalTimes->baseQuery($customer)->count();
        }
        if ($visibility->allows($customer, PortalCapability::Invoices)) {
            // Wie die Liste: Entwürfe sind interne Arbeitsstände (MVP-1019), dazu die
            // Rechnungen des Buchhaltungsprogramms (MVP-1118); offen = nicht bezahlt bzw. Restbetrag.
            $local = Invoice::query()->where('customer_id', $customerId)->where('status', '!=', InvoiceStatus::Draft)->get(['id', 'status']);
            $external = app(ExternalRevenue::class)->invoices(new ExternalInvoiceQuery(customerId: $customerId, organizationId: (int) $customer->organization_id));
            $stats['invoices'] = $local->count() + count($external);
            $stats['invoices_open'] = $local->filter(static fn (Invoice $invoice): bool => in_array($invoice->status, [InvoiceStatus::Issued, InvoiceStatus::PartiallyPaid], true))->count()
                + count(array_filter($external, static fn ($invoice): bool => $invoice->open > 0));
        }
        if ($visibility->allows($customer, PortalCapability::OpenIssues)) {
            $stats['open_issues'] = OpenIssue::query()
                ->where('visibility', \App\Enums\OpenIssue\OpenIssueVisibility::Customer->value)
                ->whereNull('closed_at')
                ->where(function (Builder $q) use ($customerId): void {
                    $q->where(function (Builder $sub) use ($customerId): void {
                        $sub->where('subject_type', MorphMap::alias(\App\Models\Customer\Customer::class))
                            ->where('subject_id', $customerId);
                    })
                        ->orWhere(function (Builder $sub) use ($customerId): void {
                            $sub->where('subject_type', MorphMap::alias(DiaryEntry::class))
                                ->whereIn('subject_id', DiaryEntry::query()
                                    ->where('customer_id', $customerId)
                                    ->select('id'));
                        })
                        ->orWhere(function (Builder $sub) use ($customerId): void {
                            $sub->where('subject_type', MorphMap::alias(Project::class))
                                ->whereIn('subject_id', Project::query()
                                    ->where('customer_id', $customerId)
                                    ->select('id'));
                        });
                })
                ->count();
        }
        if ($visibility->allows($customer, PortalCapability::Subscriptions)) {
            // Bestand wie in „meine Abos": Kunde + Endkunden, Org-Grenze des Portalkontos.
            $stats['subscriptions'] = ResaleSubscription::query()
                ->where('organization_id', (int) $user->organization_id)
                ->forCustomer($customer)
                ->visibleInPortal()
                ->count();
        }

        if ($visibility->allows($customer, PortalCapability::Intakes)) {
            // Laufende Vorgänge und die, bei denen der Kunde am Zug ist (MVP-1075).
            $intakes = CustomerIntake::query()->ofPortalUser($user)
                ->whereIn('status', [...array_map(static fn (IntakeStatus $s): string => $s->value, IntakeStatus::open()), IntakeStatus::HandedOver->value])
                ->with('quote')
                ->latest('id')
                ->limit(200)
                ->get();
            $stats['intakes'] = $intakes->filter(fn (CustomerIntake $intake): bool => $intake->status->isOpen())->count();
            $stats['intakes_action'] = $intakes->filter(fn (CustomerIntake $intake): bool => $stages->for($intake)->actionRequired)->count();
        }

        // Hinweise der Module (MVP-915, z. B. Krisenmitteilungen); eine fehlerhafte Quelle fällt einzeln aus.
        $notices = [];
        $organization = $user->organization;
        if ($organization !== null) {
            foreach ($extensions->activeFor(PortalNoticeSource::class, $organization) as $class) {
                try {
                    /** @var PortalNoticeSource $source */
                    $source = app($class);
                    array_push($notices, ...$source->portalNotices($organization, $customer));
                } catch (Throwable $e) {
                    Log::warning('portal notice source failed', ['source' => $class, 'organization_id' => $organization->id, 'error' => $e->getMessage()]);
                }
            }
        }

        // Kennzahlenzeile „Dieses Jahr" (MVP-1243): nur mit Freigabe „Auswertungen", keine Diagramme.
        $insights = $visibility->allows($customer, PortalCapability::Insights)
            ? app(PortalInsights::class)->summary($customer, Tz::today()->year)
            : null;

        return view('customer.dashboard', [
            'user' => $user,
            'customer' => $customer,
            'stats' => $stats,
            'notices' => $notices,
            'insights' => $insights,
            // Bereichskacheln aus derselben Liste wie die Navigation (E5).
            'areas' => $navigation->areas($customer),
        ]);
    }
}
