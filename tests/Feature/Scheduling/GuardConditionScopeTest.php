<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : GuardConditionScopeTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Scheduling;

use App\Enums\ServiceTicket\ServiceTicketStatus;
use App\Models\Chat\{Channel, Reminder, ScheduledMessage};
use App\Models\Platform\User;
use App\Models\ServiceTicket\ServiceTicket;
use App\Scheduling\Guards\{ChatRemindersDue, ScheduledMessagesDue, SlaDeadlinesPending};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** Scheduler-Wächter und Befehl teilen je einen Modell-Scope (Konsolidierung 2026-11-29, kon-06). */
final class GuardConditionScopeTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        Carbon::setTestNow('2026-06-01 12:00:00');
    }

    protected function tearDown(): void {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_sla_scope_matches_only_open_tickets_with_an_unmarked_overdue_deadline(): void {
        $this->assertFalse((new SlaDeadlinesPending)->shouldRun());

        $resolution = $this->ticket(['status' => ServiceTicketStatus::InProgress->value, 'resolution_due_at' => '2026-06-01 11:00:00']);
        $reaction = $this->ticket(['reaction_due_at' => '2026-06-01 11:30:00']);
        $this->ticket(['reaction_due_at' => '2026-06-01 11:30:00', 'acknowledged_at' => '2026-06-01 11:00:00']);
        $this->ticket(['reaction_due_at' => '2026-06-01 11:30:00', 'reaction_breached' => true]);
        $this->ticket(['status' => ServiceTicketStatus::InProgress->value, 'resolution_due_at' => '2026-06-01 11:00:00', 'resolution_breached' => true]);
        $this->ticket(['status' => ServiceTicketStatus::InProgress->value, 'resolution_due_at' => '2026-06-01 11:00:00', 'resolved_at' => '2026-06-01 10:00:00']);
        $this->ticket(['status' => ServiceTicketStatus::InProgress->value, 'resolution_due_at' => '2026-06-01 13:00:00']);
        $this->ticket(['status' => ServiceTicketStatus::Closed->value, 'resolution_due_at' => '2026-06-01 11:00:00']);
        $this->ticket(['status' => ServiceTicketStatus::Rejected->value, 'reaction_due_at' => '2026-06-01 11:30:00']);

        $this->assertEqualsCanonicalizing(
            [$resolution->id, $reaction->id],
            ServiceTicket::query()->slaBreachPending(now())->pluck('id')->all(),
        );
        $this->assertTrue((new SlaDeadlinesPending)->shouldRun());
    }

    public function test_chat_reminder_scope_matches_due_unsent_reminders(): void {
        [$channel, $user] = $this->channelWithUser();
        $message = $channel->messages()->create(['organization_id' => $channel->organization_id, 'user_id' => $user->id, 'body' => 'Wichtig', 'type' => 'text']);
        $base = ['user_id' => $user->id, 'message_id' => $message->id, 'channel_id' => $channel->id];
        Reminder::create([...$base, 'remind_at' => now()->addMinute()]);
        Reminder::create([...$base, 'remind_at' => now()->subMinute(), 'sent_at' => now()]);

        $this->assertSame([], Reminder::query()->due()->pluck('id')->all());
        $this->assertFalse((new ChatRemindersDue)->shouldRun());

        $due = Reminder::create([...$base, 'remind_at' => now()]);

        $this->assertSame([$due->id], Reminder::query()->due()->pluck('id')->all());
        $this->assertTrue((new ChatRemindersDue)->shouldRun());
    }

    public function test_scheduled_message_scope_matches_due_messages(): void {
        [$channel, $user] = $this->channelWithUser();
        $base = ['channel_id' => $channel->id, 'user_id' => $user->id, 'body' => 'Später'];
        ScheduledMessage::create([...$base, 'scheduled_at' => now()->addMinute()]);

        $this->assertSame([], ScheduledMessage::query()->due()->pluck('id')->all());
        $this->assertFalse((new ScheduledMessagesDue)->shouldRun());

        $due = ScheduledMessage::create([...$base, 'scheduled_at' => now()]);

        $this->assertSame([$due->id], ScheduledMessage::query()->due()->pluck('id')->all());
        $this->assertSame([], ScheduledMessage::query()->due(now()->subHour())->pluck('id')->all());
        $this->assertTrue((new ScheduledMessagesDue)->shouldRun());
    }

    /** @param  array<string, mixed>  $attributes */
    private function ticket(array $attributes): ServiceTicket {
        return ServiceTicket::factory()->create([
            'organization_id' => $this->organization->id,
            'reaction_due_at' => null, 'resolution_due_at' => null, 'acknowledged_at' => null, 'resolved_at' => null,
            ...$attributes,
        ]);
    }

    /** @return array{0: Channel, 1: User} */
    private function channelWithUser(): array {
        $user = $this->orgUser();
        $channel = Channel::create([
            'organization_id' => $this->organization->id, 'name' => 'Team', 'slug' => 'c-' . fake()->unique()->numberBetween(1, 100000),
            'type' => 'channel', 'visibility' => 'private', 'created_by' => $user->id,
        ]);

        return [$channel, $user];
    }
}
