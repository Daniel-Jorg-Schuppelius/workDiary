<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OpenIssueVisibilityTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\OpenIssue;

use App\Enums\OpenIssue\OpenIssueEventType;
use App\Enums\User\Permission;
use App\Models\Asset\Asset;
use App\Models\Customer\Customer;
use App\Models\Diary\{DiaryEntry, OpenIssue};
use App\Models\Platform\User;
use App\Services\Timeline\DiaryEntryTimelineService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\{BuildsPolicyActors, WithOrganization};
use Tests\TestCase;

/** Ohne openIssue.viewAny zeigen Panel, Akte und Verlauf nur eigene und zugewiesene Punkte (MVP-1915). */
class OpenIssueVisibilityTest extends TestCase {
    use BuildsPolicyActors;
    use RefreshDatabase;
    use WithOrganization;

    private User $author;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->author = $this->orgAdmin();
        $this->author->update(['name' => 'Fremde Person']);
    }

    /** @param array<string, mixed> $state */
    private function issue(Model $subject, string $title, array $state = []): OpenIssue {
        return OpenIssue::factory()->for($subject, 'subject')->create($state + [
            'organization_id' => $this->organization->id,
            'created_by_user_id' => $this->author->id,
            'title' => $title,
        ]);
    }

    public function test_customer_panel_lists_and_counts_only_visible_issues(): void {
        $accounting = $this->userWithRole('buchhaltung');
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id]);
        $this->issue($customer, 'Geheimer Punkt', ['assignee_user_id' => $this->author->id]);
        $this->issue($customer, 'Zugewiesener Punkt', ['assignee_user_id' => $accounting->id]);
        $this->issue($customer, 'Eigener Punkt', ['created_by_user_id' => $accounting->id]);

        $this->actingAs($accounting)->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee('Zugewiesener Punkt')
            ->assertSee('Eigener Punkt')
            ->assertDontSee('Geheimer Punkt');

        // Auch der Filter nach der fremden Person holt nichts hervor, und sie steht nicht zur Auswahl.
        $this->get(route('customers.show', ['customer' => $customer, 'issue_assignee' => $this->author->sqid]))
            ->assertOk()
            ->assertDontSee('Geheimer Punkt')
            ->assertDontSee('<option value="' . $this->author->sqid . '"', false)
            ->assertSee('0 / 2');

        $this->actingAs($this->author)->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee('Geheimer Punkt')
            ->assertSee('Zugewiesener Punkt');
    }

    public function test_scope_matches_the_rights(): void {
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id]);
        $this->issue($customer, 'A');
        $bare = $this->actorIn($this->organization);
        $own = $this->actorIn($this->organization, [Permission::OpenIssueView]);
        $all = $this->actorIn($this->organization, [Permission::OpenIssueViewAny]);
        $this->issue($customer, 'B', ['assignee_user_id' => $own->id]);
        $this->issue($customer, 'C', ['assignee_user_id' => $bare->id]);
        $this->actAsTeam($this->organization);

        $titles = fn (User $user): array => OpenIssue::query()->visibleTo($user)->orderBy('title')->pluck('title')->all();
        $this->assertSame([], $titles($bare));
        $this->assertSame(['B'], $titles($own));
        $this->assertSame(['A', 'B', 'C'], $titles($all));
        $this->assertSame(['A', 'B', 'C'], $titles($this->author));
    }

    public function test_participants_of_an_order_see_its_issues_but_other_readers_do_not(): void {
        $rights = [Permission::OpenIssueView, Permission::DiaryViewOwn];
        $assignee = $this->actorIn($this->organization, $rights);
        $reader = $this->actorIn($this->organization, [...$rights, Permission::DiaryViewAny]);
        $entry = DiaryEntry::factory()->for($this->author)->create(['organization_id' => $this->organization->id, 'assigned_user_id' => $assignee->id]);
        $issue = $this->issue($entry, 'Dichtung undicht');
        $issue->record(OpenIssueEventType::Created, [], $this->author);

        $this->actingAs($assignee)->get(route('diary.show', $entry))->assertOk()->assertSee('Dichtung undicht');
        $this->actingAs($assignee)->get(route('diary.case-file', $entry))->assertOk()->assertSee('Dichtung undicht');

        $this->actingAs($reader)->get(route('diary.show', $entry))->assertOk()->assertDontSee('Dichtung undicht');
        $this->actingAs($reader)->get(route('diary.case-file', $entry))->assertOk()->assertDontSee('Dichtung undicht');

        $this->actAsTeam($this->organization);
        $types = fn (User $user): array => app(DiaryEntryTimelineService::class)->forDiaryEntry($entry, $user, ['openIssue'])['items'];
        $this->assertCount(1, $types($assignee));
        $this->assertCount(0, $types($reader));
    }

    public function test_asset_dossier_hides_foreign_issues(): void {
        $reader = $this->actorIn($this->organization, [Permission::AssetView, Permission::OpenIssueView]);
        $asset = Asset::factory()->create(['organization_id' => $this->organization->id]);
        $this->issue($asset, 'Fremder Mangel');
        $this->issue($asset, 'Mein Mangel', ['assignee_user_id' => $reader->id]);

        $this->actingAs($reader)->get(route('assets.dossier', $asset))
            ->assertOk()
            ->assertSee('Mein Mangel')
            ->assertDontSee('Fremder Mangel');
    }
}
