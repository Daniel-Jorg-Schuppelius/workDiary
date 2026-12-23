<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrderStackController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Diary;

use App\Enums\Diary\OrderReadiness;
use App\Enums\User\Permission;
use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Models\Classification\EntryType;
use App\Models\Diary\{DiaryEntry, OrderDistributionTeam};
use App\Models\Platform\{Organization, Team};
use App\Services\Diary\Distribution\OrderStack;
use App\Support\Sqid;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Stapel „Zu vergeben“ (Feature 212, MVP-2052/2053): Liste je Team oder
 * Eintragsart, „Nächsten nehmen“ und „Zurück in den Stapel“ mit Grund. Ohne
 * Schalter der Organisation gibt es den Stapel nicht.
 */
class OrderStackController extends Controller {
    use ResolvesCurrentOrganization;

    private const string READY = 'ready';

    public function index(Request $request, OrderStack $stack): View {
        $organization = $this->enabledOrganization($stack);
        Gate::authorize(Permission::OrderDistributionTake->value);
        $user = $this->authUser();

        [$teamId, $entryTypeId] = $this->filters($request);
        $readyOnly = $request->query('readiness') === self::READY;

        $query = $stack->query($user, $organization, $teamId, $entryTypeId)
            ->with(['customer:id,name', 'entryType:id,label']);
        if ($readyOnly) {
            $query->whereRaw(OrderReadiness::orderExpression() . ' = ?', [OrderReadiness::Ready->value]);
        }
        $filterParams = array_filter([
            'team' => Sqid::encodeOrNull(Team::class, $teamId),
            'entry_type' => Sqid::encodeOrNull(EntryType::class, $entryTypeId),
        ]);

        return view('diary.stack.index', [
            'entries' => $query->paginate(25)->withQueryString(),
            'counts' => $stack->counts($user, $organization),
            'teams' => $this->distributionTeams($organization),
            'entryTypes' => EntryType::query()->active()->ordered()->get(['id', 'label']),
            'teamId' => $teamId,
            'entryTypeId' => $entryTypeId,
            'readyOnly' => $readyOnly,
            'filterParams' => $filterParams,
            'canConfigure' => Gate::allows(Permission::OrganizationUpdate->value),
        ]);
    }

    public function take(Request $request, OrderStack $stack): RedirectResponse {
        $organization = $this->enabledOrganization($stack);
        Gate::authorize(Permission::OrderDistributionTake->value);

        [$teamId, $entryTypeId] = $this->filters($request);
        $entry = $stack->takeNext($this->authUser(), $organization, $teamId, $entryTypeId);
        if ($entry === null) {
            return redirect()->route('diary.stack.index', $request->only(['team', 'entry_type']))
                ->with('info', __('order_stack.flash.empty'));
        }

        return redirect()->route('diary.show', $entry)
            ->with('success', __('order_stack.flash.taken', ['title' => $entry->title ?? __('order_stack.untitled')]));
    }

    public function giveBackDialog(DiaryEntry $diary, OrderStack $stack): View {
        $this->authorizeGiveBack($diary, $stack);

        return view('diary.stack._give_back_dialog', ['entry' => $diary]);
    }

    public function giveBack(Request $request, DiaryEntry $diary, OrderStack $stack): RedirectResponse {
        $this->authorizeGiveBack($diary, $stack);
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        if (! $stack->giveBack($diary, $this->authUser(), trim((string) $data['reason']))) {
            return back()->with('error', __('order_stack.flash.give_back_failed'));
        }

        return redirect()->toList('diary.stack.index')->with('success', __('order_stack.flash.given_back'));
    }

    /** Zurückgeben darf die zuständige Person selbst oder wer den Auftrag bearbeiten darf. */
    private function authorizeGiveBack(DiaryEntry $diary, OrderStack $stack): void {
        $this->enabledOrganization($stack);
        $this->assertSameOrganization($diary);
        $user = $this->authUser();
        $mine = (int) $diary->assigned_user_id === (int) $user->id;
        abort_unless($mine || Gate::allows('update', $diary), 403);
        abort_unless($stack->canGiveBack($diary), 422, (string) __('order_stack.flash.give_back_failed'));
    }

    private function enabledOrganization(OrderStack $stack): Organization {
        $organization = $this->currentOrganization();
        abort_unless($stack->enabled($organization), 404);

        return $organization;
    }

    /** @return array{0: ?int, 1: ?int} Team und Eintragsart aus den Sqids der Adresse */
    private function filters(Request $request): array {
        $team = $request->input('team');
        $type = $request->input('entry_type');

        return [
            is_string($team) && $team !== '' ? Sqid::decode(Team::class, $team) : null,
            is_string($type) && $type !== '' ? Sqid::decode(EntryType::class, $type) : null,
        ];
    }

    /** @return \Illuminate\Support\Collection<int, Team> Teams, denen eine Eintragsart zugeordnet ist */
    private function distributionTeams(Organization $organization): \Illuminate\Support\Collection {
        return Team::query()
            ->active()
            ->whereIn('id', OrderDistributionTeam::query()->select('team_id')->where('organization_id', $organization->id))
            ->orderBy('name')
            ->get(['id', 'name']);
    }
}
