<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CustomerManualDeadlineController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Customer;

use App\Enums\Classification\ClassificationDomain;
use App\Enums\User\Permission;
use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\{StoreCustomCustomerDeadlineRequest, StoreCustomerTaxNoticeRequest, UpdateCustomerTaxNoticeRequest};
use App\Models\Communication\MailFiling;
use App\Models\Customer\{Customer, CustomerDeadline, CustomerTaxNotice};
use App\Models\Diary\DiaryEntry;
use App\Models\Document\Document;
use App\Models\Platform\{Organization, User};
use App\Services\Classification\ClassificationResolver;
use App\Services\Customer\Deadlines\{CustomerDeadlineOverview, CustomerDeadlineProfileService, CustomerManualDeadlineService, TaxNoticeRecognizer};
use App\Services\Customer\Deadlines\RuleSets\TaxAdvisoryDeadlineRuleSet;
use App\Support\{CarbonFmt, Sqid, Tz};
use App\Support\Period\PeriodKey;
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Bescheid erfassen und eigene Kundenfrist anlegen (Feature 197, MVP-2070),
 * beides als Dialog aus der Fristenübersicht, dem Kunden-Cockpit oder — beim
 * Bescheid — vorbelegt aus dem Protokoll der Mail-Ablage. Recht: Kundenfristen
 * verwalten; der Prüfauftrag zusätzlich Aufträge anlegen. Bearbeiten und
 * Löschen eines Bescheids (MVP-2111) aus dem Dialog seiner Einspruchsfrist.
 */
class CustomerManualDeadlineController extends Controller {
    use ResolvesCurrentOrganization;

    /** Kunden in der Auswahl ohne vorgegebenen Kunden (wie der Ablagedialog). */
    private const int CUSTOMER_LIMIT = 1000;

    /** Jahre in der Zeitraum-Vorschlagsliste. */
    private const int PERIOD_YEARS = 6;

    public function __construct(
        private readonly CustomerManualDeadlineService $deadlines,
        private readonly CustomerDeadlineProfileService $profiles,
        private readonly ClassificationResolver $classifications,
        private readonly TaxNoticeRecognizer $recognizer,
        private readonly CustomerDeadlineOverview $overview,
    ) {}

    public function createNotice(Request $request): View {
        Gate::authorize('manage', CustomerDeadline::class);
        $organization = $this->currentOrganization();
        $customer = $this->customer($organization, $request->query('customer'));
        $prefill = $customer !== null ? $this->filingPrefill($organization, $customer, $request->query('filing')) : [];
        $document = isset($prefill['document_id']) ? $this->document($organization, $prefill['document_id']) : null;
        $thisYear = Tz::today($organization)->year;
        $responsibleId = $customer !== null ? $this->profiles->current($customer, TaxAdvisoryDeadlineRuleSet::KEY)?->responsible_user_id : null;

        return view('customer-deadlines._tax_notice_dialog', [
            'customer' => $customer,
            'customers' => $customer === null ? $this->customers($organization) : new Collection,
            'productGroups' => $this->classifications->list((int) $organization->id, ClassificationDomain::ProductGroup),
            'periods' => array_map(static fn (int $offset): string => (string) ($thisYear - $offset), range(1, self::PERIOD_YEARS)),
            'prefill' => $prefill,
            'document' => $document,
            'members' => $this->members($organization),
            'responsibleId' => $responsibleId ?? $this->authUser()->id,
            'canCreateOrder' => $this->authUser()->can(Permission::DiaryCreate->value),
        ]);
    }

