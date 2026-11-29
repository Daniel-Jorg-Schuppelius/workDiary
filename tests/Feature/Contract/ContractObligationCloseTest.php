<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ContractObligationCloseTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Contract;

use App\Enums\Contract\{ContractKind, ContractObligationKind, ContractObligationStatus, ContractStatus};
use App\Enums\User\UserRole;
use App\Models\Contract\{Contract, ContractObligation};
use App\Models\Platform\{Organization, User};
use App\Services\Contract\ContractService;
use App\Services\Contract\WorkQueue\CounsellingVisitObligationNoticeSource;
use App\Services\Customer\Deadlines\CustomerDeadlineRuleSets;
use App\Services\Customer\Deadlines\RuleSets\HomeCareDeadlineRuleSet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Pflicht ohne Folgepflicht schließen („Serie beenden“) und die Altpflichten
 * „Beratungsbesuch alle drei Monate“ gesammelt schließen: Der Hinweis im
 * Arbeitsvorrat (Feature 197, MVP-1673) führt auf die gefilterte
 * Vertragsliste und sinkt auf null. Erfundene Verträge.
 */
final class ContractObligationCloseTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        $this->travelTo('2026-03-02 09:00:00');
        $this->setUpOrganization();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $this->admin = $this->orgAdmin();
        app(CustomerDeadlineRuleSets::class)->enable($this->organization, [HomeCareDeadlineRuleSet::KEY]);
    }

    private function contract(string $title, ContractStatus $status = ContractStatus::Active, ?Organization $organization = null): Contract {
        return Contract::factory()->create([
            'organization_id' => ($organization ?? $this->organization)->id,
            'kind' => ContractKind::Service,
            'title' => $title,
            'status' => $status,
        ]);
    }

    /** @param array<string, mixed> $attributes */
    private function legacy(Contract $contract, array $attributes = []): ContractObligation {
        return ContractObligation::query()->create(array_replace([
            'organization_id' => $contract->organization_id,
            'contract_id' => $contract->id,
            'kind' => ContractObligationKind::Documentation,
            'title' => CounsellingVisitObligationNoticeSource::LEGACY_TITLE,
            'due_on' => '2026-04-01',
            'warn_days_before' => 21,
            'recurring' => true,
            'recurrence_months' => 3,
            'status' => ContractObligationStatus::Open,
        ], $attributes));
    }

    /** Zahl im Hinweis des Arbeitsvorrats; 0, wenn kein Hinweis entsteht. */
    private function noticeCount(): int {
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $items = iterator_to_array(app(CounsellingVisitObligationNoticeSource::class)->items($this->admin, $this->organization->refresh()), false);

        return $items === [] ? 0 : (int) $items[0]->count;
    }

    public function test_ending_a_series_creates_no_successor_and_lowers_the_notice(): void {
        $contract = $this->contract('Pflegevertrag Serie');
        $obligation = $this->legacy($contract);
        $this->assertSame(1, $this->noticeCount());

        // Erledigen legt die Folgepflicht an — der Hinweis bleibt stehen.
        $this->actingAs($this->admin)->post(route('contracts.obligations.complete', $obligation))->assertSessionHasNoErrors();
        $this->assertSame(ContractObligationStatus::Done, $obligation->refresh()->status);
        $successor = ContractObligation::query()->where('contract_id', $contract->id)->where('status', ContractObligationStatus::Open->value)->sole();
        $this->assertSame(1, $this->noticeCount());

        $this->actingAs($this->admin)->get(route('contracts.show', $contract))->assertOk()
            ->assertSee('action="' . route('contracts.obligations.close', $successor) . '"', false)
            ->assertSee(__('contract.obligation.end_series'));

        $this->actingAs($this->admin)->post(route('contracts.obligations.close', $successor))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status');

        $successor->refresh();
        $this->assertSame(ContractObligationStatus::Closed, $successor->status);
        $this->assertSame((int) $this->admin->id, (int) $successor->done_by);
        $this->assertNotNull($successor->done_at);
        $this->assertSame(2, ContractObligation::query()->where('contract_id', $contract->id)->count(), 'keine Folgepflicht');
        $this->assertSame(0, $this->noticeCount());

        $this->actingAs($this->admin)->get(route('contracts.show', $contract))->assertOk()
            ->assertSee(ContractObligationStatus::Closed->label())
            ->assertDontSee('action="' . route('contracts.obligations.close', $successor) . '"', false)
            ->assertDontSee('action="' . route('contracts.obligations.complete', $successor) . '"', false);
    }

    public function test_a_closed_obligation_stays_closed_and_a_done_one_cannot_be_closed(): void {
        $contract = $this->contract('Pflegevertrag Stand');
        $service = app(ContractService::class);
        $closed = $service->closeObligation($this->legacy($contract), $this->admin);

        $service->completeObligation($closed->refresh(), $this->admin);
        $this->assertSame(ContractObligationStatus::Closed, $closed->refresh()->status);
        $this->assertSame(1, ContractObligation::query()->where('contract_id', $contract->id)->count());

        $done = $this->legacy($contract, ['recurring' => false, 'recurrence_months' => null, 'status' => ContractObligationStatus::Done]);
        $this->actingAs($this->admin)->post(route('contracts.obligations.close', $done))->assertSessionHasErrors('status');
        $this->assertSame(ContractObligationStatus::Done, $done->refresh()->status);

        // Einmalige und versäumte Pflichten lassen sich ebenfalls schließen.
        $missed = $this->legacy($contract, ['recurring' => false, 'recurrence_months' => null, 'status' => ContractObligationStatus::Missed]);
        $this->actingAs($this->admin)->post(route('contracts.obligations.close', $missed))->assertSessionHasNoErrors();
        $this->assertSame(ContractObligationStatus::Closed, $missed->refresh()->status);
    }

    public function test_the_notice_links_to_a_filter_that_shows_exactly_the_affected_contracts(): void {
        $this->legacy($this->contract('Pflegevertrag Altpflicht offen'));
        $this->legacy($this->contract('Pflegevertrag beendet mit Altpflicht', ContractStatus::Ended));
        $this->legacy($this->contract('Pflegevertrag Altpflicht erledigt'), ['status' => ContractObligationStatus::Done]);
        $this->legacy($this->contract('Wartungsvertrag andere Pflicht'), ['title' => 'Jahresgespräch']);
        $this->legacy($this->contract('Pflegevertrag halbjährlich'), ['recurrence_months' => 6]);
        $this->contract('Vertrag ohne Pflicht');

        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $items = iterator_to_array(app(CounsellingVisitObligationNoticeSource::class)->items($this->admin, $this->organization->refresh()), false);
        $this->assertCount(1, $items);
        $this->assertSame(2, $items[0]->count);
        $filtered = route('contracts.index', ['show' => CounsellingVisitObligationNoticeSource::LIST_FILTER]);
        $this->assertSame($filtered, $items[0]->url);

        $this->actingAs($this->admin)->get($filtered)->assertOk()
            ->assertSee('Pflegevertrag Altpflicht offen')
            ->assertSee('Pflegevertrag beendet mit Altpflicht')
            ->assertDontSee('Pflegevertrag Altpflicht erledigt')
            ->assertDontSee('Wartungsvertrag andere Pflicht')
            ->assertDontSee('Pflegevertrag halbjährlich')
            ->assertDontSee('Vertrag ohne Pflicht')
            ->assertSee('action="' . route('contracts.obligations.close-legacy') . '"', false)
            ->assertSee(__('contract.obligation.legacy_close'));

        // Ohne den Filter bleibt die Liste vollständig, die Sammelaktion erscheint dort nicht.
        $this->actingAs($this->admin)->get(route('contracts.index'))->assertOk()
            ->assertSee('Vertrag ohne Pflicht')
            ->assertSee(__('contract.obligation.legacy_filter'))
            ->assertDontSee('action="' . route('contracts.obligations.close-legacy') . '"', false);
    }

    public function test_the_bulk_action_closes_only_legacy_obligations_of_the_own_organisation(): void {
        $running = $this->contract('Pflegevertrag läuft');
        $first = $this->legacy($running);
        $other = $this->legacy($running, ['title' => 'Pflegevisite', 'recurrence_months' => 6]);
        $second = $this->legacy($this->contract('Pflegevertrag beendet', ContractStatus::Ended));

        $foreignOrganization = Organization::factory()->create();
        app(CustomerDeadlineRuleSets::class)->enable($foreignOrganization, [HomeCareDeadlineRuleSet::KEY]);
        $foreign = $this->legacy($this->contract('Fremder Pflegevertrag', ContractStatus::Active, $foreignOrganization));
        $this->assertSame(2, $this->noticeCount());

        $this->actingAs($this->admin)->post(route('contracts.obligations.close-legacy'))
            ->assertRedirect(route('contracts.index'))
            ->assertSessionHas('status', __('contract.obligation.legacy_closed', ['count' => 2]));

        $this->assertSame(ContractObligationStatus::Closed, $first->refresh()->status);
        $this->assertSame(ContractObligationStatus::Closed, $second->refresh()->status, 'auch am beendeten Vertrag');
        $this->assertSame(ContractObligationStatus::Open, $other->refresh()->status);
        $this->assertSame(ContractObligationStatus::Open, ContractObligation::query()->withoutGlobalScopes()->findOrFail($foreign->id)->status);
        $this->assertSame(4, ContractObligation::query()->withoutGlobalScopes()->count(), 'keine Folgepflichten');
        $this->assertSame(0, $this->noticeCount());

        $this->actingAs($this->admin)->get(route('contracts.index', ['show' => CounsellingVisitObligationNoticeSource::LIST_FILTER]))->assertOk()
            ->assertDontSee('Pflegevertrag läuft')
            ->assertDontSee('action="' . route('contracts.obligations.close-legacy') . '"', false);
    }

    public function test_people_without_permission_cannot_close_obligations(): void {
        $obligation = $this->legacy($this->contract('Pflegevertrag geschützt'));
        $worker = $this->userWithRole(UserRole::User->value);

        $this->actingAs($worker)->post(route('contracts.obligations.close', $obligation))->assertForbidden();
        $this->actingAs($worker)->post(route('contracts.obligations.close-legacy'))->assertForbidden();

        $this->assertSame(ContractObligationStatus::Open, $obligation->refresh()->status);
        $this->assertSame(1, $this->noticeCount());
    }

    public function test_obligations_of_another_organisation_are_not_found(): void {
        $foreignOrganization = Organization::factory()->create();
        $foreign = $this->legacy($this->contract('Fremder Pflegevertrag', ContractStatus::Active, $foreignOrganization));

        $this->actingAs($this->admin)->post(route('contracts.obligations.close', $foreign))->assertNotFound();
        $this->assertSame(ContractObligationStatus::Open, ContractObligation::query()->withoutGlobalScopes()->findOrFail($foreign->id)->status);
    }
}
