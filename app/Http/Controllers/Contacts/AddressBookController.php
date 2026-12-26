<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AddressBookController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Contacts;

use App\Enums\User\Permission;
use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Http\Requests\Contacts\SaveAddressBookContactRequest;
use App\Models\Contacts\AddressBookContact;
use App\Services\Contacts\AddressBook\AddressBook;
use App\Services\Contacts\AddressBook\Exceptions\AddressBookConflictException;
use App\Support\SqidEncoder;
use Illuminate\Http\{JsonResponse, RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Adressbuch (Feature 209, MVP-2086): persönliche und gemeinsame Kontakte.
 * Listen und Zähler zeigen nur, was die Person sehen darf; persönliche
 * Kontakte anderer kommen in keiner Abfrage vor.
 */
class AddressBookController extends Controller {
    use ResolvesCurrentOrganization;

    /** Bereichsfilter der Liste. */
    private const array BOOKS = ['all', 'personal', 'shared'];

    public function __construct(private readonly AddressBook $book) {}

    public function index(Request $request): View {
        Gate::authorize('viewAny', AddressBookContact::class);
        $user = $this->authUser();
        $organizationId = $this->currentOrganization()->id;

        $book = in_array($request->query('book'), self::BOOKS, true) ? (string) $request->query('book') : 'all';
        $term = trim($request->string('q')->value());
        $single = $request->filled('contact') ? app(SqidEncoder::class)->decode(AddressBookContact::class, $request->string('contact')->value()) : null;

        $visible = static fn () => AddressBookContact::query()->where('organization_id', $organizationId)->visibleTo($user);
        $counts = [
            'all' => $visible()->count(),
            'personal' => $visible()->personalOf($user)->count(),
            'shared' => $visible()->shared()->count(),
        ];

        $query = $visible()->matching($term)->with('sharer:id,name');
        match ($book) {
            'personal' => $query->personalOf($user),
            'shared' => $query->shared(),
            default => null,
        };
        if ($request->filled('contact')) {
            $query->whereKey($single ?? 0);
        }

        return view('address-book.index', [
            'contacts' => $query->orderBy('contact_name')->orderBy('company')->orderBy('id')->paginate(30)->withQueryString(),
            'counts' => $counts,
            'filters' => ['book' => $book, 'q' => $term, 'contact' => $request->string('contact')->value()],
            'hasActiveFilters' => $book !== 'all' || $term !== '' || $request->filled('contact'),
            'canManageExternal' => $user->can(Permission::ExternalParticipantManage->value),
        ]);
    }

    public function create(): View {
        Gate::authorize('create', AddressBookContact::class);

        return view('address-book._form_dialog', ['contact' => null]);
    }

    public function show(AddressBookContact $contact): View {
        Gate::authorize('view', $contact);

        return view('address-book._show_dialog', ['contact' => $contact->load('sharer:id,name')]);
    }

    public function store(SaveAddressBookContactRequest $request): RedirectResponse {
        Gate::authorize('create', AddressBookContact::class);
        $this->book->create($this->authUser(), $this->currentOrganization()->id, $request->validated());

        return redirect()->toList('address-book.index')->with('success', __('address_book.flash.created'));
    }

    public function edit(AddressBookContact $contact): View {
        Gate::authorize('update', $contact);

        return view('address-book._form_dialog', ['contact' => $contact]);
    }

    public function update(SaveAddressBookContactRequest $request, AddressBookContact $contact): RedirectResponse|JsonResponse {
        Gate::authorize('update', $contact);
        try {
            $this->book->update($this->authUser(), $contact, $request->validated(), $request->integer('version') ?: null);
        } catch (AddressBookConflictException) {
            return $this->conflict($request);
        }

        return redirect()->toList('address-book.index')->with('success', __('address_book.flash.updated'));
    }

    public function destroy(Request $request, AddressBookContact $contact): RedirectResponse|JsonResponse {
        Gate::authorize('delete', $contact);
        try {
            $this->book->delete($contact, null);
        } catch (AddressBookConflictException) {
            return $this->conflict($request);
        }

        return redirect()->toList('address-book.index')->with('success', __('address_book.flash.deleted'));
    }

    public function shareDialog(AddressBookContact $contact): View {
        Gate::authorize('share', $contact);

        return view('address-book._share_dialog', [
            'contact' => $contact,
            'duplicates' => $this->book->sharedDuplicates($contact),
        ]);
    }

    public function share(Request $request, AddressBookContact $contact): RedirectResponse|JsonResponse {
        Gate::authorize('share', $contact);
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'resolution' => ['nullable', 'string', 'max:80'],
        ]);
        // „merge:<Sqid>“ ergänzt den genannten gemeinsamen Eintrag.
        [$resolution, $sqid] = array_pad(explode(':', (string) ($data['resolution'] ?? ''), 2), 2, null);
        $targetId = $resolution === AddressBook::SHARE_MERGE ? app(SqidEncoder::class)->decode(AddressBookContact::class, (string) $sqid) : null;
        $target = $targetId !== null ? AddressBookContact::query()->shared()->whereKey($targetId)->first() : null;

        try {
            $this->book->share($this->authUser(), $contact, (int) $data['version'], $resolution !== '' ? $resolution : null, $target);
        } catch (AddressBookConflictException) {
            return $this->conflict($request);
        }

        return redirect()->toList('address-book.index')->with('success', __('address_book.flash.shared'));
    }

    /** Konkurrierende Änderung: nicht überschreiben, neu laden lassen. */
    private function conflict(Request $request): RedirectResponse|JsonResponse {
        $message = (string) __('address_book.conflict');
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 409);
        }

        return redirect()->toList('address-book.index')->withErrors(['version' => $message]);
    }
}
