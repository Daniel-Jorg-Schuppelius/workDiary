<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : KnowledgeReadingDeadlineTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Knowledge;

use App\Enums\Knowledge\KnowledgeAudienceKind;
use App\Enums\User\Permission;
use App\Models\Knowledge\{KnowledgePage, KnowledgePageAssignment, KnowledgePageReminder, KnowledgeSpace};
use App\Models\Platform\User;
use App\Notifications\GenericEventNotification;
use App\Services\Knowledge\Pages\{KnowledgePageService, KnowledgeReadingReminderService, KnowledgeReadingService};
use App\Services\Knowledge\Pages\WorkQueue\{KnowledgeReadingOverdueWorkItemSource, KnowledgeReadingWorkItemSource};
use App\Services\Privacy\SubjectData\KnowledgeRecordsSection;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\{BuildsPolicyActors, WithOrganization};
use Tests\TestCase;

/**
 * Pflichtlektüre mit Frist (Feature 191, MVP-2077): Fälligkeit nach dem
 * Ortstag der Organisation, eine Erinnerung je Fassung, Überfälliges im
 * Arbeitsvorrat und in der Liste der Verantwortlichen.
 */
final class KnowledgeReadingDeadlineTest extends TestCase {
    use BuildsPolicyActors;
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    private KnowledgeSpace $space;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization(['timezone' => 'Europe/Berlin']);
        $this->actAsTeam($this->organization);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->space = KnowledgeSpace::factory()->create(['organization_id' => $this->organization->id]);
    }

    public function test_due_date_follows_the_local_day_of_the_organization(): void {
        // 23:30 UTC ist in Berlin schon der 2. Dezember.
        $this->travelTo(CarbonImmutable::parse('2026-12-01 23:30:00', 'UTC'));
        $page = $this->approvedPage('Kassenregeln');
        $reader = $this->actorIn($this->organization, [Permission::KnowledgePageViewAny]);

        $this->actingAs($this->admin)
            ->post(route('knowledge.pages.assignments.store', $page), ['kind' => 'all', 'due_days' => '7'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('knowledge_page_assignments', ['knowledge_page_id' => $page->id, 'due_days' => 7]);

        $readings = app(KnowledgeReadingService::class);
        $this->assertSame('2026-12-09', $readings->openFor($reader)[0]['due_on']?->toDateString());

        // Letzter Tag der Frist, 23:30 Ortszeit: noch nicht überfällig.
        $this->travelTo(CarbonImmutable::parse('2026-12-09 22:30:00', 'UTC'));
        $this->assertFalse($readings->openFor($reader)[0]['overdue']);
        $this->assertSame([], $readings->overdueFor($this->admin));

        // Eine Stunde später ist in Berlin der 10. Dezember.
        $this->travelTo(CarbonImmutable::parse('2026-12-09 23:30:00', 'UTC'));
        $this->assertTrue($readings->openFor($reader)[0]['overdue']);
        $overdue = collect($readings->overdueFor($this->admin));
        $this->assertTrue($overdue->contains(static fn (array $row): bool => $row['user']->id === $reader->id));
        $this->assertSame(['2026-12-09'], $overdue->map(static fn (array $row): string => $row['due_on']->toDateString())->unique()->values()->all());
        $this->actingAs($this->admin)->get(route('knowledge.readings.overdue'))->assertOk()->assertSee($reader->name)->assertSee('Kassenregeln');
    }

    public function test_deadline_restarts_with_the_approval_of_a_new_version(): void {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00', 'UTC'));
        $page = $this->approvedPage('Lagerregeln');
        $reader = $this->actorIn($this->organization, [Permission::KnowledgePageViewAny]);
        app(KnowledgeReadingService::class)->assign($page, $this->admin, KnowledgeAudienceKind::User, null, null, (int) $reader->id, false, 5);

        $this->travelTo(CarbonImmutable::parse('2026-12-10 10:00:00', 'UTC'));
        $readings = app(KnowledgeReadingService::class);
        $this->assertTrue($readings->openFor($reader)[0]['overdue']);

        $service = app(KnowledgePageService::class);
        $service->update($page, $this->admin, ['title' => 'Lagerregeln', 'body' => 'Fassung zwei'], 1);
        $service->approve($page->refresh(), $this->admin);

        $open = $readings->openFor($reader);
        $this->assertSame('2026-12-15', $open[0]['due_on']?->toDateString());
        $this->assertFalse($open[0]['overdue']);
    }

    public function test_earliest_deadline_wins_and_an_unchanged_deadline_is_kept(): void {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00', 'UTC'));
        $page = $this->approvedPage('Datenschutz');
        $reader = $this->actorIn($this->organization, [Permission::KnowledgePageViewAny]);
        $readings = app(KnowledgeReadingService::class);
        $readings->assign($page, $this->admin, KnowledgeAudienceKind::All, null, null, null, false, 30);
        $readings->assign($page, $this->admin, KnowledgeAudienceKind::User, null, null, (int) $reader->id, false, 10);

        $this->assertSame('2026-12-11', $readings->openFor($reader)[0]['due_on']?->toDateString());

        // Erneut zuordnen ohne Frist lässt die bestehende stehen, eine neue ändert sie.
        $all = $readings->assign($page, $this->admin, KnowledgeAudienceKind::All, null, null, null, false);
        $this->assertSame(30, $all->due_days);
        $readings->assign($page, $this->admin, KnowledgeAudienceKind::All, null, null, null, false, 3);
        $this->assertSame(3, KnowledgePageAssignment::query()->whereKey($all->id)->value('due_days'));
        $this->assertSame('2026-12-04', $readings->openFor($reader)[0]['due_on']?->toDateString());
    }

    public function test_deadline_input_is_validated(): void {
        $page = $this->approvedPage('Brandschutz');

        $this->actingAs($this->admin)
            ->post(route('knowledge.pages.assignments.store', $page), ['kind' => 'all', 'due_days' => '0'])
            ->assertSessionHasErrors('due_days');
        $this->actingAs($this->admin)
            ->post(route('knowledge.pages.assignments.store', $page), ['kind' => 'all', 'due_days' => (string) (KnowledgePageAssignment::MAX_DUE_DAYS + 1)])
            ->assertSessionHasErrors('due_days');
        $this->actingAs($this->admin)
            ->post(route('knowledge.pages.assignments.store', $page), ['kind' => 'all', 'due_days' => ''])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('knowledge_page_assignments', ['knowledge_page_id' => $page->id, 'due_days' => null]);
    }

    public function test_reminder_goes_out_once_per_version_on_the_due_day(): void {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00:00', 'UTC'));
        $page = $this->approvedPage('Hygieneplan');
        $late = $this->actorIn($this->organization, [Permission::KnowledgePageViewAny]);
        $diligent = $this->actorIn($this->organization, [Permission::KnowledgePageViewAny]);
        $readings = app(KnowledgeReadingService::class);
        $readings->assign($page, $this->admin, KnowledgeAudienceKind::User, null, null, (int) $late->id, false, 3);
        $readings->assign($page, $this->admin, KnowledgeAudienceKind::User, null, null, (int) $diligent->id, false, 3);
        $readings->confirm($page, $diligent);
        $reminders = app(KnowledgeReadingReminderService::class);
        Notification::fake();

        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'UTC'));
        $this->assertSame(0, $reminders->remind($this->organization));

        // Fälligkeitstag: genau eine Meldung an die Person, die noch nicht bestätigt hat.
        $this->travelTo(CarbonImmutable::parse('2026-12-04 09:00:00', 'UTC'));
        $this->assertSame(1, $reminders->remind($this->organization));
        Notification::assertSentToTimes($late, GenericEventNotification::class, 1);
        Notification::assertNotSentTo($diligent, GenericEventNotification::class);
        $this->assertDatabaseHas('knowledge_page_reminders', ['knowledge_page_id' => $page->id, 'user_id' => $late->id, 'version' => 1, 'due_on' => '2026-12-04']);

        // Derselbe Tag und die Folgetage melden nicht erneut.
        $this->assertSame(0, $reminders->remind($this->organization));
        $this->travelTo(CarbonImmutable::parse('2026-12-06 09:00:00', 'UTC'));
        $this->assertSame(0, $reminders->remind($this->organization));
        Notification::assertSentToTimes($late, GenericEventNotification::class, 1);

        // Eine neue Fassung ist eine neue Pflicht: am neuen Fälligkeitstag wieder je einmal.
        $service = app(KnowledgePageService::class);
        $service->update($page, $this->admin, ['title' => 'Hygieneplan', 'body' => 'Fassung zwei'], 1);
        $service->approve($page->refresh(), $this->admin);
        $this->travelTo(CarbonImmutable::parse('2026-12-09 09:00:00', 'UTC'));
        $this->assertSame(2, $reminders->remind($this->organization));
        $this->assertSame(2, KnowledgePageReminder::query()->where('version', 2)->count());
        Notification::assertSentToTimes($late, GenericEventNotification::class, 2);
        Notification::assertSentToTimes($diligent, GenericEventNotification::class, 1);

        $this->artisan('knowledge-pages:remind-readings')->assertSuccessful();
        $this->assertSame(3, KnowledgePageReminder::query()->count());
    }

    public function test_reminder_skips_pages_without_deadline_or_not_valid(): void {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00:00', 'UTC'));
        $free = $this->approvedPage('Ohne Frist');
        $outdated = $this->approvedPage('Veraltet');
        $reader = $this->actorIn($this->organization, [Permission::KnowledgePageViewAny]);
        $readings = app(KnowledgeReadingService::class);
        $readings->assign($free, $this->admin, KnowledgeAudienceKind::User, null, null, (int) $reader->id, false);
        $readings->assign($outdated, $this->admin, KnowledgeAudienceKind::User, null, null, (int) $reader->id, false, 1);
        app(KnowledgePageService::class)->markOutdated($outdated);

        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'UTC'));
        Notification::fake();
        $this->assertSame(0, app(KnowledgeReadingReminderService::class)->remind($this->organization));
        Notification::assertNothingSent();
    }

    public function test_work_queue_shows_own_overdue_reading_only_with_the_right(): void {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00:00', 'UTC'));
        $page = $this->approvedPage('Notfallnummern');
        $reader = $this->actorIn($this->organization, [Permission::KnowledgePageViewAny]);
        $withoutRight = $this->actorIn($this->organization);
        app(KnowledgeReadingService::class)->assign($page, $this->admin, KnowledgeAudienceKind::All, null, null, null, false, 2);

        $overdue = app(KnowledgeReadingOverdueWorkItemSource::class);
        $open = app(KnowledgeReadingWorkItemSource::class);
        $this->assertSame([], iterator_to_array($overdue->items($reader, $this->organization), false));
        $this->assertCount(1, iterator_to_array($open->items($reader, $this->organization), false));

        $this->travelTo(CarbonImmutable::parse('2026-12-05 09:00:00', 'UTC'));
        $items = iterator_to_array($overdue->items($reader, $this->organization), false);
        $this->assertCount(1, $items);
        $this->assertStringContainsString('Notfallnummern', $items[0]->title);
        $this->assertSame('2026-12-03', $items[0]->dueAt?->toDateString());
        // Überfälliges steht nur einmal im Vorrat, nicht zusätzlich als offene Lektüre.
        $this->assertSame([], iterator_to_array($open->items($reader, $this->organization), false));

        $this->assertTrue($overdue->available($reader));
        $this->assertFalse($overdue->available($withoutRight));
    }

    public function test_overdue_list_shows_only_pages_the_viewer_may_manage(): void {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00:00', 'UTC'));
        $page = $this->approvedPage('Reisekosten');
        $reader = $this->actorIn($this->organization, [Permission::KnowledgePageViewAny]);
        app(KnowledgeReadingService::class)->assign($page, $this->admin, KnowledgeAudienceKind::All, null, null, null, false, 1);

        $this->travelTo(CarbonImmutable::parse('2026-12-05 09:00:00', 'UTC'));
        $this->assertSame([], app(KnowledgeReadingService::class)->overdueFor($reader));
        $this->actingAs($reader)->get(route('knowledge.readings.overdue'))->assertOk()->assertDontSee('Reisekosten');

        $manager = $this->actorIn($this->organization, [Permission::KnowledgePageViewAny, Permission::KnowledgePageManage]);
        $rows = collect(app(KnowledgeReadingService::class)->overdueFor($manager));
        $this->assertTrue($rows->contains(static fn (array $row): bool => $row['user']->id === $reader->id));
        $this->assertSame(['Reisekosten'], $rows->map(static fn (array $row): string => $row['page']->title)->unique()->values()->all());
        $this->actingAs($manager)->get(route('knowledge.readings.overdue'))->assertOk()->assertSee('Reisekosten')->assertSee($reader->name);

        $this->actingAs($this->actorIn($this->organization))->get(route('knowledge.readings.overdue'))->assertForbidden();
    }

    public function test_reminders_appear_in_the_subject_access_report(): void {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00:00', 'UTC'));
        $page = $this->approvedPage('Arbeitsschutz');
        $reader = $this->actorIn($this->organization, [Permission::KnowledgePageViewAny]);
        app(KnowledgeReadingService::class)->assign($page, $this->admin, KnowledgeAudienceKind::User, null, null, (int) $reader->id, false, 1);
        $this->travelTo(CarbonImmutable::parse('2026-12-02 09:00:00', 'UTC'));
        app(KnowledgeReadingReminderService::class)->remind($this->organization);

        $section = app(KnowledgeRecordsSection::class)->build($reader);
        $rows = $section['lists'][__('knowledge_pages.privacy.reminders')] ?? [];
        $this->assertCount(1, $rows);
        $this->assertSame('Arbeitsschutz', $rows[0]['page']);
        $this->assertContains('knowledge_page_reminders', array_column($section['families'], 'table'));
    }

    private function approvedPage(string $title): KnowledgePage {
        $service = app(KnowledgePageService::class);
        $page = $service->create($this->space, null, null, $this->admin, ['title' => $title, 'body' => 'Fassung eins']);

        return $service->approve($page, $this->admin);
    }
}
