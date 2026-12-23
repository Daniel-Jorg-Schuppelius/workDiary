<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrderStackSettingsController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Diary;

use App\Enums\User\Permission;
use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Models\Classification\EntryType;
use App\Models\Diary\OrderDistributionTeam;
use App\Models\Platform\Team;
use App\Services\Diary\Distribution\OrderStack;
use App\Settings\{SettingScope, SettingsRegistry};
use App\Support\Sqid;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{DB, Gate};
use Illuminate\View\View;

/**
 * Schalter und Teams je Eintragsart des Stapels „Zu vergeben“ (Feature 212,
 * MVP-2052). Pflegen darf, wer die Organisation bearbeitet.
 */
class OrderStackSettingsController extends Controller {
    use ResolvesCurrentOrganization;

    public function edit(OrderStack $stack): View {
        Gate::authorize(Permission::OrganizationUpdate->value);
        $organization = $this->currentOrganization();

        $assigned = [];
        foreach (OrderDistributionTeam::query()->where('organization_id', $organization->id)->get(['entry_type_id', 'team_id']) as $row) {
            $assigned[(int) $row->entry_type_id][] = (int) $row->team_id;
        }

        return view('diary.stack._settings_dialog', [
            'enabled' => $stack->enabled($organization),
            'entryTypes' => EntryType::query()->active()->ordered()->get(['id', 'label']),
            'teams' => Team::query()->active()->orderBy('name')->get(['id', 'name']),
            'assigned' => $assigned,
        ]);
    }

    public function update(Request $request, SettingsRegistry $settings): RedirectResponse {
        Gate::authorize(Permission::OrganizationUpdate->value);
        $organization = $this->currentOrganization();
        $data = $request->validate([
            'pull_distribution' => ['nullable', 'boolean'],
            'distribution_teams' => ['nullable', 'array'],
            'distribution_teams.*' => ['array'],
            'distribution_teams.*.*' => ['string', 'max:64'],
        ]);

        $entryTypeIds = EntryType::query()->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $teamIds = Team::query()->active()->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $rows = [];
        foreach ((array) ($data['distribution_teams'] ?? []) as $typeSqid => $teamSqids) {
            $typeId = Sqid::decode(EntryType::class, (string) $typeSqid);
            if ($typeId === null || ! in_array($typeId, $entryTypeIds, true)) {
                continue;
            }
            foreach (Sqid::decodeMany(Team::class, (array) $teamSqids) as $teamId) {
                if (in_array($teamId, $teamIds, true)) {
                    $rows[$typeId . ':' . $teamId] = ['entry_type_id' => $typeId, 'team_id' => $teamId];
                }
            }
        }

        DB::transaction(function () use ($organization, $rows): void {
            OrderDistributionTeam::query()->where('organization_id', $organization->id)->delete();
            foreach ($rows as $row) {
                OrderDistributionTeam::query()->create(['organization_id' => $organization->id, ...$row]);
            }
        });
        $settings->set(OrderStack::SETTING, $request->boolean('pull_distribution'), SettingScope::Organization, $organization, (int) $this->authUser()->id);

        return back()->with('success', __('order_stack.settings.saved'));
    }
}
