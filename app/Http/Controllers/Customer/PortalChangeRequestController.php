<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PortalChangeRequestController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Customer;

use App\Enums\Customer\{PortalChangeKind, PortalChangeRequestStatus};
use App\Enums\User\Permission;
use App\Http\Controllers\Concerns\{ResolvesCurrentOrganization, ResolvesGlobalDateRange};
use App\Http\Controllers\Controller;
use App\Models\Approval\Approval;
use App\Models\Customer\{Customer, PortalChangeRequest};
use App\Services\Contacts\ContactAreas;
use App\Services\Customer\PortalChanges\{PortalChangeFields, PortalChangeReview};
use App\Services\Stammdaten\Contracts\ContactPushTarget;
use App\Settings\SettingsRegistry;
use App\Support\{ErrorText, Tz};
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;
use RuntimeException;

/**
 * Prüfung der Änderungsmeldungen aus dem Kundenportal (Feature 218, MVP-2071):
 * Liste (offene immer, erledigte im globalen Zeitraum) und Prüfseite mit
 * Vorher/Nachher, Abweichung des Stamms, Rückrufhinweis und Entscheidung.
 */
class PortalChangeRequestController extends Controller {
    use ResolvesCurrentOrganization;
    use ResolvesGlobalDateRange;

    public function __construct(
        private readonly PortalChangeFields $fields,
        private readonly PortalChangeReview $review,
        private readonly ContactAreas $areas,
    ) {}

    public function index(Request $request): View {
        Gate::authorize(Permission::PortalChangesDecide->value);
        $organization = $this->currentOrganization();
        [$from, $to] = $this->globalDateRangeBounds();
        $kind = PortalChangeKind::tryFrom($request->string('kind')->toString());
        $showOpen = $request->string('show')->toString() === 'open';

        $requests = PortalChangeRequest::query()
            ->where('organization_id', $organization->id)
            ->where(static fn ($query) => $query->whereIn('status', PortalChangeRequestStatus::openValues())
                ->orWhereBetween('closed_at', Tz::dayBounds($from, $to)))
            ->when($showOpen, static fn ($query) => $query->whereIn('status', PortalChangeRequestStatus::openValues()))
            ->when($kind !== null, static fn ($query) => $query->where('kind', $kind?->value))
            ->with(['customer:id,name', 'confirmer:id,name'])
            ->orderByDesc('created_at')
            ->paginate(25)
            ->withQueryString();

        return view('customer-change-requests.index', [
            'requests' => $requests,
            'showOpen' => $showOpen,
            'openCount' => PortalChangeRequest::query()->where('organization_id', $organization->id)
                ->whereIn('status', PortalChangeRequestStatus::openValues())->count(),
        ]);
    }

    public function show(PortalChangeRequest $changeRequest): View {
        Gate::authorize(Permission::PortalChangesDecide->value);
        $this->assertSameOrganization($changeRequest);
        $changeRequest->load(['customer', 'portalUser:id,name', 'confirmer:id,name', 'decider:id,name', 'phoneVerifier:id,name']);
        $customer = $changeRequest->customer;
        abort_unless($customer instanceof Customer, 404);

        $kind = $changeRequest->kind;
        $open = $changeRequest->status->isOpen();
        $current = $this->fields->current($customer, $kind);
        $drifted = $open && $this->fields->differs($kind, $current, $changeRequest->previous_values);
        $callback = $kind === PortalChangeKind::BankAccount ? $this->review->callbackPhones($customer) : ['phones' => [], 'withheld' => 0];

        return view('customer-change-requests.show', [
            'change' => $changeRequest,
            'customer' => $customer,
            'rows' => $this->fields->rows($kind, $changeRequest->previous_values, $changeRequest->proposed_values, revealIban: $open),
            'currentRows' => $drifted ? $this->fields->rows($kind, $current, $current, revealIban: true) : [],
            'drifted' => $drifted,
            'canDecide' => $this->review->canDecide($changeRequest, $this->authUser()),
            'ownConfirmation' => $changeRequest->confirmed_user_id !== null && (int) $changeRequest->confirmed_user_id === (int) $this->authUser()->id,
            'knownPhones' => $callback['phones'],
            'withheldPhones' => $callback['withheld'],
            'areaRecipients' => $kind === PortalChangeKind::ContactPersons && $open ? $this->areaRecipients($customer, $changeRequest) : [],
            'recentContact' => $kind === PortalChangeKind::BankAccount && $open ? $this->review->recentContactAdoption($changeRequest) : null,
            'accountingLeads' => (string) app(SettingsRegistry::class)->effective(ContactPushTarget::AUTHORITY_KEY, $this->currentOrganization())->value === ContactPushTarget::AUTHORITY_ACCOUNTING,
            'steps' => Approval::query()
                ->where('approvable_type', $changeRequest->getMorphClass())
                ->where('approvable_id', $changeRequest->id)
                ->whereNotNull('decision')
                ->with('decidedBy:id,name')
                ->orderBy('round')->orderBy('step')->orderBy('id')
                ->get(),
        ]);
    }

    public function decide(Request $request, PortalChangeRequest $changeRequest): RedirectResponse {
        Gate::authorize(Permission::PortalChangesDecide->value);
        $this->assertSameOrganization($changeRequest);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'reason' => ['nullable', 'required_if:decision,rejected', 'string', 'max:2000'],
            'acknowledge_drift' => ['nullable', 'boolean'],
        ]);

        $step = $this->review->openStep($changeRequest);
        if ($step === null) {
            return back()->withErrors(['decision' => (string) __('portal_changes.review.not_open')]);
        }
        try {
            $result = $this->review->decide($step, $this->authUser(), (string) $data['decision'], $data['reason'] ?? null, null, (bool) ($data['acknowledge_drift'] ?? false));
        } catch (RuntimeException|InvalidArgumentException $e) {
            return back()->withErrors(['decision' => ErrorText::for($e)]);
        }

        return redirect()->route('customer-change-requests.show', $changeRequest)
            ->with('status', (string) __('portal_changes.review.result.' . $result));
    }

    public function verifyPhone(PortalChangeRequest $changeRequest): RedirectResponse {
        Gate::authorize(Permission::PortalChangesDecide->value);
        $this->assertSameOrganization($changeRequest);
        try {
            $this->review->verifyByPhone($changeRequest, $this->authUser());
        } catch (RuntimeException $e) {
            return back()->withErrors(['decision' => ErrorText::for($e)]);
        }

        return redirect()->route('customer-change-requests.show', $changeRequest)
            ->with('status', (string) __('portal_changes.review.phone_verified'));
    }

    /** @return list<array{name: string, email: string, areas: string}> */
    private function areaRecipients(Customer $customer, PortalChangeRequest $changeRequest): array {
        $labels = $this->areas->labels((int) $customer->organization_id);

        return array_map(static fn (array $change): array => [
            ...$change,
            'areas' => implode(', ', array_map(static fn (string $key): string => $labels[$key] ?? $key, $change['areas'])),
        ], $this->fields->areaRecipientChanges($customer, $changeRequest->proposed_values));
    }
}
