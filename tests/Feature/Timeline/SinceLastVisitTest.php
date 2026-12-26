<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SinceLastVisitTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Timeline;

use App\Enums\Communication\CommunicationNoteType;
use App\Enums\User\UserRole;
use App\Models\Communication\CommunicationNote;
use App\Models\Customer\{Customer, CustomerIntake};
use App\Models\Diary\DiaryEntry;
use App\Models\Document\Document;
use App\Models\Platform\User;
use App\Services\Customer\Notices\PartyNotices;
use App\Services\Timeline\SinceVisit\{SinceLastVisit, SinceVisitGroup, SinceVisitReport, SubjectVisits};
use App\Support\MorphMap;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * „Neu seit letztem Öffnen“ (Feature 213, MVP-2055): Besuch je Person nach
 * Ortstag, Bezugspunkt mit Rückfall, Bereiche mit Rechteprüfung (Abnahme 3),
 * Cockpit-Panel, Kasten im Auftrag und Tagesdialog.
 */
final class SinceLastVisitTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $manager;

    private User $colleague;

    private Customer $customer;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2025-10-01 09:00:00');
        $this->setUpOrganization(['timezone' => 'Europe/Berlin']);
        $this->manager = $this->userWithRole(UserRole::Teamleitung->value, attributes: ['name' => 'Anna Beispiel']);
        $this->colleague = $this->userWithRole(UserRole::Teamleitung->value, attributes: ['name' => 'Ben Muster']);
        $this->customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Musterbau Probe GmbH']);
        Carbon::setTestNow('2026-03-02 09:00:00');
    }

    protected function tearDown(): void {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function report(object $subject, User $viewer, mixed $choice = null): SinceVisitReport {
        // Rechte gelten je Organisation; ohne Anfrage setzt niemand das Team.
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);

        return app(SinceLastVisit::class)->report($subject, $viewer, $choice);
    }

    private function group(SinceVisitReport $report, string $key): ?SinceVisitGroup {
        foreach ($report->groups as $group) {
            if ($group->key === $key) {
                return $group;
            }
        }

        return null;
    }

    /** @return list<string> */
    private function titles(?SinceVisitGroup $group): array {
        return $group === null ? [] : array_map(static fn ($item): string => (string) $item->title, $group->items);
    }

    private function note(object $on, User $author, CommunicationNoteType $type, string $subject): CommunicationNote {
        return CommunicationNote::factory()->create([
            'organization_id' => $this->organization->id,
            'notable_type' => MorphMap::alias($on::class),
            'notable_id' => $on->id,
            'type' => $type->value,
            'subject' => $subject,
            'created_by_user_id' => $author->id,
        ]);
    }

    public function test_the_visit_reference_follows_the_local_day(): void {
        $visits = app(SubjectVisits::class);

        $this->assertTrue($visits->record($this->customer, $this->manager));
        Carbon::setTestNow('2026-03-02 22:30:00');
        $this->assertFalse($visits->record($this->customer, $this->manager), 'Gleicher Ortstag.');
        $this->assertNull($visits->lastVisitBeforeToday($this->customer, $this->manager));

        // 23:30 UTC ist in Berlin schon der 3. März.
        Carbon::setTestNow('2026-03-02 23:30:00');
        $this->assertSame('2026-03-02 22:30:00', $visits->lastVisitBeforeToday($this->customer, $this->manager)?->format('Y-m-d H:i:s'));
        $this->assertTrue($visits->record($this->customer, $this->manager));
        Carbon::setTestNow('2026-03-03 15:00:00');
        $this->assertFalse($visits->record($this->customer, $this->manager));
        $this->assertSame('2026-03-02 22:30:00', $visits->lastVisitBeforeToday($this->customer, $this->manager)?->format('Y-m-d H:i:s'), 'Der Bezugspunkt bleibt über den Tag stehen.');

        $this->assertNull($visits->lastVisitBeforeToday($this->customer, $this->colleague), 'Besuche gelten je Person.');
    }

    public function test_the_reference_falls_back_to_the_last_completed_order_then_ninety_days(): void {
        $report = $this->report($this->customer, $this->manager);
        $this->assertSame('default', $report->basis);
        $this->assertSame('2025-12-02', $report->since->format('Y-m-d'));

        DiaryEntry::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'completed_at' => '2026-02-10 12:00:00']);
        $report = $this->report($this->customer, $this->manager);
        $this->assertSame('order', $report->basis);
        $this->assertSame('2026-02-10 12:00:00', $report->since->format('Y-m-d H:i:s'));

        $order = DiaryEntry::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id]);
        $this->assertSame('order', $this->report($order, $this->manager)->basis, 'Gleiche Art (ohne Eintragsart).');

        app(SubjectVisits::class)->record($this->customer, $this->manager);
        Carbon::setTestNow('2026-03-04 09:00:00');
        $report = $this->report($this->customer, $this->manager);
        $this->assertSame('visit', $report->basis);
        $this->assertSame('2026-03-02 09:00:00', $report->since->format('Y-m-d H:i:s'));

        $days = $this->report($this->customer, $this->manager, '30');
        $this->assertSame(['days', '30', '2026-02-02'], [$days->basis, $days->choice, $days->since->format('Y-m-d')]);
        $this->assertSame('visit', $this->report($this->customer, $this->manager, '31')->choice);
        $this->assertSame('visit', $this->report($this->customer, $this->manager, ['7'])->choice);
    }

    /** Abnahme 3: „Neu seit“ zeigt nur, was die Person sehen darf; ein Auftrag ohne Leserecht erscheint nicht. */
    public function test_news_show_only_what_the_person_may_see(): void {
        $worker = $this->userWithRole(UserRole::User->value, attributes: ['name' => 'Carla Probe']);
        app(SubjectVisits::class)->record($this->customer, $worker);
        Carbon::setTestNow('2026-03-03 10:00:00');

        DiaryEntry::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'user_id' => $this->colleague->id, 'assigned_user_id' => $worker->id, 'title' => 'Zugewiesener Auftrag']);
        DiaryEntry::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'user_id' => $this->colleague->id, 'title' => 'Fremder Auftrag']);
        DiaryEntry::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'user_id' => $worker->id, 'title' => 'Eigener Auftrag']);

        $orders = $this->group($this->report($this->customer, $worker), 'orders');
        $this->assertSame([__('since_visit.order.created', ['order' => 'Zugewiesener Auftrag'])], $this->titles($orders));
        $this->assertSame(1, $orders?->total);

        $this->actingAs($worker)->get(route('party-notices.briefing', PartyNotices::partyParams($this->customer)))
            ->assertOk()
            ->assertSee('Zugewiesener Auftrag')
            ->assertDontSee('Fremder Auftrag')
            ->assertDontSee('Eigener Auftrag');

        // Mit diary.viewAny erscheint auch der fremde Auftrag.
        $all = $this->titles($this->group($this->report($this->customer, $this->manager), 'orders'));
        $this->assertContains(__('since_visit.order.created', ['order' => 'Fremder Auftrag']), $all);
    }

    public function test_mails_and_notes_of_others_are_grouped_and_own_ones_hidden(): void {
        app(SubjectVisits::class)->record($this->customer, $this->manager);
        Carbon::setTestNow('2026-03-03 10:00:00');
        $order = DiaryEntry::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'user_id' => $this->colleague->id]);
        $this->note($this->customer, $this->colleague, CommunicationNoteType::Email, 'Rückfrage zur Abrechnung');
        $this->note($order, $this->colleague, CommunicationNoteType::Call, 'Telefonat zum Liefertermin');
        $this->note($this->customer, $this->manager, CommunicationNoteType::Call, 'Eigene Gesprächsnotiz');

        $report = $this->report($this->customer, $this->manager);
        $this->assertSame(['Rückfrage zur Abrechnung'], $this->titles($this->group($report, 'mails')));
        $this->assertSame(['Telefonat zum Liefertermin'], $this->titles($this->group($report, 'notes')));
        $keys = array_map(static fn (SinceVisitGroup $group): string => $group->key, $report->groups);
        $this->assertSame($keys, array_values(array_unique($keys)));
        $this->assertLessThan(array_search('notes', $keys, true), array_search('orders', $keys, true), 'Aufträge stehen vor Notizen.');

        $this->actingAs($this->manager)->get(route('customers.show', $this->customer))
            ->assertOk()
            ->assertSee('data-since-visit-panel', false)
            ->assertSee('Rückfrage zur Abrechnung')
            ->assertSee('data-party-briefing-open', false);
        $this->actingAs($this->manager)->get(route('customers.show', ['customer' => $this->customer, 'news_since' => '7']))
            ->assertOk()
            ->assertSee('data-since-visit-basis="days"', false);

        $this->actingAs($this->manager)->get(route('diary.show', $order))
            ->assertOk()
            ->assertSee('data-since-visit-panel', false)
            ->assertSee('Telefonat zum Liefertermin');
    }

    public function test_without_news_the_panel_stays_away_unless_days_are_chosen(): void {
        app(SubjectVisits::class)->record($this->customer, $this->manager);
        Carbon::setTestNow('2026-03-03 10:00:00');

        $this->actingAs($this->manager)->get(route('customers.show', $this->customer))
            ->assertOk()
            ->assertDontSee('data-since-visit-panel', false)
            ->assertDontSee('data-party-briefing-open', false);
        $this->actingAs($this->manager)->get(route('customers.show', ['customer' => $this->customer, 'news_since' => '90']))
            ->assertOk()
            ->assertSee('data-since-visit-panel', false)
            ->assertSee(__('since_visit.empty'));
    }

    public function test_documents_portal_intakes_and_changes_of_others_appear(): void {
        app(SubjectVisits::class)->record($this->customer, $this->manager);
        Carbon::setTestNow('2026-03-03 10:00:00');
        Document::factory()->create([
            'organization_id' => $this->organization->id,
            'documentable_type' => MorphMap::alias(Customer::class),
            'documentable_id' => $this->customer->id,
            'title' => 'Vollmacht Probe',
            'created_by_user_id' => $this->colleague->id,
        ]);
        Document::factory()->create([
            'organization_id' => $this->organization->id,
            'documentable_type' => MorphMap::alias(Customer::class),
            'documentable_id' => $this->customer->id,
            'title' => 'Eigenes Dokument',
            'created_by_user_id' => $this->manager->id,
        ]);
        CustomerIntake::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'number' => 'KE-2026-0042', 'subject' => 'Belege März']);
        $this->actingAs($this->colleague);
        $this->customer->update(['name' => 'Musterbau Probe AG']);

        $report = $this->report($this->customer, $this->manager);
        $this->assertSame(['Vollmacht Probe'], $this->titles($this->group($report, 'documents')));
        $this->assertSame(['KE-2026-0042 · Belege März'], $this->titles($this->group($report, 'portal')));
        $this->assertSame(1, $this->group($report, 'activity')?->total);

        $own = $this->report($this->customer, $this->colleague, '7');
        $this->assertNull($this->group($own, 'activity'), 'Eigene Änderungen sind ausgeblendet.');
    }

    public function test_long_groups_are_collapsed(): void {
        $items = [];
        $group = new SinceVisitGroup('notes', 'Notizen', 'forum', 30, $items, SinceVisitGroup::COLLAPSE_FROM);
        $this->assertTrue($group->collapsed());
        $this->assertSame(SinceVisitGroup::COLLAPSE_FROM, $group->hiddenCount());
        $this->assertFalse((new SinceVisitGroup('notes', 'Notizen', 'forum', 30, [], SinceVisitGroup::COLLAPSE_FROM - 1))->collapsed());
    }
}
