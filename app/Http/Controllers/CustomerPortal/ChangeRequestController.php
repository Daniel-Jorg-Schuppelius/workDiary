<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ChangeRequestController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\CustomerPortal;

use App\Enums\Customer\{PortalChangeKind, PortalChangeRequestStatus};
use App\Enums\Stammdaten\ContactSalutation;
use App\Http\Controllers\Concerns\ResolvesPortalUser;
use App\Http\Controllers\Controller;
use App\Models\Customer\PortalChangeRequest;
use App\Services\Customer\PortalChanges\{PortalChangeFields, PortalChangeSubmission};
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\View\View;

/**
 * Änderungsmeldungen im Kundenportal (Feature 218, MVP-2071): der Kunde sieht
 * seine Daten, meldet Änderungen als Prüffall und zieht offene Meldungen
 * zurück. Jede Abfrage ist auf Organisation und Kunde des Kontos begrenzt.
 */
class ChangeRequestController extends Controller {
    use ResolvesPortalUser;

    /** Leere Zeilen für weitere Ansprechpartner im Dialog. */
    private const int EMPTY_PERSON_ROWS = 2;

    public function __construct(
        private readonly PortalChangeFields $fields,
        private readonly PortalChangeSubmission $submission,
    ) {}

    public function index(): View {
        $customer = $this->portalCustomer();

        $current = [];
        foreach (PortalChangeKind::cases() as $kind) {
            $current[$kind->value] = $this->fields->current($customer, $kind);
        }
        $requests = PortalChangeRequest::query()->withoutGlobalScopes()
            ->where('organization_id', $customer->organization_id)
            ->where('customer_id', $customer->id)
            ->orderByDesc('created_at')
            ->paginate(20);
        $openKinds = PortalChangeRequest::query()->withoutGlobalScopes()
            ->where('organization_id', $customer->organization_id)
            ->where('customer_id', $customer->id)
            ->whereIn('status', PortalChangeRequestStatus::openValues())
            ->pluck('kind')
            ->map(static fn (PortalChangeKind $kind): string => $kind->value)
            ->all();

        $persons = $current[PortalChangeKind::ContactPersons->value]['contact_persons'] ?? [];
        for ($i = 0; $i < self::EMPTY_PERSON_ROWS && count($persons) < PortalChangeFields::MAX_PERSONS; $i++) {
            $persons[] = [];
        }

        return view('customer.changes.index', [
            'kinds' => PortalChangeKind::cases(),
            'current' => $current,
            'personRows' => $persons,
            'salutations' => ContactSalutation::cases(),
            'requests' => $requests,
            'openKinds' => $openKinds,
            'fields' => $this->fields,
        ]);
    }

    public function store(Request $request, string $kind): RedirectResponse {
        return $this->submit($request, PortalChangeKind::from($kind));
    }

    public function storeBank(Request $request): RedirectResponse {
        return $this->submit($request, PortalChangeKind::BankAccount);
    }

    public function withdraw(PortalChangeRequest $changeRequest): RedirectResponse {
        $user = $this->portalUser();
        abort_unless(
            (int) $changeRequest->organization_id === (int) $user->organization_id
            && (int) $changeRequest->customer_id === (int) $user->customer_id,
            404,
        );

        $withdrawn = $this->submission->withdraw($changeRequest, $user);

        return redirect()->route('customer.changes.index')
            ->with('status', (string) __($withdrawn ? 'portal_changes.portal.withdrawn' : 'portal_changes.portal.not_open'));
    }

    private function submit(Request $request, PortalChangeKind $kind): RedirectResponse {
        $user = $this->portalUser();
        $customer = $this->portalCustomer();
        $validated = $request->validate($this->fields->rules($kind));

        $this->submission->submit($user, $customer, $kind, $validated);

        return redirect()->route('customer.changes.index')
            ->with('status', (string) __($kind->requiresSecondConfirmation() ? 'portal_changes.portal.submitted_bank' : 'portal_changes.portal.submitted'));
    }
}
