<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrderStackTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Diary;

use App\Dashboard\Widgets\OrderStackWidget;
use App\Enums\Diary\{OrderReadiness, Status};
use App\Models\Classification\EntryType;
use App\Models\Diary\{DiaryEntry, OrderDistributionTeam, OrderDocumentRequest};
use App\Models\Platform\{Organization, User};
use App\Services\Diary\Distribution\{OrderStack, OrderStackNavigationCondition, OrderStackWorkItemSource};
use App\Services\Diary\OrderAssignment;
use App\Settings\{SettingScope, SettingsRegistry};
use App\Support\Tz;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** Stapel „Zu vergeben“ (Feature 212, MVP-2052/2053); Personen und Aufträge erfunden. */
class OrderStackTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $owner;

    private User $worker;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->owner = $this->orgAdmin();
        $this->worker = $this->orgUser();
    }

    public function test_switched_off_stack_does_not_exist(): void {
        $this->order();

        $this->actingAs($this->worker)->get(route('diary.stack.index'))->assertNotFound();
        $this->actingAs($this->worker)->post(route('diary.stack.take'))->assertNotFound();
        $this->assertFalse(app(OrderStackWidget::class)->availableFor($this->worker));
        $this->assertFalse(app(OrderStackNavigationCondition::class)->passes($this->worker, $this->organization));
        $this->assertSame([], iterator_to_array(app(OrderStackWorkItemSource::class)->items($this->worker, $this->organization)));
    }

    public function test_stack_holds_open_unassigned_orders_that_are_not_parked(): void {
        $this->enable();
        $open = $this->order(['title' => 'Offen ohne Zuständige']);
        $this->order(['title' => 'Schon vergeben', 'assigned_user_id' => $this->owner->id]);
        $this->order(['title' => 'Geparkt', 'park_reason' => \App\Enums\Diary\ParkReason::WaitingDocuments, 'parked_until' => Tz::today()->addDays(5)->toDateString()]);
        $this->order(['title' => 'In Prüfung', 'status' => Status::InReview]);
        $this->order(['title' => 'Archiviert', 'is_archived' => true]);
        $this->order(['title' => 'Erledigt', 'status' => Status::Done]);

        $ids = app(OrderStack::class)->query($this->worker, $this->organization)->pluck('diary_entries.id')->all();

        $this->assertSame([$open->id], $ids);
        $this->actingAs($this->worker)->get(route('diary.stack.index'))
            ->assertOk()
            ->assertSee('Offen ohne Zuständige')
            ->assertDontSee('Schon vergeben');
    }

    public function test_order_is_deadline_then_readiness_then_last_document(): void {
        $this->enable();
        $late = $this->order(['due_date' => '2027-06-30']);
        $noDeadline = $this->order(['due_date' => null]);
        $earlyPartial = $this->order(['due_date' => '2027-05-31', 'readiness' => OrderReadiness::Partial]);
        $earlyReadyLater = $this->order(['due_date' => '2027-05-31', 'readiness' => OrderReadiness::Ready]);
        $earlyReadySooner = $this->order(['due_date' => '2027-05-31', 'readiness' => null]);
        $this->receivedDocument($earlyReadyLater, '2027-05-20 10:00:00');
        $this->receivedDocument($earlyReadySooner, '2027-05-02 10:00:00');
        DiaryEntry::query()->whereKey($earlyReadySooner->id)->update(['created_at' => '2027-05-01 08:00:00']);
        DiaryEntry::query()->whereKey($earlyReadyLater->id)->update(['created_at' => '2027-05-01 08:00:00']);

        $ids = app(OrderStack::class)->query($this->worker, $this->organization)->pluck('diary_entries.id')->all();

        $this->assertSame([$earlyReadySooner->id, $earlyReadyLater->id, $earlyPartial->id, $late->id, $noDeadline->id], $ids);
    }

    public function test_take_next_assigns_the_first_and_writes_the_journal(): void {
        $this->enable();
        $first = $this->order(['due_date' => '2027-05-01']);
        $this->order(['due_date' => '2027-06-01']);

        $this->actingAs($this->worker)->post(route('diary.stack.take'))->assertRedirect(route('diary.show', $first));

        $this->assertSame($this->worker->id, (int) $first->fresh()->assigned_user_id);
        $this->assertTrue($first->journal()->where('event', 'order.taken')->exists());
    }

    public function test_two_people_taking_at_once_never_get_the_same_order(): void {
        $this->enable();
        $first = $this->order(['due_date' => '2027-05-01']);
        $second = $this->order(['due_date' => '2027-06-01']);
        $colleague = $this->orgUser();

        // Zwischen Kandidatenliste und Sperre nimmt die Kollegin den ersten Auftrag.
        $stack = new class(app(OrderAssignment::class), app(SettingsRegistry::class), $colleague) extends OrderStack {
            public function __construct(OrderAssignment $assignment, SettingsRegistry $settings, private readonly User $colleague) {
                parent::__construct($assignment, $settings);
            }

            protected function candidateIds(User $user, Organization $organization, ?int $teamId, ?int $entryTypeId): array {
                $ids = parent::candidateIds($user, $organization, $teamId, $entryTypeId);
                if ($user->id !== $this->colleague->id) {
                    $taken = app(OrderStack::class)->takeNext($this->colleague, $organization, $teamId, $entryTypeId);
                    \PHPUnit\Framework\Assert::assertNotNull($taken);
                }

                return $ids;
            }
        };

        $mine = $stack->takeNext($this->worker, $this->organization);

        $this->assertNotNull($mine);
        $this->assertSame($second->id, $mine->id);
        $this->assertSame($colleague->id, (int) $first->fresh()->assigned_user_id);
        $this->assertSame($this->worker->id, (int) $second->fresh()->assigned_user_id);
    }

    public function test_last_order_taken_meanwhile_leaves_the_stack_empty(): void {
        $this->enable();
        $only = $this->order();
        $colleague = $this->orgUser();

        $stack = new class(app(OrderAssignment::class), app(SettingsRegistry::class), $colleague) extends OrderStack {
            public function __construct(OrderAssignment $assignment, SettingsRegistry $settings, private readonly User $colleague) {
                parent::__construct($assignment, $settings);
            }

            protected function candidateIds(User $user, Organization $organization, ?int $teamId, ?int $entryTypeId): array {
                $ids = parent::candidateIds($user, $organization, $teamId, $entryTypeId);
                if ($user->id !== $this->colleague->id) {
                    app(OrderStack::class)->takeNext($this->colleague, $organization);
                }

                return $ids;
            }
        };

        $this->assertNull($stack->takeNext($this->worker, $this->organization));
        $this->assertSame($colleague->id, (int) $only->fresh()->assigned_user_id);
    }

    public function test_entry_types_with_teams_are_only_for_their_members(): void {
        $this->enable();
        $type = EntryType::factory()->create(['organization_id' => $this->organization->id, 'slug' => 'lohn', 'label' => 'Lohn']);
        $member = $this->orgUser();
        $team = $this->sameTeam($member);
        OrderDistributionTeam::query()->create(['organization_id' => $this->organization->id, 'entry_type_id' => $type->id, 'team_id' => $team->id]);
        $payroll = $this->order(['entry_type_id' => $type->id, 'due_date' => '2027-05-01']);
        $general = $this->order(['due_date' => '2027-06-01']);

        $stack = app(OrderStack::class);
        $this->assertSame([$general->id], $stack->query($this->worker, $this->organization)->pluck('diary_entries.id')->all());
        $this->assertSame($general->id, $stack->takeNext($this->worker, $this->organization)?->id);
        $this->assertSame($payroll->id, $stack->takeNext($member, $this->organization)?->id);
    }

    public function test_give_back_needs_a_reason_and_is_journaled(): void {
        $this->enable();
        $entry = $this->order(['assigned_user_id' => $this->worker->id]);

        $this->actingAs($this->worker)->get(route('diary.stack.give-back.create', $entry))->assertOk();
        $this->actingAs($this->worker)->post(route('diary.stack.give-back', $entry), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($this->worker)->post(route('diary.stack.give-back', $entry), ['reason' => 'Fachfremd'])->assertRedirect(route('diary.stack.index'));

        $this->assertNull($entry->fresh()->assigned_user_id);
        $event = $entry->journal()->where('event', 'order.returnedToStack')->firstOrFail();
        $this->assertSame('Fachfremd', $event->payload['reason']);
    }

    public function test_others_cannot_give_back_without_edit_right(): void {
        $this->enable();
        $entry = $this->order(['assigned_user_id' => $this->owner->id]);

        $this->actingAs($this->worker)->post(route('diary.stack.give-back', $entry), ['reason' => 'Fremd'])->assertForbidden();
    }

    public function test_tiles_work_queue_and_widget_count_total_and_ready(): void {
        $this->enable();
        $this->order(['readiness' => OrderReadiness::Ready]);
        $this->order(['readiness' => OrderReadiness::Missing]);

        $this->assertSame(['total' => 2, 'ready' => 1], app(OrderStack::class)->counts($this->worker, $this->organization));
        $items = iterator_to_array(app(OrderStackWorkItemSource::class)->items($this->worker, $this->organization));
        $this->assertCount(1, $items);
        $this->assertSame(2, $items[0]->count);
        $this->assertTrue(app(OrderStackWidget::class)->availableFor($this->worker));
        $this->actingAs($this->worker)->get(route('diary.stack.index', ['readiness' => 'ready']))->assertOk();
    }

    public function test_settings_switch_and_teams_need_organization_right(): void {
        $type = EntryType::factory()->create(['organization_id' => $this->organization->id]);
        $team = $this->sameTeam($this->worker);

        $this->actingAs($this->worker)->get(route('diary.stack.settings.edit'))->assertForbidden();
        $this->actingAs($this->owner)->get(route('diary.stack.settings.edit'))->assertOk();
        $this->actingAs($this->owner)->put(route('diary.stack.settings.update'), [
            'pull_distribution' => '1',
            'distribution_teams' => [$type->sqid => [$team->sqid]],
        ])->assertSessionHasNoErrors();

        $this->assertTrue(app(OrderStack::class)->enabled($this->organization->fresh()));
        $this->assertTrue(OrderDistributionTeam::query()->where('entry_type_id', $type->id)->where('team_id', $team->id)->exists());
    }

    private function enable(): void {
        app(SettingsRegistry::class)->set(OrderStack::SETTING, true, SettingScope::Organization, $this->organization, $this->owner->id);
    }

    /** @param array<string, mixed> $attributes */
    private function order(array $attributes = []): DiaryEntry {
        return DiaryEntry::factory()->for($this->owner)->create(array_merge([
            'organization_id' => $this->organization->id,
            'title' => 'Auftrag ' . uniqid(),
            'assigned_user_id' => null,
            'status' => Status::Open,
        ], $attributes));
    }

    private function receivedDocument(DiaryEntry $entry, string $at): void {
        OrderDocumentRequest::query()->create([
            'organization_id' => $this->organization->id,
            'diary_entry_id' => $entry->id,
            'title' => 'Kontoauszüge',
            'status' => 'received',
            'received_at' => $at,
        ]);
    }
}
