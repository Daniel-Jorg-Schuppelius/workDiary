<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : KnowledgeRadarController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Knowledge;

use App\Enums\Knowledge\KnowledgeSourceHitStatus;
use App\Enums\User\Permission;
use App\Http\Controllers\Controller;
use App\Models\Knowledge\{KnowledgePage, KnowledgeSourceHit, KnowledgeSourceProposal};
use App\Services\Knowledge\Radar\{KnowledgeRadarProposalService, KnowledgeRadarService};
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Treffer und Änderungsvorschläge des Wissens-Radars an einer Seite
 * (Feature 191, MVP-2078): entscheiden darf, wer die Seite prüfen darf
 * (verantwortliche Person oder `knowledge.page.manage`); übernehmen braucht
 * zusätzlich das Bearbeitungsrecht, denn es entsteht eine neue Fassung.
 */
class KnowledgeRadarController extends Controller {
    public function __construct(private readonly KnowledgeRadarProposalService $proposals) {}

    public function decide(Request $request, KnowledgeSourceHit $hit, KnowledgeRadarService $radar): RedirectResponse {
        $page = KnowledgePage::query()->findOrFail($hit->knowledge_page_id);
        Gate::authorize('review', $page);
        $data = $request->validate(['status' => ['required', Rule::enum(KnowledgeSourceHitStatus::class)]]);
        $radar->decide($hit, KnowledgeSourceHitStatus::from((string) $data['status']), $this->authUser());

        return back()->with('success', __('knowledge_pages.radar.flash.hit_decided'));
    }

    public function propose(Request $request, KnowledgePage $page): RedirectResponse {
        Gate::authorize('review', $page);
        $useAi = $request->boolean('use_ai');
        abort_if($useAi && ! Gate::allows(Permission::AiUse->value), 403);
        $this->proposals->propose($page, $this->authUser(), $useAi);

        return redirect()->to(route('knowledge.pages.show', $page) . '#radar')->with('success', __('knowledge_pages.radar.flash.proposed'));
    }

    public function accept(KnowledgeSourceProposal $proposal): RedirectResponse {
        $page = KnowledgePage::query()->findOrFail($proposal->knowledge_page_id);
        Gate::authorize('review', $page);
        Gate::authorize('update', $page);
        $page = $this->proposals->accept($proposal, $this->authUser());

        return redirect()->route('knowledge.pages.show', $page)->with('success', __('knowledge_pages.radar.flash.accepted', ['version' => $page->version]));
    }

    public function discard(KnowledgeSourceProposal $proposal): RedirectResponse {
        $page = KnowledgePage::query()->findOrFail($proposal->knowledge_page_id);
        Gate::authorize('review', $page);
        $this->proposals->discard($proposal, $this->authUser());

        return back()->with('success', __('knowledge_pages.radar.flash.discarded'));
    }
}
