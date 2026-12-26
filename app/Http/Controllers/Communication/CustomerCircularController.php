<?php
/*
 * Created on   : Thu Aug 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CustomerCircularController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Communication;

use App\Enums\Communication\CustomerCircularRecipientStatus;
use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Models\Communication\{CircularList, CustomerCircular};
use App\Models\Customer\Customer;
use App\Rules\CleanableRichText;
use App\Services\Communication\CustomerCircularService;
use App\Services\Contacts\ContactAreas;
use App\Services\Stammdaten\ContactPersons;
use App\Support\{ErrorText, Sqid};
use CommonToolkit\Helper\Data\HTML\{HTMLSanitizer, HTMLSanitizerPolicy};
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\{Rule, ValidationException};
use Illuminate\View\View;
use RuntimeException;

/**
 * Kundenrundschreiben (Feature 119, MVP-608).
 *
 * Die Empfängerzahl wird VOR dem Versand angezeigt — eine Mail an alle Kunden
 * ist kein Vorgang, den man versehentlich auslösen können soll.
 */
class CustomerCircularController extends Controller {
    use ResolvesCurrentOrganization;

    public function __construct(private readonly CustomerCircularService $circulars) {}

    public function index(ContactAreas $areas): View {
        Gate::authorize('viewAny', Customer::class);

        return view('circulars.index', [
            // Vorlagen (MVP-1285) stehen getrennt; versendet wird nur, was keine Vorlage ist.
            'templates' => CustomerCircular::query()->where('is_template', true)->orderBy('subject')->get(['id', 'subject']),
            // Benannte Verteiler (MVP-2068) mit der heutigen Empfängerzahl.
            'lists' => CircularList::query()->orderBy('name')->get()
                ->map(fn (CircularList $list): array => ['list' => $list, 'count' => $this->circulars->audienceQuery($list->audienceFilters())->count()]),
            'areaLabels' => $areas->labels($this->currentOrganization()->id),
            'circulars' => CustomerCircular::query()
                ->where('is_template', false)
                ->withCount([
                    'recipients',
                    'recipients as sent_count' => fn ($q) => $q->where('status', CustomerCircularRecipientStatus::Sent),
                    'recipients as skipped_count' => fn ($q) => $q->where('status', '!=', CustomerCircularRecipientStatus::Sent),
                ])
                ->orderByDesc('id')
                ->paginate(25),
        ]);
    }

    public function form(Request $request, ContactAreas $areas, ?CustomerCircular $circular = null): View {
        Gate::authorize('create', Customer::class);
        $templateId = \App\Support\Sqid::decode(CustomerCircular::class, $request->string('template')->toString());

        return view('circulars._form_dialog', [
            'circular' => $circular,
            'template' => $templateId !== null ? CustomerCircular::query()->where('is_template', true)->find($templateId) : null,
            'lists' => CircularList::query()->orderBy('name')->get(['id', 'name']),
            'areas' => $areas->active($this->currentOrganization()->id),
        ]);
    }

    public function store(Request $request): RedirectResponse {
        Gate::authorize('create', Customer::class);
        $data = $this->validated($request);

        $list = $this->listFrom($data);

        $circular = CustomerCircular::query()->create([
            'organization_id' => $this->currentOrganization()->id,
            'subject' => $data['subject'],
            'body' => $data['body'],
            'body_html' => $data['body_html'],
            'is_mandatory' => (bool) ($data['is_mandatory'] ?? false),
            'portal_notice' => (bool) ($data['portal_notice'] ?? false),
            // Der Verteiler wird übernommen, nicht verwiesen: eine spätere Änderung ändert keinen Entwurf.
            'filters' => $list?->audienceFilters() ?? $this->filtersFrom($data),
            'circular_list_id' => $list?->id,
            'created_by' => $request->user()?->id,
        ]);
        // Anhänge der Vorlage gehen mit, ein neuer Anhang kommt dazu (MVP-1285).
        $templateId = \App\Support\Sqid::decode(CustomerCircular::class, (string) ($data['template'] ?? ''));
        $template = $templateId !== null ? CustomerCircular::query()->where('is_template', true)->find($templateId) : null;
        if ($template !== null) {
            $this->circulars->copyAttachments($template, $circular, $request->user());
        }
        if ($request->file('attachment') instanceof \Illuminate\Http\UploadedFile) {
            app(\App\Services\Attachments\FileAttacher::class)->store($circular, $request->file('attachment'), (int) $request->user()?->id, ['organization_id' => $circular->organization_id]);
        }

        return redirect()->route('circulars.show', $circular)->with('status', __('circular.created'));
    }

    /** Als Vorlage speichern (MVP-1285): Kopie mit Inhalt, Filtern und Anhängen, nie versendbar. */
    public function saveTemplate(Request $request, CustomerCircular $circular): RedirectResponse {
        Gate::authorize('create', Customer::class);
        $template = $this->circulars->asTemplate($circular, $request->user());

        return redirect()->route('circulars.show', $template)->with('status', __('circular.template.saved'));
    }

