<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AddressBookTransferController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Contacts;

use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Models\Contacts\AddressBookContact;
use App\Services\Contacts\AddressBook\Transfer\{AddressBookImport, CsvContacts, VCardContacts};
use CommonToolkit\Helper\Data\JsonHelper;
use Illuminate\Http\{RedirectResponse, Request, Response};
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Import und Export des Adressbuchs (MVP-2086) als vCard oder CSV. Exportiert
 * wird, was die Person sehen darf; importiert wird immer ins persönliche
 * Adressbuch, nach einer Vorschau mit Dublettenbefund.
 */
class AddressBookTransferController extends Controller {
    use ResolvesCurrentOrganization;

    /** Obergrenze der Importdatei in KB. */
    private const int MAX_IMPORT_KB = 2048;

    public function __construct(private readonly AddressBookImport $import) {}

    public function export(Request $request, VCardContacts $vcards, CsvContacts $csv): Response|StreamedResponse {
        Gate::authorize('viewAny', AddressBookContact::class);
        $user = $this->authUser();
        $query = AddressBookContact::query()->where('organization_id', $this->currentOrganization()->id)->visibleTo($user)->with('addresses')->orderBy('contact_name')->orderBy('company');
        match ($request->query('book')) {
            'personal' => $query->personalOf($user),
            'shared' => $query->shared(),
            default => null,
        };

        if ($request->query('format') === 'csv') {
            return $csv->export('address-book.csv', $query->lazyById());
        }

        return response($vcards->build($query->lazyById()), 200, [
            'Content-Type' => 'text/vcard; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="address-book.vcf"',
        ]);
    }

    public function importCreate(): View {
        Gate::authorize('create', AddressBookContact::class);

        return view('address-book._import_dialog', ['maxRows' => AddressBookImport::MAX_ROWS]);
    }

    /** Vorschau als eigene Seite: Befund je Zeile, Entscheidung bei Dubletten, noch nichts gespeichert. */
    public function importPreview(Request $request): View {
        Gate::authorize('create', AddressBookContact::class);
        $request->validate([
            'file' => ['required', 'file', 'mimes:vcf,csv,txt', 'max:' . self::MAX_IMPORT_KB],
        ]);
        $file = $request->file('file');
        if (! $file instanceof \Illuminate\Http\UploadedFile) {
            throw ValidationException::withMessages(['file' => (string) __('address_book.import.unreadable')]);
        }
        $preview = $this->import->preview($this->authUser(), $this->currentOrganization()->id, $this->import->read($file));

        return view('address-book.import_preview', [
            'preview' => $preview,
            'payload' => JsonHelper::encode(array_map(static fn (array $row): array => ['data' => $row['data'], 'status' => $row['status'], 'match' => $row['match']], $preview)),
            'summary' => array_count_values(array_column($preview, 'status')),
        ]);
    }

    public function importStore(Request $request): RedirectResponse {
        Gate::authorize('create', AddressBookContact::class);
        $data = $request->validate([
            'rows' => ['required', 'string', 'max:2000000'],
            'decisions' => ['nullable', 'array'],
        ]);
        try {
            $rows = JsonHelper::decode((string) $data['rows']);
        } catch (Throwable) {
            $rows = null;
        }
        if (! is_array($rows) || ! array_is_list($rows) || count($rows) > AddressBookImport::MAX_ROWS) {
            throw ValidationException::withMessages(['rows' => (string) __('address_book.import.unreadable')]);
        }

        $counts = $this->import->commit($this->authUser(), $this->currentOrganization()->id, $rows, (array) ($data['decisions'] ?? []));

        return redirect()->route('address-book.index', ['book' => 'personal'])
            ->with('success', __('address_book.import.done', $counts));
    }
}
