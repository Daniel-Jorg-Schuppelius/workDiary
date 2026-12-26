<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrderParkingTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Diary;

use App\Enums\Diary\{DocumentReceiptSource, Mode, ParkReason, Status};
use App\Enums\Notification\NotificationEvent;
use App\Exceptions\OrderFlowException;
use App\Models\Diary\DiaryEntry;
use App\Models\Platform\User;
use App\Notifications\GenericEventNotification;
use App\Services\Diary\DeadlineScans\ParkedOrderDueScan;
use App\Services\Diary\Documents\OrderDocumentChecklist;
use App\Services\Diary\OrderService;
use App\Services\Diary\Parking\OrderParking;
use App\Services\Diary\WorkQueue\{AssignedEntryWorkItemSource, ParkedOrderDueWorkItemSource};
use App\Services\Notification\DeadlineScans\DeadlineScanOptions;
use App\Services\Notification\NotificationDispatcher;
use App\Support\Tz;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Parken mit Wiedervorlage (Feature 210, MVP-2046). Die Organisation liegt in
 * Berlin: der Tag wechselt um 23:00 UTC (Winterzeit). Personen erfunden.
 */
class OrderParkingTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $worker;

    private OrderParking $parking;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization(['timezone' => 'Europe/Berlin']);
        $this->worker = $this->orgAdmin();
        $this->parking = app(OrderParking::class);
    }

    public function test_order_parked_until_tomorrow_is_gone_today_and_due_from_local_midnight(): void {
        $this->travelTo(CarbonImmutable::parse('2027-03-10 12:00:00', 'UTC'));
        $order = $this->order('Rückruf Steuerberatung Muster');
        $this->parking->park($order, $this->worker, ParkReason::Deferred, 'Mandant meldet sich', Tz::today($this->organization)->addDay());

        $this->assertSame('2027-03-11', $order->fresh()->parked_until?->toDateString());
        $this->assertHidden($order);

        // 23:59 Ortszeit: noch der 10. März.
        $this->travelTo(CarbonImmutable::parse('2027-03-10 22:59:00', 'UTC'));
        $this->assertHidden($order);

        // 00:01 Ortszeit am 11. März, in UTC noch der 10.
        $this->travelTo(CarbonImmutable::parse('2027-03-10 23:01:00', 'UTC'));
        $this->assertContains($order->id, $this->workItemIds(AssignedEntryWorkItemSource::class));
        $this->assertContains($order->id, $this->workItemIds(ParkedOrderDueWorkItemSource::class));
        $this->actingAs($this->worker)->get(route('diary.index'))->assertOk()->assertSee('Rückruf Steuerberatung Muster')->assertSee(__('order_flow.park.due'));
        $this->assertSame(Status::Open, $order->fresh()->status, 'Parken ändert den Status nicht.');
    }

    public function test_due_scan_notifies_the_responsible_person_once(): void {
        $this->travelTo(CarbonImmutable::parse('2027-03-10 12:00:00', 'UTC'));
        $order = $this->order('Jahresabschluss Muster');
        $this->parking->park($order, $this->worker, ParkReason::WaitingThirdParty, null, Tz::today($this->organization)->addDay());
        Notification::fake();
        $scan = app(ParkedOrderDueScan::class);
        $options = new DeadlineScanOptions(7, 30);

        $this->assertSame(0, $scan->run(app(NotificationDispatcher::class), $options));
        $this->travelTo(CarbonImmutable::parse('2027-03-11 06:00:00', 'UTC'));
        $scan->run(app(NotificationDispatcher::class), $options);
        $scan->run(app(NotificationDispatcher::class), $options);

        Notification::assertSentToTimes($this->worker, GenericEventNotification::class, 1);
        Notification::assertSentTo($this->worker, GenericEventNotification::class, static fn (GenericEventNotification $n): bool => $n->event === NotificationEvent::DiaryParkDue);
    }

    public function test_order_parked_until_a_document_returns_whichever_way_it_arrives(): void {
        $checklist = app(OrderDocumentChecklist::class);
        foreach ([DocumentReceiptSource::Mail, DocumentReceiptSource::Portal, DocumentReceiptSource::Manual] as $via) {
            $order = $this->order('Erklärung ' . $via->value);
            $waitFor = $checklist->add($order, ['title' => 'Lohnsteuerbescheinigung', 'is_important' => true], $this->worker);
            $checklist->add($order, ['title' => 'Spendenquittung'], $this->worker);
            $this->parking->park($order, $this->worker, ParkReason::WaitingDocuments, null, null, $waitFor);
            $this->assertHidden($order);
            Notification::fake();

            $checklist->markReceived($waitFor, $via);

            $fresh = $order->fresh();
            $this->assertFalse($fresh->isParkedAway($this->today()), $via->value);
            $this->assertSame($this->today()->toDateString(), $fresh->parked_until?->toDateString());
            $this->assertContains($order->id, $this->workItemIds(ParkedOrderDueWorkItemSource::class));
            $this->assertTrue($order->journal()->where('event', OrderParking::EVENT_DUE)->exists());
            Notification::assertSentTo($this->worker, GenericEventNotification::class, static fn (GenericEventNotification $n): bool => $n->event === NotificationEvent::DiaryParkDue);
        }
    }

    public function test_other_positions_do_not_bring_the_order_back(): void {
        $checklist = app(OrderDocumentChecklist::class);
        $order = $this->order('Lohn Januar');
        $waitFor = $checklist->add($order, ['title' => 'Stundenzettel'], $this->worker);
        $other = $checklist->add($order, ['title' => 'Krankmeldung'], $this->worker);
        $this->parking->park($order, $this->worker, ParkReason::WaitingDocuments, null, null, $waitFor);

        $checklist->markReceived($other, DocumentReceiptSource::Portal);

        $this->assertTrue($order->fresh()->isParkedAway($this->today()));
    }

    public function test_resume_ends_parking_at_any_time_and_shows_parked_with_the_filter(): void {
        $order = $this->order('Beratung Nachfolge');
        $this->actingAs($this->worker)->post(route('diary.park', $order), [
            'reason' => ParkReason::Deferred->value,
            'note' => 'Nach dem Urlaub',
            'end' => 'date',
            'until' => $this->today()->addDays(14)->toDateString(),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertHidden($order);
        $this->actingAs($this->worker)->get(route('diary.index', ['parked' => 1]))->assertOk()->assertSee('Beratung Nachfolge');

        $this->actingAs($this->worker)->delete(route('diary.park.resume', $order))->assertRedirect()->assertSessionHasNoErrors();

        $fresh = $order->fresh();
        $this->assertNull($fresh->park_reason);
        $this->assertNull($fresh->parked_until);
        $this->assertSame([OrderParking::EVENT_PARKED, OrderParking::EVENT_RESUMED], $order->journal()->whereIn('event', [OrderParking::EVENT_PARKED, OrderParking::EVENT_RESUMED])->orderBy('id')->pluck('event')->all());
        $this->assertContains($order->id, $this->workItemIds(AssignedEntryWorkItemSource::class));
    }

    public function test_parking_needs_a_future_day_or_an_open_position(): void {
        $order = $this->order('Voranmeldung');

        $this->actingAs($this->worker)->post(route('diary.park', $order), ['reason' => 'deferred', 'end' => 'date', 'until' => $this->today()->toDateString()])
            ->assertSessionHasErrors('until');
        $this->actingAs($this->worker)->post(route('diary.park', $order), ['reason' => 'vacation', 'end' => 'date', 'until' => $this->today()->addDay()->toDateString()])
            ->assertSessionHasErrors('reason');
        $this->actingAs($this->worker)->post(route('diary.park', $order), ['reason' => 'deferred', 'end' => 'document'])
            ->assertSessionHasErrors('position');
        $this->assertNull($order->fresh()->park_reason);
    }

    public function test_closed_orders_cannot_be_parked(): void {
        $order = $this->order('Erledigt', ['status' => Status::Done]);

        $this->expectException(OrderFlowException::class);
        $this->parking->park($order, $this->worker, ParkReason::Other, null, $this->today()->addDay());
    }

    public function test_without_parking_and_documents_the_lifecycle_is_unchanged(): void {
        $order = $this->order('Ohne Unterlagen');
        $orders = app(OrderService::class);

        $orders->accept($order, $this->worker);
        $orders->start($order->fresh(), $this->worker);
        $orders->pause($order->fresh(), $this->worker, 'customer', 'Rückfrage');
        $this->assertSame(Status::WaitingCustomer, $order->fresh()->status);
        $orders->resume($order->fresh(), $this->worker);

        $fresh = $order->fresh();
        $this->assertSame(Status::InProgress, $fresh->status);
        $this->assertNull($fresh->readiness);
        $this->assertNull($fresh->park_reason);
        $this->assertNull($fresh->waiting_since);
        $this->assertSame(0, $order->journal()->where('event', 'like', 'order.document%')->count());
        $this->assertContains($order->id, $this->workItemIds(AssignedEntryWorkItemSource::class));
        $this->actingAs($this->worker)->get(route('diary.index'))->assertOk()->assertSee('Ohne Unterlagen');
    }

    /** Vertretung (Feature 202): die fällige Wiedervorlage zählt im Vertretungsdialog und erscheint bei der Vertretung, gekennzeichnet. */
    public function test_deputy_gets_the_due_follow_up_of_the_represented_person(): void {
        $this->travelTo(CarbonImmutable::parse('2027-03-10 12:00:00', 'UTC'));
        $order = $this->order('Wiedervorlage Vertretung Muster');
        $this->parking->park($order, $this->worker, ParkReason::Deferred, null, $this->today()->addDay());
        $deputy = User::factory()->user()->create(['organization_id' => $this->organization->id, 'name' => 'Vertretung Beispiel']);
        app(\App\Services\Delegation\WorkDelegationService::class)->create(
            $this->worker,
            $deputy,
            CarbonImmutable::parse('2027-03-10'),
            CarbonImmutable::parse('2027-03-20'),
            \App\Enums\Delegation\WorkDelegationKind::Vacation,
            null,
            null,
            $this->worker,
        );
        $this->assertSame(0, app(ParkedOrderDueWorkItemSource::class)->count($this->worker));

        $this->travelTo(CarbonImmutable::parse('2027-03-11 08:00:00', 'UTC'));
        $this->assertSame(1, app(ParkedOrderDueWorkItemSource::class)->count($this->worker));
        // Derselbe Auftrag erscheint einmal, aus welcher Quelle auch immer.
        $key = $order->getMorphClass() . ':' . $order->id;
        $items = array_values(array_filter(
            app(\App\Services\WorkQueue\WorkQueue::class)->itemsFor($deputy, $this->organization),
            static fn ($item): bool => $item->key === $key,
        ));
        $this->assertCount(1, $items);
        $this->assertSame($this->worker->name, $items[0]->onBehalfOf);
    }

    private function assertHidden(DiaryEntry $order): void {
        $this->assertNotContains($order->id, $this->workItemIds(AssignedEntryWorkItemSource::class));
        $this->assertNotContains($order->id, $this->workItemIds(ParkedOrderDueWorkItemSource::class));
        $this->actingAs($this->worker)->get(route('diary.index'))->assertOk()->assertDontSee((string) $order->title);
    }

    /**
     * @param class-string<AssignedEntryWorkItemSource|ParkedOrderDueWorkItemSource> $source
     *
     * @return list<int>
     */
    private function workItemIds(string $source): array {
        $ids = [];
        foreach (app($source)->items($this->worker, $this->organization) as $item) {
            $ids[] = (int) substr($item->key, (int) strrpos($item->key, ':') + 1);
        }

        return $ids;
    }

    private function today(): CarbonImmutable {
        return Tz::today($this->organization);
    }

    /** @param array<string, mixed> $attributes */
    private function order(string $title, array $attributes = []): DiaryEntry {
        return DiaryEntry::factory()->for($this->worker)->create(array_merge([
            'organization_id' => $this->organization->id,
            'title' => $title,
            'assigned_user_id' => $this->worker->id,
            'status' => Status::Open,
            'mode' => Mode::Backlog,
        ], $attributes));
    }
}
