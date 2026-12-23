<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ContactAreaController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Contacts;

use App\Enums\User\Permission;
use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Models\Contacts\ContactArea;
use App\Services\Contacts\ContactAreas;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{Auth, Gate};
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Bereiche der Ansprechpartner und Schalter für Geburtstage (Feature 217,
 * MVP-2066/2067). Bereiche werden abgeschaltet, nicht gelöscht: ihr Schlüssel
 * steht in den Einträgen der Ansprechpartner.
 */
class ContactAreaController extends Controller {
    use ResolvesCurrentOrganization;

    public function index(ContactAreas $areas): View {
        Gate::authorize(Permission::CustomerContactAreasManage->value);

        return view('admin.contact-areas.index', [
            'areas' => ContactArea::query()->ordered()->get(),
            'birthdays' => $areas->birthdaysEnabled($this->currentOrganization()),
        ]);
    }

    public function create(): View {
        Gate::authorize(Permission::CustomerContactAreasManage->value);

        return view('admin.contact-areas._dialog', ['area' => new ContactArea]);
    }

    public function edit(ContactArea $contactArea): View {
        Gate::authorize(Permission::CustomerContactAreasManage->value);

        return view('admin.contact-areas._dialog', ['area' => $contactArea]);
    }

    public function store(Request $request): RedirectResponse {
        Gate::authorize(Permission::CustomerContactAreasManage->value);
        $organizationId = $this->currentOrganization()->id;
        $data = $request->validate([
            'key' => ['required', 'string', 'max:64', 'regex:/^[a-z][a-z0-9_]*$/', Rule::unique('contact_areas', 'key')->where('organization_id', $organizationId)],
            'label' => ['required', 'string', 'max:120'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ]);
        ContactArea::query()->create([
            'organization_id' => $organizationId,
            'key' => $data['key'],
            'label' => trim((string) $data['label']),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'created_by' => Auth::id(),
            'updated_by' => Auth::id(),
        ]);

        return redirect()->toList('admin.contact-areas.index')->with('success', __('contact_areas.flash.saved'));
    }

    public function update(Request $request, ContactArea $contactArea): RedirectResponse {
        Gate::authorize(Permission::CustomerContactAreasManage->value);
        $data = $request->validate([
            'label' => ['required', 'string', 'max:120'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ]);
        $contactArea->update([
            'label' => trim((string) $data['label']),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'updated_by' => Auth::id(),
        ]);

        return redirect()->toList('admin.contact-areas.index')->with('success', __('contact_areas.flash.saved'));
    }

    public function toggle(ContactArea $contactArea): RedirectResponse {
        Gate::authorize(Permission::CustomerContactAreasManage->value);
        $contactArea->update(['is_active' => ! $contactArea->is_active, 'updated_by' => Auth::id()]);

        return back()->with('success', $contactArea->is_active ? __('contact_areas.flash.activated') : __('contact_areas.flash.deactivated'));
    }

    public function birthdays(Request $request, ContactAreas $areas): RedirectResponse {
        Gate::authorize(Permission::CustomerContactAreasManage->value);
        $enabled = $request->validate(['enabled' => ['required', 'boolean']])['enabled'];
        $cleaned = $areas->setBirthdays($this->currentOrganization(), (bool) $enabled);

        return back()->with('success', $enabled
            ? __('contact_areas.flash.birthdays_on')
            : __('contact_areas.flash.birthdays_off', ['count' => $cleaned]));
    }
}
