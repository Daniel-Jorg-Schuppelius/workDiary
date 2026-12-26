<?php
/*
 * Created on   : Tue Aug 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : LeadController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Sales;

use App\Enums\Sales\{LeadSource, LeadStatus};
use App\Enums\User\Permission;
use App\Http\Controllers\Concerns\{ResolvesCurrentOrganization, SavesCustomFields, WritesContactDetails};
use App\Http\Controllers\Controller;
use App\Http\Requests\Concerns\{ContactNameFields, ContactSatelliteFields};
use App\Models\Classification\Tag;
use App\Models\Customer\Customer;
use App\Models\Platform\User;
use App\Models\Sales\Lead;
use App\Services\Sales\LeadService;
use App\Services\Sales\WebInquiry\WebInquiryLeads;
use App\Support\{ErrorText, SqidEncoder, TagInput};
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{Auth, Gate};
use Illuminate\View\View;
use RuntimeException;

/**
 * Lead-Pipeline (Feature 091, MVP-654–656): Interessenten vor dem
 * Kundenstatus — erfassen, qualifizieren, konvertieren.
 *
 * Rechte: bewusst die Kunden-Permissions (customer.*) statt eines eigenen
 * Satzes — wer den Kundenstamm pflegen darf, pflegt auch die Vorstufe; ein
 * eigener Rechtesatz suggerierte eine Delegierbarkeit, die es fachlich nicht
 * gibt. Modul-Gate: module.vertrieb (config/plans.php).
 */
class LeadController extends Controller {
    use ContactNameFields;
    use ContactSatelliteFields;
    use ResolvesCurrentOrganization;
    use SavesCustomFields;
    use WritesContactDetails;

    public function __construct(private readonly LeadService $service) {}

    public function index(Request $request): View {
        Gate::authorize(Permission::CustomerViewAny->value);

        $filters = [
            'status' => (string) $request->query('status', ''),
            'source' => (string) $request->query('source', ''),
            'q' => (string) $request->query('q', ''),
        ];

        $query = Lead::query()->with(['responsible:id,name', 'customer:id,name']);
        if (LeadStatus::tryFrom($filters['status']) !== null) {
            $query->where('status', $filters['status']);
        }
        if (LeadSource::tryFrom($filters['source']) !== null) {
            $query->where('source', $filters['source']);
        }
        if (trim($filters['q']) !== '') {
            $term = trim($filters['q']);
            $query->where(function ($q) use ($term): void {
                $q->orWhereLikeEscaped('company', $term)
                    ->orWhereLikeEscaped('contact_name', $term)
                    ->orWhereLikeEscaped('email', $term);
            });
        }

        $leads = $query->orderByDesc('id')->paginate(25)->withQueryString();

        return view('leads.index', [
            'leads' => $leads,
            'customColumns' => app(\App\Services\Fields\CustomFieldService::class)->listColumnsFor($leads->getCollection(), Lead::class, (int) Auth::user()?->organization_id),
            'filters' => $filters,
            'counts' => Lead::query()->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status'),
            'canManage' => Gate::allows(Permission::CustomerCreate->value),
        ]);
    }

    public function show(Lead $lead, WebInquiryLeads $inquiries): View {
        Gate::authorize(Permission::CustomerView->value);
        $this->assertSameOrganization($lead);

        return view('leads.show', [
            'lead' => $lead->load(['responsible:id,name', 'customer:id,name,slug', 'tags', 'team:id,name', 'webInquiryForm:id,name']),
            'attachments' => $lead->attachments()->get(),
            'quotes' => $lead->quotes()->orderByDesc('id')->get(['id', 'organization_id', 'customer_id', 'number', 'status', 'total', 'created_at', 'decided_at']),
            'history' => $this->service->history($lead),
            'canManage' => Gate::allows(Permission::CustomerUpdate->value),
            // Kandidaten NUR im offenen Zustand - nach der Konvertierung gibt
            // es nichts mehr zu warnen.
            'duplicates' => $lead->status->isFinal() ? collect() : $this->service->duplicateCandidates($lead),
            // Phase 206: Website-Anfrage (Feature 219) — weitere Leads mit derselben Adresse
            'inquiryDuplicates' => $lead->isWebInquiry() && ! $lead->status->isFinal() ? $inquiries->duplicateLeads($lead) : collect(),
        ]);
    }

    public function create(): View {
        Gate::authorize(Permission::CustomerCreate->value);

        return view('leads._form_dialog', ['lead' => null, 'users' => $this->assignableUsers(), 'allTags' => Tag::query()->orderBy('name')->get()]);
    }

    public function store(Request $request): RedirectResponse {
        Gate::authorize(Permission::CustomerCreate->value);

        $data = $this->validated($request);
        $custom = $this->validatedCustomFields($request, Lead::class);
        [$tagIds, $newTags] = [TagInput::ids($data['tag_ids'] ?? []), TagInput::names($data['new_tags'] ?? '')];
        unset($data['tag_ids'], $data['new_tags']);
        $data['organization_id'] = $this->currentOrganizationId();
        $data['created_by'] = Auth::id();
        $data['last_contact_at'] = now();
        $contact = $this->pullContactDetails($data);

        $lead = Lead::query()->create($data);
        $this->writeContactDetails($lead, $contact);
        $lead->syncTagsFromInput($tagIds, $newTags);
        $lead->syncCustomFields($custom);
        $lead->audit('lead.created', ['source' => $lead->source->value]);

        return redirect()->route('leads.show', $lead)->with('success', __('Lead angelegt.'));
    }

