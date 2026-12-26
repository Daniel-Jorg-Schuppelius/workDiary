<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WebInquiryFormController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Sales;

use App\Enums\Invoicing\{TextBlockDocument, TextBlockSlot};
use App\Enums\User\Permission;
use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Http\Requests\Sales\SaveWebInquiryFormRequest;
use App\Models\Platform\Team;
use App\Models\Sales\WebInquiryForm;
use App\Services\Invoicing\TextBlocks\TextBlockCatalog;
use App\Services\Sales\WebInquiry\WebInquiryForms;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Anfrageformulare der Website verwalten (Feature 219, MVP-2074). */
final class WebInquiryFormController extends Controller {
    use ResolvesCurrentOrganization;

    public function __construct(
        private readonly WebInquiryForms $forms,
        private readonly TextBlockCatalog $catalog,
    ) {}

    public function index(): View {
        Gate::authorize(Permission::LeadsWebformManage->value);

        return view('leads.web-forms.index', [
            'forms' => WebInquiryForm::query()->with('team:id,name')->withCount('leads')->orderBy('name')->paginate(25)->withQueryString(),
        ]);
    }

    public function create(): View {
        Gate::authorize(Permission::LeadsWebformManage->value);

        return view('leads.web-forms._form_dialog', ['form' => null, ...$this->choices()]);
    }

    public function edit(WebInquiryForm $webInquiryForm): View {
        Gate::authorize(Permission::LeadsWebformManage->value);

        return view('leads.web-forms._form_dialog', ['form' => $webInquiryForm, ...$this->choices()]);
    }

    public function store(SaveWebInquiryFormRequest $request): RedirectResponse {
        $this->forms->save($this->currentOrganization(), null, $this->validated($request), $this->authUser());

        return redirect()->toList('leads.web-forms.index')->with('success', __('web_inquiry.admin.flash.saved'));
    }

    public function update(SaveWebInquiryFormRequest $request, WebInquiryForm $webInquiryForm): RedirectResponse {
        $this->forms->save($this->currentOrganization(), $webInquiryForm, $this->validated($request), $this->authUser());

        return redirect()->toList('leads.web-forms.index')->with('success', __('web_inquiry.admin.flash.saved'));
    }

    public function destroy(WebInquiryForm $webInquiryForm): RedirectResponse {
        Gate::authorize(Permission::LeadsWebformManage->value);
        $webInquiryForm->delete();

        return redirect()->toList('leads.web-forms.index')->with('success', __('web_inquiry.admin.flash.deleted'));
    }

    /**
     * @return array{name: string, fields: array<array-key, mixed>, team_id: int|null, confirmation_text_block_id: int|null, decline_text_block_id: int|null, privacy_notice: string|null, embed_origins: string|null, is_active: bool}
     */
    private function validated(SaveWebInquiryFormRequest $request): array {
        $data = $request->validated();
        $organizationId = (int) $this->currentOrganization()->id;
        foreach (['confirmation_text_block_id' => TextBlockDocument::WebInquiryConfirmation, 'decline_text_block_id' => TextBlockDocument::WebInquiryDecline] as $key => $kind) {
            $id = $data[$key] ?? null;
            if ($id !== null && ! $this->catalog->for($organizationId, $kind, TextBlockSlot::Mail)->contains('id', (int) $id)) {
                throw ValidationException::withMessages([$key => (string) __('web_inquiry.error.block_kind')]);
            }
        }

        return [
            'name' => (string) $data['name'],
            'fields' => (array) ($data['fields'] ?? []),
            'team_id' => isset($data['team_id']) ? (int) $data['team_id'] : null,
            'confirmation_text_block_id' => isset($data['confirmation_text_block_id']) ? (int) $data['confirmation_text_block_id'] : null,
            'decline_text_block_id' => isset($data['decline_text_block_id']) ? (int) $data['decline_text_block_id'] : null,
            'privacy_notice' => isset($data['privacy_notice']) ? (string) $data['privacy_notice'] : null,
            'embed_origins' => isset($data['embed_origins']) ? (string) $data['embed_origins'] : null,
            'is_active' => $request->boolean('is_active'),
        ];
    }

    /** @return array{teams: \Illuminate\Support\Collection<int, Team>, confirmationBlocks: \Illuminate\Support\Collection<int, \App\Models\Invoicing\TextBlock>, declineBlocks: \Illuminate\Support\Collection<int, \App\Models\Invoicing\TextBlock>} */
    private function choices(): array {
        $organizationId = (int) $this->currentOrganization()->id;

        return [
            'teams' => Team::query()->orderBy('name')->get(['id', 'name']),
            'confirmationBlocks' => $this->catalog->for($organizationId, TextBlockDocument::WebInquiryConfirmation, TextBlockSlot::Mail),
            'declineBlocks' => $this->catalog->for($organizationId, TextBlockDocument::WebInquiryDecline, TextBlockSlot::Mail),
        ];
    }
}
