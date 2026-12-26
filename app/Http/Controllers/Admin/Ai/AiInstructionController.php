<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AiInstructionController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Ai;

use App\Enums\Ai\AiInstructionCapability;
use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Models\Ai\{AiInstruction, AiInstructionVersion};
use App\Services\Ai\Exceptions\AiException;
use App\Services\Ai\Instructions\AiInstructionLibrary;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Anweisungsbibliothek in der KI-Verwaltung (Feature 025, MVP-2076):
 * Anweisungen anlegen, Entwürfe bearbeiten, Fassungen ansehen, freigeben,
 * verwerfen und zurückziehen. Regeln (Vier-Augen, ein Standard je
 * Fähigkeit) setzt die Bibliothek durch, nicht der Controller.
 */
class AiInstructionController extends Controller {
    use ResolvesCurrentOrganization;

    public function __construct(private readonly AiInstructionLibrary $library) {}

    public function index(): View {
        Gate::authorize('viewAny', AiInstruction::class);

        $instructions = AiInstruction::query()
            ->with(['approvedVersion.approver:id,name', 'draftVersion.author:id,name', 'draftVersion.editor:id,name'])
            ->orderBy('capability')
            ->orderByDesc('is_default')
            ->orderBy('purpose')
            ->get();

        return view('admin.ai.instructions', [
            'instructions' => $instructions,
            'canManage' => Gate::allows('create', AiInstruction::class),
            'canApprove' => Gate::allows('approve', AiInstruction::class),
            'viewer' => $this->authUser(),
        ]);
    }

    public function create(): View {
        Gate::authorize('create', AiInstruction::class);

        return view('admin.ai._instruction_dialog', ['instruction' => new AiInstruction(), 'body' => '']);
    }

    public function store(Request $request): RedirectResponse {
        Gate::authorize('create', AiInstruction::class);
        $data = $request->validate([
            'capability' => ['required', Rule::enum(AiInstructionCapability::class)],
            ...$this->textRules(),
        ]);

        $this->library->create(
            $this->currentOrganization(),
            $this->authUser(),
            AiInstructionCapability::from((string) $data['capability']),
            (string) $data['purpose'],
            (string) $data['body'],
        );

        return redirect()->route('admin.ai.instructions')->with('success', __('ai_instructions.flash.saved'));
    }

    /** Bearbeiten wirkt auf den offenen Entwurf; ohne Entwurf beginnt eine neue Fassung mit dem freigegebenen Text. */
    public function edit(AiInstruction $aiInstruction): View {
        Gate::authorize('update', $aiInstruction);
        $aiInstruction->loadMissing(['draftVersion', 'approvedVersion']);

        return view('admin.ai._instruction_dialog', [
            'instruction' => $aiInstruction,
            'body' => (string) ($aiInstruction->draftVersion->body ?? $aiInstruction->approvedVersion->body ?? ''),
        ]);
    }

    public function update(Request $request, AiInstruction $aiInstruction): RedirectResponse {
        Gate::authorize('update', $aiInstruction);
        $data = $request->validate($this->textRules());

        $this->library->saveDraft($aiInstruction, $this->authUser(), (string) $data['purpose'], (string) $data['body']);

        return redirect()->route('admin.ai.instructions')->with('success', __('ai_instructions.flash.draft_saved'));
    }

    public function versions(AiInstruction $aiInstruction): View {
        Gate::authorize('view', $aiInstruction);
        $aiInstruction->load(['versions.author:id,name', 'versions.editor:id,name', 'versions.approver:id,name', 'versions.withdrawer:id,name']);

        return view('admin.ai._instruction_versions', ['instruction' => $aiInstruction]);
    }

    public function approve(AiInstructionVersion $aiInstructionVersion): RedirectResponse {
        Gate::authorize('approve', AiInstruction::class);

        return $this->guarded(fn () => $this->library->approve($aiInstructionVersion, $this->authUser()), 'ai_instructions.flash.approved');
    }

    public function discard(AiInstructionVersion $aiInstructionVersion): RedirectResponse {
        $instruction = AiInstruction::query()->findOrFail($aiInstructionVersion->ai_instruction_id);
        Gate::authorize('withdraw', $instruction);

        return $this->guarded(fn () => $this->library->discardDraft($aiInstructionVersion, $this->authUser()), 'ai_instructions.flash.discarded');
    }

    public function withdraw(AiInstruction $aiInstruction): RedirectResponse {
        Gate::authorize('withdraw', $aiInstruction);

        return $this->guarded(fn () => $this->library->withdraw($aiInstruction, $this->authUser()), 'ai_instructions.flash.withdrawn');
    }

    public function makeDefault(AiInstruction $aiInstruction): RedirectResponse {
        Gate::authorize('withdraw', $aiInstruction);

        return $this->guarded(fn () => $this->library->makeDefault($aiInstruction), 'ai_instructions.flash.default_set');
    }

    /** @return array<string, list<string>> */
    private function textRules(): array {
        return [
            'purpose' => ['required', 'string', 'max:' . AiInstructionLibrary::PURPOSE_MAX],
            'body' => ['required', 'string', 'max:' . AiInstructionLibrary::BODY_MAX],
        ];
    }

    private function guarded(callable $action, string $success): RedirectResponse {
        try {
            $action();
        } catch (AiException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __($success));
    }
}
