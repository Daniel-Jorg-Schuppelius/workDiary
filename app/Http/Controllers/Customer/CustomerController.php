<?php
/*
 * Created on   : Fri May 15 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CustomerController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Http\Controllers\Customer;

use App\Enums\Numbering\NumberScope;
use App\Enums\User\Permission;
use App\Exceptions\CustomerDeletionBlockedException;
use App\Http\Controllers\Concerns\{ArchivesModels, ParsesIndexQuery, ResolvesGlobalDateRange};
use App\Http\Controllers\Concerns\SavesCustomFields;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Diary\DiaryController;
use App\Http\Requests\Customer\SaveCustomerRequest;
use App\Models\Classification\Tag;
use App\Models\Customer\Customer;
use App\Models\Platform\User;
use App\Plugins\PluginManager;
use App\Services\Customer\{CustomerDeletion, CustomerDetailAssembler};
use App\Services\Numbering\NumberAuthority;
use App\Services\Stammdaten\ContactMasterDataPusher;
use App\Support\{CsvExport, Setting, Tz};
use App\Support\OrganizationContext;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{Auth, Gate};
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerController extends Controller {
    use \App\Http\Controllers\Concerns\IssuesContactNumbers;
    use \App\Http\Controllers\Concerns\WritesContactDetails;

    use ArchivesModels;
    use ParsesIndexQuery;
    use ResolvesGlobalDateRange;
    use SavesCustomFields;

    private const array ALLOWED_SORTS = ['name', 'number', 'company', 'created_at'];

    public function index(Request $request, PluginManager $plugins): View {
        Gate::authorize('viewAny', Customer::class);

        ['status' => $status, 'search' => $search, 'sort' => $sort, 'dir' => $dir]
            = $this->parseIndexQuery($request, self::ALLOWED_SORTS, 'name');

        $customers = Customer::query()
            ->search($search)
            ->when($status === 'active', fn($q) => $q->whereNull('archived_at'))
            ->when($status === 'archived', fn($q) => $q->whereNotNull('archived_at'))
            ->when($status === 'billable_pending', function ($q): void {
                $q->whereNull('archived_at')->withUnexportedBillable();
            })
            ->withCount('projects')
            ->orderBy($sort, $dir)
            ->paginate((int) Setting::get('pagination.customers', 25))
            ->withQueryString();

        return view('customers.index', [
            'customers' => $customers,
            'status' => $status,
            'search' => $search,
            'sort' => $sort,
            'dir' => $dir,
            'customColumns' => app(\App\Services\Fields\CustomFieldService::class)->listColumnsFor($customers->getCollection(), Customer::class, (int) Auth::user()?->organization_id),
        ]);
    }

    public function show(Request $request, Customer $customer, CustomerDetailAssembler $assembler): View {
        Gate::authorize('view', $customer);

        /** @var User $viewer */
        $viewer = Auth::user();

        // Timeline-Filter/-Fenster sind Request-Concern und bleiben deshalb hier
        // (MVP-340, Muster wie DiaryController); ebenso der globale Header-Zeitraum.
        $timelineType = (string) $request->query('timeline_type', '');
        $timelineLimit = max(1, min(500, (int) $request->query('timeline_limit', 15)));

        return view('customers.show', $assembler->assemble(
            $customer,
            $viewer,
            $this->globalDateRange(),
            $timelineType,
            $timelineLimit,
        ));
    }

    public function create(): View {
        Gate::authorize('create', Customer::class);

        return view('customers._form_dialog', [
            'customer' => null,
            'isDialog' => true,
            'numberLockedBy' => app(NumberAuthority::class)->numberLockedBy(NumberScope::Customer, OrganizationContext::currentId() ?? Auth::user()?->organization_id),
            'allTags' => Tag::query()->orderBy('name')->get(),
            'customerGroups' => app(\App\Services\Classification\ClassificationResolver::class)->list((int) Auth::user()?->organization_id, \App\Enums\Classification\ClassificationDomain::CustomerGroup),
            // Leistungsvorlagen als Vorschlag für den Leistungsumfang (Feature 199, MVP-1674).
            'serviceTemplates' => Gate::allows('manage', \App\Models\Customer\CustomerDeadline::class)
                ? app(\App\Services\ServicePlan\ServiceTemplates::class)->offered((int) (OrganizationContext::currentId() ?? Auth::user()?->organization_id))
                : collect(),
        ]);
    }

    public function store(SaveCustomerRequest $request): RedirectResponse {
        Gate::authorize('create', Customer::class);

        $data = $request->validated();
        $custom = $this->validatedCustomFields($request, Customer::class);
        $tagIds = $data['tag_ids'] ?? [];
        $newTagsRaw = (string) ($data['new_tags'] ?? '');
        $customerGroupId = $data['customer_group_id'] ?? null;
        unset($data['tag_ids'], $data['new_tags'], $data['custom'], $data['customer_group_id']);
        $contactDetails = $this->pullContactDetails($data);

        $customer = Customer::create($data + ['created_by' => Auth::id()]);
        $this->writeContactDetails($customer, $contactDetails);
        $customer->syncTagsFromInput($tagIds, \App\Support\TagInput::names($newTagsRaw));
        $customer->syncCustomFields($custom);
        $customer->syncClassificationDomain(\App\Enums\Classification\ClassificationDomain::CustomerGroup, $customerGroupId !== null ? [(int) $customerGroupId] : []);
        // Gewählte Leistungsvorlagen als Leistungsumfang (Feature 199, MVP-1674); ergänzt nur Fehlendes.
        $templates = array_values(array_filter((array) $request->input('service_templates', []), 'is_string'));
        if ($templates !== [] && Gate::allows('manage', \App\Models\Customer\CustomerDeadline::class)) {
            app(\App\Services\ServicePlan\ServiceTemplates::class)->applyToCustomer($customer, $templates, $this->authUser());
        }

        $flash = $this->issueContactNumber($customer) + ['success' => __('Kunde angelegt.')];
        // Leitweg-ID (MVP-1687): gespeichert wird trotzdem, die Warnung steht neben einer Nummernwarnung.
        $leitwegWarning = $request->leitwegIdWarning();
        if ($leitwegWarning !== null) {
            $flash['warning'] = trim(($flash['warning'] ?? '') . ' ' . $leitwegWarning);
        }

        return redirect()->route('customers.show', $customer)->with($flash);
    }

    public function edit(Customer $customer): View {
        Gate::authorize('update', $customer);

        return view('customers._form_dialog', [
            'customer' => $customer,
            'isDialog' => true,
            'numberLockedBy' => app(NumberAuthority::class)->numberLockedBy(NumberScope::Customer, $customer->organization_id, (string) $customer->number_source),
            'allTags' => Tag::query()->orderBy('name')->get(),
            'customerGroups' => app(\App\Services\Classification\ClassificationResolver::class)->list((int) $customer->organization_id, \App\Enums\Classification\ClassificationDomain::CustomerGroup),
        ]);
    }

    public function update(SaveCustomerRequest $request, Customer $customer): RedirectResponse {
        Gate::authorize('update', $customer);

        $data = $request->validated();
        $custom = $this->validatedCustomFields($request, Customer::class);
        $tagIds = $data['tag_ids'] ?? [];
        $newTagsRaw = (string) ($data['new_tags'] ?? '');
        $customerGroupId = $data['customer_group_id'] ?? null;
        unset($data['tag_ids'], $data['new_tags'], $data['custom'], $data['customer_group_id']);
        $contactDetails = $this->pullContactDetails($data);

        // fill() vor save(): getDirty() kennt die Änderungen erst danach.
        $customer->fill($data);
        $changed = array_keys($customer->getDirty());
        $customer->save();
        $changed = array_merge($changed, $this->writeContactDetails($customer, $contactDetails));
        $customer->syncTagsFromInput($tagIds, \App\Support\TagInput::names($newTagsRaw));
        $customer->syncCustomFields($custom);
        $customer->syncClassificationDomain(\App\Enums\Classification\ClassificationDomain::CustomerGroup, $customerGroupId !== null ? [(int) $customerGroupId] : []);

        // Korrigierte Stammdaten zurück ans Buchhaltungsprogramm — sonst holt der nächste
        // Abgleich den alten Wert wieder.
        $pushed = app(ContactMasterDataPusher::class)->pushIfLinked($customer, $changed);

        // Abrechenbar-Schalter auf offene Zeiten durchziehen — billable ist am
        // Eintrag ein Snapshot und bliebe sonst auf dem alten Wert stehen.
        $syncedBillable = in_array('billable', $changed, true)
            ? app(\App\Services\Billing\TimeEntryBillableSyncService::class)->syncCustomer($customer)
            : 0;

        $message = $pushed !== []
            ? __('Kunde aktualisiert und an :system übertragen.', ['system' => implode(', ', $pushed)])
            : __('Kunde aktualisiert.');
        if ($syncedBillable > 0) {
            $message .= ' ' . trans_choice(':count offener Zeiteintrag an die neue Abrechenbarkeit angepasst.|:count offene Zeiteinträge an die neue Abrechenbarkeit angepasst.', $syncedBillable, ['count' => $syncedBillable]);
        }

        $redirect = redirect()->route('customers.show', $customer)->with('success', $message);
        $leitwegWarning = $request->leitwegIdWarning();

        return $leitwegWarning !== null ? $redirect->with('warning', $leitwegWarning) : $redirect;
    }

    public function destroy(Customer $customer): RedirectResponse {
        Gate::authorize('delete', $customer);

        // Sperren, KI-Gedächtnis und Standardprojekt wie über die API (MVP-1591).
        try {
            app(CustomerDeletion::class)->delete($customer);
        } catch (CustomerDeletionBlockedException $e) {
            return redirect()->route('customers.show', $customer)->with('error', $e->getMessage());
        }

        return redirect()->toList('customers.index')
            ->with('success', __('Kunde gelöscht.'));
    }

    public function archive(Customer $customer): RedirectResponse {
        return $this->archiveModel($customer, __('Kunde archiviert.'));
    }

    public function restore(Customer $customer): RedirectResponse {
        return $this->restoreModel($customer, __('Kunde wiederhergestellt.'));
    }

    /**
     * CSV-Export der aktuell sichtbaren Kunden (Filter & Suche aus Request).
     */
    public function export(Request $request): StreamedResponse {
        Gate::authorize(Permission::CustomerExport->value);

        $status = $request->string('status')->toString() ?: 'active';
        $search = $request->string('q')->toString();

        $query = Customer::query()
            ->search($search)
            ->when($status === 'active', fn($q) => $q->whereNull('archived_at'))
            ->when($status === 'archived', fn($q) => $q->whereNotNull('archived_at'))
            ->when($status === 'billable_pending', function ($q): void {
                $q->whereNull('archived_at')->withUnexportedBillable();
            })
            ->orderBy('name');

        $filename = 'kunden-' . Tz::now()->format('Y-m-d-His') . '.csv';
        // Eigene Felder der Organisation als Zusatzspalten (MVP-1615).
        $customFields = app(\App\Services\Fields\CustomFieldService::class);
        $customColumns = $customFields->exportColumns(Customer::class, (int) Auth::user()?->organization_id);
        if ($customColumns !== []) {
            $query->with('customFieldValue');
        }

        // Ansprechpartner je Bereich (MVP-2066); eigene Kopfzeile, damit der Import-Alias „Ansprechpartner“ eindeutig bleibt.
        $areas = app(\App\Services\Contacts\ContactAreas::class);
        $areaLabels = $areas->labels((int) Auth::user()?->organization_id);
        $rows = (static function () use ($query, $customFields, $areas, $areaLabels): \Generator {
            /** @var Customer $c */
            foreach ($query->lazy(500) as $c) {
                $shipping = $c->shippingAddressFields();
                yield [
                    $c->number,
                    $c->name,
                    $c->company,
                    $c->vat_id,
                    $c->register_number,
                    $c->email,
                    $c->phone ?: $c->mobile,
                    $c->address_street,
                    $c->address_zip,
                    $c->address_city,
                    $c->country,
                    ...array_values($shipping),
                    $c->currency->value,
                    $c->hourly_rate?->getAmount(),
                    $c->billable ? 'ja' : 'nein',
                    Tz::toLocal($c->archived_at)?->format('Y-m-d') ?? '',
                    Tz::toLocal($c->created_at)?->format('Y-m-d') ?? '',
                    $areas->exportCell($c, $areaLabels),
                    ...$customFields->exportRow($c),
                ];
            }
        })();

        return CsvExport::streamFromRows($filename, [
            'Nummer',
            'Name',
            'Firma',
            'USt-IdNr.',
            // Kopfzeilen wie die Aliase des CSV-Imports, damit die Liste wieder einlesbar bleibt (MVP-1703).
            'Registernummer',
            'E-Mail',
            'Telefon',
            'Straße',
            'PLZ',
            'Ort',
            'Land',
            'Lieferstraße',
            'Lieferadresszusatz',
            'Liefer-PLZ',
            'Lieferort',
            'Lieferland',
            'Währung',
            'Stundensatz',
            'Abrechenbar',
            'Archiviert',
            'Angelegt',
            __('contact_areas.export.column'),
            ...array_column($customColumns, 'label'),
        ], $rows);
    }
}
