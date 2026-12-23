<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : HandoverSheetController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Delegation;

use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Models\Delegation\{WorkDelegation, WorkDelegationNote};
use App\Services\Delegation\Contracts\HandoverSheetPdfRenderer;
use App\Services\Delegation\Handover\HandoverSheet;
use App\Support\Tz;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\{RedirectResponse, Request, Response};
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Übergabezettel einer Vertretung (Feature 202, MVP-2056): Seite, PDF und
 * Übergabenotiz je Vorgang. Was ein Betrachter auf dem Zettel sieht,
 * bestimmen seine eigenen Rechte am Vorgang.
 */
class HandoverSheetController extends Controller {
    use ResolvesCurrentOrganization;

    public function __construct(private readonly HandoverSheet $sheet) {}

    public function show(WorkDelegation $workDelegation): View {
        $this->assertSameOrganization($workDelegation);
        Gate::authorize('viewSheet', $workDelegation);
        $workDelegation->loadMissing(['represented:id,name', 'deputy:id,name']);
        $scope = $this->sheet->scope($workDelegation, $this->authUser());

        return view('delegations.sheet.show', [
            'delegation' => $workDelegation,
            'scope' => $scope,
            'sections' => $this->sheet->sections($scope),
            'notes' => $this->sheet->notes($workDelegation),
            'canWriteNotes' => Gate::allows('writeHandoverNote', $workDelegation),
            'today' => Tz::today($scope->organization),
        ]);
    }

    public function pdf(WorkDelegation $workDelegation, HandoverSheetPdfRenderer $pdf): Response {
        $this->assertSameOrganization($workDelegation);
        Gate::authorize('viewSheet', $workDelegation);
        $workDelegation->loadMissing(['represented:id,name', 'deputy:id,name']);

        return response($pdf->render($workDelegation, $this->authUser()), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="uebergabezettel_' . $workDelegation->valid_from->toDateString() . '.pdf"',
        ]);
    }

    public function noteDialog(Request $request, WorkDelegation $workDelegation): View {
        $this->assertSameOrganization($workDelegation);
        Gate::authorize('writeHandoverNote', $workDelegation);
        $reference = (string) $request->query('subject', '');
        $subject = $this->subjectFrom($workDelegation, $reference);
        $note = WorkDelegationNote::query()
            ->where('work_delegation_id', $workDelegation->id)
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', (int) $subject->getKey())
            ->first();

        return view('delegations.sheet._note_dialog', [
            'delegation' => $workDelegation,
            'reference' => $reference,
            'title' => (string) ($subject->getAttribute('title') ?? $subject->getAttribute('next_action') ?? ''),
            'note' => $note,
        ]);
    }

    public function saveNote(Request $request, WorkDelegation $workDelegation): RedirectResponse {
        $this->assertSameOrganization($workDelegation);
        Gate::authorize('writeHandoverNote', $workDelegation);
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:' . WorkDelegationNote::MAX_NOTE],
        ]);
        $subject = $this->subjectFrom($workDelegation, (string) $data['subject']);

        $saved = $this->sheet->saveNote($workDelegation, $subject, $data['note'] ?? null, $this->authUser());

        return redirect()->route('delegations.sheet.show', $workDelegation)
            ->with('success', __($saved !== null ? 'handover.flash.note_saved' : 'handover.flash.note_removed'));
    }

    private function subjectFrom(WorkDelegation $delegation, string $reference): Model {
        $subject = $this->sheet->subjectOnSheet($delegation, $this->authUser(), $reference);
        abort_if($subject === null, 404);

        return $subject;
    }
}