    public function edit(Lead $lead): View {
        Gate::authorize(Permission::CustomerUpdate->value);
        $this->assertSameOrganization($lead);

        return view('leads._form_dialog', ['lead' => $lead, 'users' => $this->assignableUsers(), 'allTags' => Tag::query()->orderBy('name')->get()]);
    }

    public function update(Request $request, Lead $lead): RedirectResponse {
        Gate::authorize(Permission::CustomerUpdate->value);
        $this->assertSameOrganization($lead);
        abort_if($lead->anonymized_at !== null, 422);

        $data = $this->validated($request);
        $custom = $this->validatedCustomFields($request, Lead::class);
        [$tagIds, $newTags] = [TagInput::ids($data['tag_ids'] ?? []), TagInput::names($data['new_tags'] ?? '')];
        unset($data['tag_ids'], $data['new_tags']);
        $contact = $this->pullContactDetails($data);
        $lead->update($data);
        // Inhaltliche Bearbeitung zählt als Kontakt (MVP-1612), ein Wechsel nur der Zuständigkeit nicht.
        if (array_diff(array_keys($lead->getChanges()), ['responsible_user_id', 'updated_at']) !== []) {
            $lead->touchContact();
        }
        $this->writeContactDetails($lead, $contact);
        $lead->syncTagsFromInput($tagIds, $newTags);
        $lead->syncCustomFields($custom);

        return redirect()->route('leads.show', $lead)->with('success', __('Lead aktualisiert.'));
    }

    /** Statuswechsel entlang der Pipeline (inkl. Verwerfen mit Grund). */
    public function transition(Request $request, Lead $lead): RedirectResponse {
        Gate::authorize(Permission::CustomerUpdate->value);
        $this->assertSameOrganization($lead);

        $data = $request->validate([
            'status' => ['required', 'string'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $to = LeadStatus::tryFrom((string) $data['status']);
        abort_if($to === null, 422);

        try {
            $this->service->transition($lead, $to, $data['reason'] ?? null);
        } catch (RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }

        return back()->with('success', __('Lead ist jetzt: :status', ['status' => $to->label()]));
    }

    /**
     * Konvertierung: verbindet mit einem Bestandskunden ODER legt neu an.
     * Die Dublettenkandidaten standen vorher auf der Akte — wer hier ankommt,
     * hat sie gesehen.
     */
    public function convert(Request $request, Lead $lead, SqidEncoder $sqids): RedirectResponse {
        Gate::authorize(Permission::CustomerCreate->value);
        $this->assertSameOrganization($lead);

        $existing = null;
        $customerSqid = (string) $request->input('customer', '');
        if ($customerSqid !== '') {
            $customerId = $sqids->decode(Customer::class, $customerSqid);
            abort_if($customerId === null, 422);
            $existing = Customer::query()->findOrFail($customerId);
        }

        try {
            $customer = $this->service->convert($lead, $this->authUser(), $existing);
        } catch (RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }

        $redirect = redirect()->route('customers.show', $customer)
            ->with('success', $existing !== null
                ? __('Lead mit Bestandskunde :name verbunden.', ['name' => $customer->name])
                : __('Lead konvertiert — Kunde :name angelegt.', ['name' => $customer->name]));
        // Hinweise der Übernahme aus der Aufnahmeakte (Feature 200), etwa unvollständige Fristmerkmale.
        $notices = $this->service->conversionNotices();

        return $notices === [] ? $redirect : $redirect->with('warning', implode(' ', $notices));
    }

    /**
     * Angebot aus dem Lead (MVP-1295): ein noch offener Lead wird erst Kunde,
     * dann öffnet der Angebotsdialog mit Kunde und Lead vorbelegt.
     */
    public function startQuote(Lead $lead): RedirectResponse {
        Gate::authorize(Permission::CustomerCreate->value);
        Gate::authorize('create', \App\Models\Sales\Quote::class);
        $this->assertSameOrganization($lead);

        try {
            $customer = $lead->customer ?? $this->service->convert($lead, $this->authUser());
        } catch (RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }

        return redirect()->route('leads.show', $lead)
            ->with('open_dialog', route('quotes.create', ['customer_id' => $customer->sqid, 'lead' => $lead->sqid]));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array {
        $data = $request->validate($this->addressRules() + $this->contactNameRules() + [
            'company' => ['nullable', 'string', 'max:160'],
            'contact_name' => ['nullable', 'string', 'max:160'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:64'],
            'source' => ['required', 'string'],
            'interest' => ['nullable', 'string', 'max:5000'],
            'responsible_user' => ['nullable', 'string'],
            'tag_ids' => ['nullable', 'array'],
            'tag_ids.*' => ['string', 'max:64'],
            'new_tags' => ['nullable', 'string', 'max:500'],
        ]);
        abort_if(LeadSource::tryFrom((string) $data['source']) === null, 422);
        // Ohne Firma UND ohne Ansprechpartner gibt es keine Akte.
        abort_if(blank($data['company'] ?? null) && blank($data['contact_name'] ?? null)
            && blank($data['contact_first_name'] ?? null) && blank($data['contact_last_name'] ?? null), 422);

        $responsible = null;
        if (filled($data['responsible_user'] ?? null)) {
            $responsible = app(SqidEncoder::class)->decode(User::class, (string) $data['responsible_user']);
            abort_if($responsible === null || ! User::query()->whereKey($responsible)->where('organization_id', $this->currentOrganizationId())->exists(), 422);
        }

        unset($data['responsible_user']);
        $data['responsible_user_id'] = $responsible;

        return $data;
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, User> */
    private function assignableUsers(): \Illuminate\Database\Eloquent\Collection {
        return User::query()->where('organization_id', $this->currentOrganizationId())->orderBy('name')->get(['id', 'name']);
    }
}
