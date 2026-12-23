<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailHandlingWorkItemSourceTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Team;

use App\Enums\MailClient\{MailAccountStatus, MailHandlingStatus};
use App\Models\MailClient\{MailAccount, MailAccountMember, MailFolder, MailMessage};
use App\Models\Platform\User;
use App\Services\MailClient\Team\MailMessageHandlings;
use App\Services\MailClient\WorkQueue\MailHandlingWorkItemSource;
use App\Services\WorkQueue\Dto\WorkItem;
use App\Services\WorkQueue\WorkQueue;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Abnahme MVP-2043, Arbeitsvorrat „mir zugewiesen, offen“: nur eigene,
 * offene Fälle aus Postfächern, die die Person gerade lesen darf; ohne Betreff.
 */
final class MailHandlingWorkItemSourceTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $anna;

    private User $ben;

    private MailAccount $shared;

    private MailFolder $inbox;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-17 10:00:00');
        $this->setUpOrganization();
        $this->anna = $this->orgUser(['name' => 'Anna Verwalterin']);
        $this->ben = $this->orgUser(['name' => 'Ben Bearbeiter']);
        $this->shared = MailAccount::factory()->sharedBy($this->anna)->status(MailAccountStatus::Active)->create(['name' => 'Team Service']);
        MailAccountMember::query()->create(['mail_account_id' => $this->shared->id, 'user_id' => $this->ben->id, 'can_read' => true, 'can_edit' => true]);
        $this->inbox = MailFolder::factory()->create(['mail_account_id' => $this->shared->id]);
    }

    private function assigned(User $to, string $subject = 'Vertrauliche Reklamation'): MailMessage {
        $message = MailMessage::factory()->create(['mail_folder_id' => $this->inbox->id, 'subject' => $subject]);
        app(MailMessageHandlings::class)->assign($this->anna, $message, $to);

        return $message;
    }

    /** @return list<WorkItem> */
    private function items(User $viewer): array {
        return array_values(array_filter(
            app(WorkQueue::class)->itemsFor($viewer, $this->organization),
            static fn (WorkItem $item): bool => $item->source === MailHandlingWorkItemSource::KEY,
        ));
    }

    public function test_shows_only_own_open_assignments_without_subject(): void {
        $mine = $this->assigned($this->ben);
        $this->assigned($this->anna, 'Fremde Zuweisung');
        $done = $this->assigned($this->ben, 'Schon erledigt');
        app(MailMessageHandlings::class)->setStatus($this->anna, $done, MailHandlingStatus::Done);

        $items = $this->items($this->ben);

        $this->assertCount(1, $items);
        $this->assertSame(__('mailclient_team.work_queue.item', ['account' => 'Team Service']), $items[0]->title);
        $this->assertSame(__('mailclient_team.work_queue.assigned_by', ['name' => 'Anna Verwalterin']), $items[0]->detail);
        $this->assertTrue($items[0]->personal);
        $this->assertStringNotContainsString('Reklamation', (string) json_encode($items[0]->toArray()));
        $handling = app(MailMessageHandlings::class)->for($mine);
        $this->assertNotNull($handling);
        $this->assertSame(route('mailclient.handlings.show', $handling), $items[0]->url);
    }

    public function test_self_assigned_case_has_no_assigner_detail(): void {
        $message = MailMessage::factory()->create(['mail_folder_id' => $this->inbox->id]);
        app(MailMessageHandlings::class)->assign($this->ben, $message, $this->ben);

        $items = $this->items($this->ben);
        $this->assertCount(1, $items);
        $this->assertNull($items[0]->detail);
    }

    public function test_revoked_read_right_or_vanished_message_drops_the_case(): void {
        $this->assigned($this->ben);
        $source = app(MailHandlingWorkItemSource::class);
        $this->assertCount(1, iterator_to_array($source->items($this->ben, $this->organization), false));

        // Recht ohne Dienst entzogen: die Quelle prüft selbst.
        MailAccountMember::query()->where('mail_account_id', $this->shared->id)->where('user_id', $this->ben->id)->update(['can_read' => false, 'can_edit' => false]);
        $this->assertCount(0, iterator_to_array($source->items($this->ben, $this->organization), false));

        MailAccountMember::query()->where('mail_account_id', $this->shared->id)->where('user_id', $this->ben->id)->update(['can_read' => true]);
        MailMessage::query()->where('mail_folder_id', $this->inbox->id)->update(['remote_deleted_at' => now()]);
        $this->assertCount(0, iterator_to_array($source->items($this->ben, $this->organization), false));
    }

    public function test_assignment_refreshes_the_cached_queue_at_once(): void {
        $this->assertSame([], $this->items($this->ben));

        $message = $this->assigned($this->ben);
        $this->assertCount(1, $this->items($this->ben));

        app(MailMessageHandlings::class)->assign($this->anna, $message, $this->anna);
        $this->assertSame([], $this->items($this->ben));
        $this->assertCount(1, $this->items($this->anna));
    }

    public function test_unavailable_without_module_right(): void {
        $withoutModule = User::factory()->create(['organization_id' => $this->organization->id]);

        $this->assertFalse(app(MailHandlingWorkItemSource::class)->available($withoutModule));
        $this->assertTrue(app(MailHandlingWorkItemSource::class)->available($this->ben));
        $this->assertArrayHasKey(MailHandlingWorkItemSource::KEY, app(WorkQueue::class)->sourcesFor($this->ben));
    }
}