    /** Vorschau: Empfängerkreis mit Zahl — vor dem Versand, nicht danach. */
    public function show(CustomerCircular $circular, ContactAreas $areas): View {
        Gate::authorize('viewAny', Customer::class);

        $area = CustomerCircularService::area($circular);
        $audience = $circular->isDraft()
            ? $this->circulars->audience((array) ($circular->filters ?? []), (bool) $circular->is_mandatory)
            : collect();

        return view('circulars.show', [
            'circular' => $circular->load(['recipients.customer', 'approvedBy', 'circularList']),
            'approvalRequired' => $this->circulars->approvalRequired(),
            'audience' => $audience,
            // Empfänger je Kunde, wie der Versand ihn wählt (Feature 217).
            'recipients' => $audience->mapWithKeys(static fn (Customer $customer): array => [$customer->id => ContactPersons::recipientFor($customer, $area)]),
            'areaLabel' => $area !== null ? ($areas->labels($circular->organization_id)[$area] ?? $area) : null,
        ]);
    }

    /** Freigabe durch eine zweite Person (Feature 119). */
    public function approve(Request $request, CustomerCircular $circular): RedirectResponse {
        Gate::authorize('create', Customer::class);
        $actor = $request->user();
        abort_if($actor === null, 403);

        try {
            $this->circulars->approve($circular, $actor);
        } catch (RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }

        return back()->with('status', __('circular.approved'));
    }

    public function send(Request $request, CustomerCircular $circular): RedirectResponse {
        Gate::authorize('create', Customer::class);
        $actor = $request->user();
        abort_if($actor === null, 403);

        try {
            $this->circulars->send($circular, $actor);
        } catch (RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }

        return back()->with('status', __('circular.sent'));
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function filtersFrom(array $data): array {
        return array_filter([
            'search' => $data['search'] ?? null,
            'city' => $data['city'] ?? null,
            'zip_prefix' => $data['zip_prefix'] ?? null,
            'with_active_projects' => ! empty($data['with_active_projects']),
            'area' => $data['area'] ?? null,
        ], static fn ($value): bool => $value !== null && $value !== '' && $value !== false);
    }

    /** @param array<string, mixed> $data */
    private function listFrom(array $data): ?CircularList {
        $id = Sqid::decode(CircularList::class, (string) ($data['circular_list'] ?? ''));

        return $id !== null ? CircularList::query()->find($id) : null;
    }

    /**
     * Text als formatiertes HTML (Editor) oder als reiner Text (bisherige
     * Eingabe). Das HTML wird bereinigt gespeichert, der Textteil daraus
     * abgeleitet.
     *
     * @return array<string, mixed>
     */
    private function validated(Request $request): array {
        $organizationId = $this->currentOrganization()->id;
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:191'],
            'body_html' => ['nullable', 'string', 'max:100000', new CleanableRichText],
            'body' => ['nullable', 'required_without:body_html', 'string', 'max:20000'],
            'is_mandatory' => ['nullable', 'boolean'],
            'portal_notice' => ['nullable', 'boolean'],
            'search' => ['nullable', 'string', 'max:191'],
            'city' => ['nullable', 'string', 'max:191'],
            'zip_prefix' => ['nullable', 'string', 'max:10'],
            'with_active_projects' => ['nullable', 'boolean'],
            'circular_list' => ['nullable', 'string', 'max:64', function (string $attribute, mixed $value, \Closure $fail): void {
                $id = Sqid::decode(CircularList::class, (string) $value);
                if ($id === null || ! CircularList::query()->whereKey($id)->exists()) {
                    $fail(__('validation.exists', ['attribute' => __('circular.list.field')]));
                }
            }],
            'area' => ['nullable', 'string', 'max:64', Rule::in(app(ContactAreas::class)->active($organizationId)->pluck('key')->all())],
            'template' => ['nullable', 'string', 'max:64'],
            'attachment' => array_merge(['nullable'], \App\Services\Attachments\FileAttacher::rule()),
        ]);

        $html = null;
        if (filled($data['body_html'] ?? null)) {
            $html = StringHelper::trimToNull((new HTMLSanitizer(HTMLSanitizerPolicy::richText()))->clean((string) $data['body_html']));
        }
        $text = $html !== null ? StringHelper::htmlToText($html, linkTargets: true, blankLineBetweenParagraphs: true) : trim((string) ($data['body'] ?? ''));
        if ($text === '') {
            throw ValidationException::withMessages(['body_html' => __('validation.required', ['attribute' => __('circular.field.body')])]);
        }
        if (mb_strlen($text) > 20000) {
            throw ValidationException::withMessages(['body_html' => __('validation.max.string', ['attribute' => __('circular.field.body'), 'max' => 20000])]);
        }

        return ['body' => $text, 'body_html' => $html] + $data;
    }
}