    public function storeNotice(StoreCustomerTaxNoticeRequest $request): RedirectResponse {
        Gate::authorize('manage', CustomerDeadline::class);
        $organization = $this->currentOrganization();
        $actor = $this->authUser();
        $customer = $this->customer($organization, $request->input('customer')) ?? abort(404);
        $code = (string) $request->input('product_group_code');
        if ($this->classifications->resolveCode((int) $organization->id, ClassificationDomain::ProductGroup, $code) === null) {
            throw ValidationException::withMessages(['product_group_code' => __('customer_deadline.error.tax_unknown')]);
        }
        $responsible = $this->member($organization, $request->input('responsible_user_id'));
        $reviewAssignee = null;
        if ($request->boolean('review_order') && $actor->can(Permission::DiaryCreate->value)) {
            // Für andere nur mit dem Recht dazu; sonst bekommt die erfassende Person den Prüfauftrag.
            $reviewAssignee = $responsible !== null && $actor->can(Permission::DiaryCreateForOthers->value) ? $responsible : $actor;
        }
        $documentId = Sqid::decode(Document::class, StringHelper::trimToNull($request->input('document')));

        $notice = $this->deadlines->recordTaxNotice(
            customer: $customer,
            productGroupCode: $code,
            period: PeriodKey::parse((string) $request->input('period_key')),
            issuedOn: CarbonImmutable::parse((string) $request->input('issued_on'))->startOfDay(),
            postedOn: CarbonImmutable::parse((string) $request->input('posted_on'))->startOfDay(),
            note: StringHelper::trimToNull($request->input('note')),
            responsible: $responsible,
            reviewAssignee: $reviewAssignee,
            actor: $actor,
            documentId: $documentId !== null ? $this->document($organization, $documentId)?->id : null,
        );

        return back()->with('success', __('customer_deadline.flash.notice_recorded', ['explanation' => $this->deadlines->explain($this->deadlines->objection($notice))]));
    }

    public function editNotice(CustomerTaxNotice $customerTaxNotice): View {
        $notice = $this->authorizeNotice($customerTaxNotice);
        $organization = $this->currentOrganization();
        $notice->loadMissing(['customer:id,name', 'deadline']);
        $thisYear = Tz::today($organization)->year;

        return view('customer-deadlines._tax_notice_edit_dialog', [
            'notice' => $notice,
            'deadline' => $notice->deadline,
            'productGroups' => $this->classifications->list((int) $organization->id, ClassificationDomain::ProductGroup),
            'periods' => array_map(static fn (int $offset): string => (string) ($thisYear - $offset), range(1, self::PERIOD_YEARS)),
            'explanation' => $this->deadlines->explain($this->deadlines->objection($notice)),
        ]);
    }

    public function updateNotice(UpdateCustomerTaxNoticeRequest $request, CustomerTaxNotice $customerTaxNotice): RedirectResponse {
        $notice = $this->authorizeNotice($customerTaxNotice);
        $organization = $this->currentOrganization();
        $code = (string) $request->input('product_group_code');
        // Eine inzwischen entfernte Steuerart darf der Bescheid behalten.
        if ($code !== $notice->product_group_code && $this->classifications->resolveCode((int) $organization->id, ClassificationDomain::ProductGroup, $code) === null) {
            throw ValidationException::withMessages(['product_group_code' => __('customer_deadline.error.tax_unknown')]);
        }

        $notice = $this->deadlines->updateTaxNotice(
            notice: $notice,
            productGroupCode: $code,
            period: PeriodKey::parse((string) $request->input('period_key')),
            issuedOn: CarbonImmutable::parse((string) $request->input('issued_on'))->startOfDay(),
            postedOn: CarbonImmutable::parse((string) $request->input('posted_on'))->startOfDay(),
            note: StringHelper::trimToNull($request->input('note')),
            actor: $this->authUser(),
        );
        $objection = $this->deadlines->objection($notice);
        $explanation = $this->deadlines->explain($objection);
        $deadline = $notice->deadline()->first();

        // Verlängert, erledigt oder entfallen: der geltende Termin bleibt und wird genannt.
        return back()->with('success', $deadline instanceof CustomerDeadline && $deadline->due_on->toDateString() !== $objection->dueOn->toDateString()
            ? __('customer_deadline.flash.notice_updated_kept', ['explanation' => $explanation, 'date' => CarbonFmt::fdate($deadline->due_on), 'status' => $deadline->status->label()])
            : __('customer_deadline.flash.notice_updated', ['explanation' => $explanation]));
    }

    public function deleteNotice(CustomerTaxNotice $customerTaxNotice): View {
        $notice = $this->authorizeNotice($customerTaxNotice);
        $notice->loadMissing(['customer:id,name', 'deadline']);
        $order = $notice->diary_entry_id !== null
            ? DiaryEntry::query()->where('organization_id', $notice->organization_id)->whereKey($notice->diary_entry_id)->open()->first()
            : null;

        return view('customer-deadlines._tax_notice_delete_dialog', [
            'notice' => $notice,
            'deadline' => $notice->deadline,
            'reviewOrder' => $order,
            'taxLabel' => $this->overview->taxLabel($this->currentOrganization(), $notice->product_group_code),
        ]);
    }

