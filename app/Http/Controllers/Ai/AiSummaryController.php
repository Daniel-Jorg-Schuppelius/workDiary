<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AiSummaryController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Ai;

use App\Enums\User\Permission;
use App\Http\Controllers\Ai\Concerns\ReadsInstructionChoice;
use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Models\Customer\Customer;
use App\Models\Diary\DiaryEntry;
use App\Models\Document\Document;
use App\Services\Ai\Exceptions\AiException;
use App\Services\Ai\Suggestions\{DocumentSummaryService, SinceVisitSummaryService};
use App\Services\UI\RichText\PlainTextParagraphs;
use Illuminate\Http\{JsonResponse, RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;

/**
 * Kurzfassungen auf Klick (Feature 025, MVP-2076): je DMS-Dokument
 * (gespeichert, Leserecht des Dokuments) und für „Neu seit letztem Öffnen“
 * an Kunde und Auftrag (nur als Antwort, nichts gespeichert). `ai_instruction`
 * wählt eine freigegebene Anweisung, sonst gilt der Standard.
 */
class AiSummaryController extends Controller {
    use ReadsInstructionChoice;
    use ResolvesCurrentOrganization;

    public function __construct(
        private readonly DocumentSummaryService $documents,
        private readonly SinceVisitSummaryService $sinceVisit,
    ) {}

    public function document(Request $request, Document $document): RedirectResponse {
        $this->assertSameOrganization($document);
        Gate::authorize('view', $document);
        $this->authorizeAiUse();

        try {
            $this->documents->summarize($document, $this->authUser(), $this->instructionChoice($request));
        } catch (AiException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('ai_instructions.summary.flash.created'));
    }

    public function customer(Request $request, Customer $customer): JsonResponse {
        return $this->summarizeSinceVisit($request, $customer);
    }

    public function order(Request $request, DiaryEntry $diary): JsonResponse {
        return $this->summarizeSinceVisit($request, $diary);
    }

    private function summarizeSinceVisit(Request $request, Customer|DiaryEntry $subject): JsonResponse {
        $this->assertSameOrganization($subject);
        abort_if($this->authUser()->isCustomer(), 403);
        Gate::authorize('view', $subject);
        $this->authorizeAiUse();
        $choice = $request->validate(['news_since' => ['nullable', 'string', 'max:8']])['news_since'] ?? null;

        try {
            $result = $this->sinceVisit->summarize($subject, $this->authUser(), $choice, $this->instructionChoice($request));
        } catch (AiException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['text' => $result->text, 'html' => PlainTextParagraphs::toHtml($result->text), 'instruction' => $result->instructionLabel !== null ? __('ai_instructions.used', ['label' => $result->instructionLabel]) : null]);
    }

    private function authorizeAiUse(): void {
        abort_unless(Gate::allows(Permission::AiUse->value), 403);
    }
}
