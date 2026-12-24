<?php
/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CallbackDelegationTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Communication;

use App\Enums\Communication\{CommunicationDirection, CommunicationNoteType, CommunicationVisibility};
use App\Enums\Delegation\WorkDelegationKind;
use App\Enums\User\UserRole;
use App\Models\Communication\CommunicationNote;
use App\Models\Delegation\WorkDelegation;
use App\Models\Platform\User;
use App\Services\Communication\CommunicationNoteService;
use App\Services\Communication\WorkQueue\CommunicationFollowupWorkItemSource;
use App\Services\Delegation\WorkDelegationService;
use App\Services\WorkQueue\Dto\WorkItem;
use App\Services\WorkQueue\WorkQueue;
use Carbon\{Carbon, CarbonImmutable};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Rückrufbitten bei der Vertretung (MVP-2105): Wiedervorlagen geteilter
 * Notizen erscheinen im Arbeitsvorrat der Vertretung und lassen sich dort
 * erledigen. Private und vertrauliche Notizen bleiben bei der vertretenen
 * Person und zählen nicht als übergebbare Arbeit. Personen sind erfunden.
 */
final class CallbackDelegationTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $anna;

    private User $ben;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-11-12 10:00:00');
        $this->setUpOrganization();
        $this->anna = $this->userWithRole(UserRole::User->value, attributes: ['name' => 'Anna Beispiel']);
        $this->ben = $this->userWithRole(UserRole::User->value, attributes: ['name' => 'Ben Muster']);
    }

    protected function tearDown(): void {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function delegate(): WorkDelegation {
        return app(WorkDelegationService::class)->create($this->anna, $this->ben, CarbonImmutable::parse('2026-11-12'), CarbonImmutable::parse('2026-11-20'), WorkDelegationKind::Vacation, null, null, $this->anna);
    }

    private function note(string $callback, CommunicationVisibility $visibility, bool $confidential = false): CommunicationNote {
        $this->actingAs($this->anna);
        $note = app(CommunicationNoteService::class)->create($this->organization, $this->anna, [
            'type' => CommunicationNoteType::Internal->value,
            'direction' => CommunicationDirection::Internal->value,
            'occurred_at' => Carbon::now()->subHour()->toDateTimeString(),
            'subject' => 'Anruf',
            'body' => 'Bitte zurückrufen',
            'next_action' => $callback,
            'next_action_due_at' => Carbon::now()->addDay()->toDateTimeString(),
            'visibility' => $visibility->value,
        ]);
        if ($confidential) {
            $note->forceFill(['confidential' => true])->save();
        }

        return $note;
    }

    /** @return array<string, WorkItem> */
    private function callbacks(User $viewer): array {
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $queue = app(WorkQueue::class);
        $queue->forget($viewer, $this->organization);
        $items = [];
        foreach ($queue->itemsFor($viewer, $this->organization) as $item) {
            if ($item->source === 'communication_followup') {
                $items[$item->title] = $item;
            }
        }

        return $items;
    }

    public function test_the_deputy_sees_shared_callbacks_but_neither_private_nor_confidential_ones(): void {
        $this->note('Rückruf Musterbau', CommunicationVisibility::Internal);
        $this->note('Privat nachhaken', CommunicationVisibility::Private);
        $this->note('Vertraulich zurückrufen', CommunicationVisibility::Internal, confidential: true);

        $before = $this->callbacks($this->ben);
        $this->assertSame([], $before);

        $this->delegate();
        $items = $this->callbacks($this->ben);
        $this->assertSame(['Rückruf Musterbau'], array_keys($items));
        $shared = $items['Rückruf Musterbau'];
        $this->assertInstanceOf(WorkItem::class, $shared);
        $this->assertSame('Anna Beispiel', $shared->onBehalfOf);
        $this->assertTrue($shared->delegable);

        // Die vertretene Person behält alles, auch nach dem Umweg über den Cache.
        $own = $this->callbacks($this->anna);
        $this->assertArrayHasKey('Privat nachhaken', $own);
        $this->assertFalse($own['Privat nachhaken']->delegable);
        $this->assertArrayHasKey('Vertraulich zurückrufen', $own);
        $this->assertFalse($own['Vertraulich zurückrufen']->delegable);
        $this->assertSame($own['Privat nachhaken']->toArray(), WorkItem::fromArray($own['Privat nachhaken']->toArray())->toArray());

        $this->assertSame(1, app(CommunicationFollowupWorkItemSource::class)->count($this->anna));
        $this->assertContains(
            ['key' => 'communication_followup', 'label' => __('communication.work_queue.source'), 'count' => 1],
            app(WorkDelegationService::class)->delegableWork($this->anna),
        );
    }

    public function test_the_deputy_may_complete_a_shared_callback_only_during_the_delegation(): void {
        $shared = $this->note('Rückruf Musterbau', CommunicationVisibility::Internal);
        $confidential = $this->note('Vertraulich zurückrufen', CommunicationVisibility::Internal, confidential: true);

        $this->actingAs($this->ben)->post(route('communication-notes.followup-complete', $shared))->assertForbidden();

        $delegation = $this->delegate();
        $this->actingAs($this->ben)->post(route('communication-notes.followup-complete', $confidential))->assertForbidden();
        $this->actingAs($this->ben)->post(route('communication-notes.followup-complete', $shared))->assertRedirect();
        $shared->refresh();
        $this->assertNotNull($shared->next_action_completed_at);
        $this->assertSame((int) $this->ben->id, (int) $shared->next_action_completed_by_user_id);

        app(WorkDelegationService::class)->end($delegation, $this->anna);
        $later = $this->note('Zweiter Rückruf', CommunicationVisibility::Internal);
        $this->actingAs($this->ben)->post(route('communication-notes.followup-complete', $later))->assertForbidden();
        $this->assertNull($later->refresh()->next_action_completed_at);
    }
}