    public function destroyNotice(Request $request, CustomerTaxNotice $customerTaxNotice): RedirectResponse {
        $notice = $this->authorizeNotice($customerTaxNotice);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        $this->deadlines->deleteTaxNotice($notice, trim((string) $data['reason']), $this->authUser());

        return back()->with('success', __('customer_deadline.flash.notice_deleted'));
    }

    public function createCustom(Request $request): View {
        Gate::authorize('manage', CustomerDeadline::class);
        $organization = $this->currentOrganization();
        $customer = $this->customer($organization, $request->query('customer'));

        return view('customer-deadlines._custom_dialog', [
            'customer' => $customer,
            'customers' => $customer === null ? $this->customers($organization) : new Collection,
            'members' => $this->members($organization),
            'responsibleId' => $this->authUser()->id,
        ]);
    }

    public function storeCustom(StoreCustomCustomerDeadlineRequest $request): RedirectResponse {
        Gate::authorize('manage', CustomerDeadline::class);
        $organization = $this->currentOrganization();
        $customer = $this->customer($organization, $request->input('customer')) ?? abort(404);
        $leadDays = $request->input('lead_days');

        $this->deadlines->createCustom(
            customer: $customer,
            title: (string) StringHelper::trimToNull($request->input('title')),
            dueOn: CarbonImmutable::parse((string) $request->input('due_on'))->startOfDay(),
            leadDays: $leadDays !== null ? (int) $leadDays : null,
            responsible: $this->member($organization, $request->input('responsible_user_id')),
            note: StringHelper::trimToNull($request->input('note')),
            actor: $this->authUser(),
        );

        return back()->with('success', __('customer_deadline.flash.custom_created'));
    }

    /** Bescheid der Organisation an einem Kunden, den die Person sieht; Recht Kundenfristen verwalten. */
    private function authorizeNotice(CustomerTaxNotice $notice): CustomerTaxNotice {
        Gate::authorize('manage', CustomerDeadline::class);
        $this->assertSameOrganization($notice);
        $customer = $notice->customer;
        abort_unless($customer instanceof Customer && Gate::allows('view', $customer), 404);

        return $notice;
    }

    /** Kunde aus der Sqid; fremd oder ohne Leserecht 404, leer null. */
    private function customer(Organization $organization, mixed $sqid): ?Customer {
        $value = is_string($sqid) ? StringHelper::trimToNull($sqid) : null;
        if ($value === null) {
            return null;
        }
        $customer = Customer::query()->where('organization_id', $organization->id)->find(Sqid::decode(Customer::class, $value) ?? 0);
        abort_unless($customer instanceof Customer && Gate::allows('view', $customer), 404);

        return $customer;
    }

    /** @return Collection<int, Customer> */
    private function customers(Organization $organization): Collection {
        return Customer::query()->where('organization_id', $organization->id)
            ->orderBy('name')
            ->limit(self::CUSTOMER_LIMIT)
            ->get(['id', 'organization_id', 'name', 'number'])
            ->filter(static fn (Customer $customer): bool => Gate::allows('view', $customer))
            ->values();
    }

    /** @return Collection<int, User> */
    private function members(Organization $organization): Collection {
        return User::query()->where('organization_id', $organization->id)->whereNull('deactivated_at')->orderBy('name')->get(['id', 'name']);
    }

    private function member(Organization $organization, mixed $id): ?User {
        return is_numeric($id) ? User::query()->where('organization_id', $organization->id)->whereNull('deactivated_at')->find((int) $id) : null;
    }

    /** Dokument der Organisation, das die Person sehen darf. */
    private function document(Organization $organization, int $id): ?Document {
        $document = Document::query()->where('organization_id', $organization->id)->find($id);

        return $document instanceof Document && Gate::allows('view', $document) ? $document : null;
    }

    /**
     * Vorbelegung aus einer Ablage desselben Kunden, die die Person sehen darf.
     *
     * @return array{product_group_code?: string, period_key?: string|null, document_id?: int}
     */
    private function filingPrefill(Organization $organization, Customer $customer, mixed $sqid): array {
        $id = is_string($sqid) ? Sqid::decode(MailFiling::class, $sqid) : null;
        $filing = $id !== null ? MailFiling::query()->where('organization_id', $organization->id)->find($id) : null;
        if (! $filing instanceof MailFiling || (int) $filing->customer_id !== (int) $customer->id || ! Gate::allows('view', $filing)) {
            return [];
        }

        return $this->recognizer->forFilings($organization, [$filing])[(int) $filing->id] ?? [];
    }
}
