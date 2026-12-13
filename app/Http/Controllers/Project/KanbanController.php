<?php
/*
 * Created on   : Sun May 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : KanbanController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Project;

use App\Enums\Diary\Status;
use App\Http\Controllers\Concerns\ResolvesGlobalDateRange;
use App\Http\Controllers\Controller;
use App\Models\Diary\DiaryEntry;
use App\Models\Platform\User;
use App\Support\Query\DateRange;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class KanbanController extends Controller {
    use ResolvesGlobalDateRange;

    private const int MAX_ENTRIES = 200;

    /**
     * Spalten-Reihenfolge: Status-Code => Konfiguration
     *
     * Die Prüfspalten (Feature 198) erscheinen nur, wenn die Organisation
     * prüft — sonst bleibt das Board wie bisher.
     *
     * @return array<int, array{label: string, tone: string}>
     */
    public static function columns(bool $withReview = false): array {
        $review = $withReview ? [
            Status::InReview->value => ['label' => Status::InReview->label(), 'tone' => 'progress'],
            Status::ReviewQueried->value => ['label' => Status::ReviewQueried->label(), 'tone' => 'alert'],
            Status::ReviewApproved->value => ['label' => Status::ReviewApproved->label(), 'tone' => 'progress'],
        ] : [];

        return [
            Status::Planned->value => ['label' => Status::Planned->label(), 'tone' => 'open'],
            Status::Accepted->value => ['label' => Status::Accepted->label(), 'tone' => 'progress'],
            Status::InProgress->value => ['label' => Status::InProgress->label(), 'tone' => 'progress'],
            Status::WaitingCustomer->value => ['label' => Status::WaitingCustomer->label(), 'tone' => 'alert'],
            Status::WaitingMaterial->value => ['label' => Status::WaitingMaterial->label(), 'tone' => 'alert'],
        ] + $review + [
            Status::Completed->value => ['label' => Status::Completed->label(), 'tone' => 'done'],
            Status::AcceptedFinal->value => ['label' => Status::AcceptedFinal->label(), 'tone' => 'done'],
            Status::Invoiced->value => ['label' => Status::Invoiced->label(), 'tone' => 'done'],
            Status::Cancelled->value => ['label' => Status::Cancelled->label(), 'tone' => 'neutral'],
        ];
    }

    public function index(Request $request): View {
        /** @var User $auth */
        $auth = Auth::user();
        $teamScope = $request->query('scope') === 'team';

        $range = $this->globalDateRange();

        // organization_id/assigned_user_id: Grundlage der Policy-Checks für
        // die per Karte freigegebenen Auftragsaktionen (Drag-and-Drop).
        $query = DiaryEntry::query()
            // requires_review/review_*: Aktionen und Prüfrecht der Karte (Feature 198).
            ->select(['id', 'user_id', 'organization_id', 'assigned_user_id', 'content', 'status', 'start_at', 'requires_review', 'reviewer_user_id', 'review_submitter_user_id'])
            ->with(['user:id,name', 'tags:id,name,color'])
            ->where('is_archived', false)
            ->orderByDesc('start_at');

        if (! $teamScope) {
            $query->where('user_id', $auth->id);
        }

        // start_at ist eine DATETIME-Spalte: halboffenes Intervall statt
        // DATE(start_at), sonst bleibt diary_org_start_idx ungenutzt (A8).
        DateRange::whereTimestampBetween($query, 'start_at', $range['from'], $range['to']);

        $entries = $query->limit(self::MAX_ENTRIES)->get();
        $byStatus = $entries->groupBy(fn(DiaryEntry $e) => $e->status->value);

        // Prüfspalten, sobald eine Eintragsart prüft oder ein Auftrag in Prüfung steht.
        $withReview = $entries->contains(static fn (DiaryEntry $e): bool => $e->status->isReview())
            || \App\Models\Classification\EntryType::query()->where('requires_review', true)->exists();

        return view('kanban.index', [
            'columns' => self::columns($withReview),
            'byStatus' => $byStatus,
            'teamScope' => $teamScope,
            'isLimited' => $entries->count() === self::MAX_ENTRIES,
        ]);
    }
}
