<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ContactBirthdaysTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Contacts;

use App\Dashboard\Widgets\BirthdaysWidget;
use App\Enums\User\Permission;
use App\Models\Contacts\ContactArea;
use App\Models\Customer\Customer;
use App\Models\Platform\{Organization, User};
use App\Models\Supplier\Supplier;
use App\Services\Calendar\CalendarEventService;
use App\Services\Contacts\Calendar\BirthdayCalendarSource;
use App\Services\Contacts\{ContactAreas, ContactBirthdays};
use App\Services\Event\IcsFeedService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Geburtstage (Feature 217, MVP-2067): nur mit Schalter, nur lesbare Parteien
 * der eigenen Organisation, ohne Jahr, Woche nach Ortstag, 29. Februar.
 */
class ContactBirthdaysTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization(['timezone' => 'Europe/Berlin']);
        $this->admin = $this->orgAdmin();
        app(ContactAreas::class)->setBirthdays($this->organization, true);
    }

    public function test_week_lists_customers_and_contact_persons_without_year(): void {
        $this->travelTo(CarbonImmutable::parse('2027-03-03 10:00', 'UTC'));
        $this->customer('Clara Kundin', '1970-03-05');
        $this->customer('Muster GmbH', null, [['name' => 'Paul Partner', 'email' => 'paul@example.test', 'birth_date' => '1985-03-01']]);
        $this->customer('Später GmbH', null, [['name' => 'Nora Nächste', 'birth_date' => '1985-03-09']]);
        $this->customer('Archiv KG', '1970-03-04', [], ['archived_at' => now()]);

        $rows = $this->weekFor($this->admin);

        $this->assertSame([['2027-03-01', 'Paul Partner', 'Muster GmbH'], ['2027-03-05', 'Clara Kundin', 'Clara Kundin']], $rows);

        $html = (string) app(BirthdaysWidget::class)->render($this->admin)->render();
        $this->assertStringContainsString('Paul Partner', $html);
        $this->assertStringContainsString('Clara Kundin', $html);
        $this->assertStringNotContainsString('1985', $html);
        $this->assertStringNotContainsString('1970', $html);
        $this->assertStringContainsString('from=2027-03-01', $html);
    }

    public function test_leap_day_birthdays_fall_on_28_february_outside_leap_years(): void {
        $this->customer('Schalt GmbH', null, [['name' => 'Lea Schalttag', 'birth_date' => '1996-02-29']]);

        $this->travelTo(CarbonImmutable::parse('2027-02-25 10:00', 'UTC'));
        $this->assertSame([['2027-02-28', 'Lea Schalttag', 'Schalt GmbH']], $this->weekFor($this->admin));

        $this->travelTo(CarbonImmutable::parse('2028-03-01 10:00', 'UTC'));
        $this->assertSame([['2028-02-29', 'Lea Schalttag', 'Schalt GmbH']], $this->weekFor($this->admin));
    }

    public function test_week_follows_the_local_day_of_the_organization(): void {
        // 23:30 UTC am Sonntag ist in Berlin schon Montag, 00:30.
        $this->travelTo(CarbonImmutable::parse('2027-02-28 23:30', 'UTC'));

        [$from, $to] = ContactBirthdays::thisWeek($this->organization);

        $this->assertSame('2027-03-01', $from->toDateString());
        $this->assertSame('2027-03-07', $to->toDateString());
    }

    public function test_readers_see_only_parties_they_may_read(): void {
        $this->travelTo(CarbonImmutable::parse('2027-03-03 10:00', 'UTC'));
        $this->customer('Clara Kundin', '1970-03-05');
        Supplier::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Liefer AG', 'contact_persons' => [
            ['name' => 'Lars Lieferant', 'email' => 'lars@example.test', 'birth_date' => '1990-03-04'],
        ]]);

        $supplierReader = $this->member([Permission::SupplierViewAny]);
        $this->assertSame([['2027-03-04', 'Lars Lieferant', 'Liefer AG']], $this->weekFor($supplierReader));

        $nobody = $this->member([]);
        $this->assertSame([], $this->weekFor($nobody));
        $this->assertFalse(app(BirthdaysWidget::class)->availableFor($nobody));
        $this->assertSame([], app(BirthdayCalendarSource::class)->events(CarbonImmutable::parse('2027-03-01'), CarbonImmutable::parse('2027-03-08'), $nobody, false, null));
    }

    public function test_other_organizations_never_appear(): void {
        $this->travelTo(CarbonImmutable::parse('2027-03-03 10:00', 'UTC'));
        $other = Organization::factory()->create();
        app(ContactAreas::class)->setBirthdays($other, true);
        Customer::factory()->create(['organization_id' => $other->id, 'name' => 'Fremd GmbH', 'birth_date' => '1970-03-05']);
        $this->customer('Clara Kundin', '1970-03-05');

        $this->assertSame([['2027-03-05', 'Clara Kundin', 'Clara Kundin']], $this->weekFor($this->admin));
    }

    public function test_calendar_shows_birthdays_without_year_and_keeps_them_out_of_the_feed(): void {
        $this->customer('Muster GmbH', null, [['name' => 'Paul Partner', 'birth_date' => '1985-03-01']]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $source = app(BirthdayCalendarSource::class);

        $events = $source->events(CarbonImmutable::parse('2027-02-22'), CarbonImmutable::parse('2027-03-07'), $this->admin, false, null);

        $this->assertCount(1, $events);
        $this->assertSame('2027-03-01', $events[0]['start']);
        $this->assertFalse($events[0]['feed']);
        $this->assertStringContainsString('Paul Partner', $events[0]['title']);
        $this->assertStringNotContainsString('1985', $events[0]['title']);
        // In der Ansicht einer anderen Person stehen keine Geburtstage.
        $this->assertSame([], $source->events(CarbonImmutable::parse('2027-02-22'), CarbonImmutable::parse('2027-03-07'), $this->admin, false, $this->admin->id));

        $this->travelTo(CarbonImmutable::parse('2027-02-25 10:00', 'UTC'));
        $calendar = app(CalendarEventService::class)->moduleEvents(now()->subDays(30), now()->addDays(180), $this->admin);
        $this->assertContains('birthday-', array_map(static fn (array $event): string => substr((string) $event['id'], 0, 9), $calendar));
        $this->assertStringNotContainsString('Paul Partner', app(IcsFeedService::class)->feedForUser($this->admin));
    }

    public function test_switching_off_hides_everything_and_purges_the_dates(): void {
        $this->travelTo(CarbonImmutable::parse('2027-03-03 10:00', 'UTC'));
        $clara = $this->customer('Clara Kundin', '1970-03-05', [['name' => 'Paul Partner', 'email' => 'paul@example.test', 'birth_date' => '1985-03-01']]);
        $other = Organization::factory()->create();
        $foreign = Customer::factory()->create(['organization_id' => $other->id, 'name' => 'Fremd GmbH', 'birth_date' => '1970-03-05']);

        $this->actingAs($this->admin)->post(route('admin.contact-areas.birthdays'), ['enabled' => '0'])->assertRedirect();

        $this->assertFalse(app(ContactAreas::class)->birthdaysEnabled($this->organization->fresh()));
        $clara->refresh();
        $this->assertNull($clara->birth_date);
        $this->assertNull($clara->contact_persons[0]['birth_date'] ?? null);
        $this->assertSame('paul@example.test', $clara->contact_persons[0]['email'] ?? null);
        $this->assertSame('1970-03-05', $foreign->fresh()?->birth_date?->toDateString());
        $this->assertSame([], $this->weekFor($this->admin));
        $this->assertFalse(app(BirthdaysWidget::class)->availableFor($this->admin));
    }

    public function test_customer_form_offers_the_birth_date_only_with_the_switch(): void {
        $customer = $this->customer('Clara Kundin', null);

        $this->actingAs($this->admin)->get(route('customers.edit', $customer))
            ->assertOk()->assertSee('name="birth_date"', false)->assertSee(__('contact_areas.help.birth_date'));

        // Über die Seite abschalten: Jede Anfrage bindet die Organisation neu.
        $this->actingAs($this->admin)->post(route('admin.contact-areas.birthdays'), ['enabled' => '0'])->assertRedirect();
        $this->actingAs($this->admin)->get(route('customers.edit', $customer))
            ->assertOk()->assertDontSee('name="birth_date"', false)->assertDontSee('[birth_date]', false);

        $this->actingAs($this->admin)->patch(route('customers.update', $customer), [
            'name' => 'Clara Kundin',
            'birth_date' => '1970-03-05',
            'contact_persons' => [['name' => 'Paul Partner', 'email' => 'paul@example.test', 'birth_date' => '1985-03-01']],
        ])->assertSessionHasNoErrors();
        $customer->refresh();
        $this->assertNull($customer->birth_date);
        $this->assertNull($customer->contact_persons[0]['birth_date'] ?? null);
    }

    public function test_birth_date_in_the_future_is_rejected(): void {
        $this->travelTo(CarbonImmutable::parse('2027-03-03 10:00', 'UTC'));
        $customer = $this->customer('Clara Kundin', null);

        $this->actingAs($this->admin)->patch(route('customers.update', $customer), [
            'name' => 'Clara Kundin',
            'birth_date' => '2027-03-04',
            'contact_persons' => [['name' => 'Paul Partner', 'email' => 'paul@example.test', 'birth_date' => '2030-01-01']],
        ])->assertSessionHasErrors(['birth_date', 'contact_persons.0.birth_date']);

        $this->actingAs($this->admin)->patch(route('customers.update', $customer), [
            'name' => 'Clara Kundin',
            'birth_date' => '1970-03-05',
        ])->assertSessionHasNoErrors();
        $this->assertSame('1970-03-05', $customer->fresh()?->birth_date?->toDateString());
    }

    public function test_area_admin_page_manages_the_catalog(): void {
        $this->actingAs($this->admin)->get(route('admin.contact-areas.index'))->assertOk()->assertSee(__('contact_areas.birthdays.title'));
        $this->actingAs($this->member([Permission::CustomerViewAny]))->get(route('admin.contact-areas.index'))->assertForbidden();

        $this->actingAs($this->admin)->post(route('admin.contact-areas.store'), ['key' => 'payroll', 'label' => 'Lohn'])->assertSessionHasNoErrors();
        $area = ContactArea::query()->where('key', 'payroll')->firstOrFail();
        $this->assertSame($this->organization->id, (int) $area->organization_id);
        $this->actingAs($this->admin)->get(route('admin.contact-areas.edit', $area))->assertOk()->assertSee('Lohn');

        $this->actingAs($this->admin)->post(route('admin.contact-areas.store'), ['key' => 'payroll', 'label' => 'Doppelt'])->assertSessionHasErrors('key');
        $this->actingAs($this->admin)->post(route('admin.contact-areas.store'), ['key' => 'Nicht gültig', 'label' => 'X'])->assertSessionHasErrors('key');
        $this->actingAs($this->admin)->patch(route('admin.contact-areas.update', $area), ['label' => 'Lohnbuchhaltung', 'sort_order' => 5])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('admin.contact-areas.toggle', $area))->assertRedirect();

        $area->refresh();
        $this->assertSame('Lohnbuchhaltung', $area->label);
        $this->assertSame('payroll', $area->key);
        $this->assertFalse($area->is_active);

        $foreign = ContactArea::factory()->create(['organization_id' => Organization::factory()->create()->id, 'key' => 'fremd', 'label' => 'Fremd']);
        $this->actingAs($this->admin)->post(route('admin.contact-areas.toggle', $foreign))->assertNotFound();
    }

    /** @return list<array{0: string, 1: string, 2: string}> */
    private function weekFor(User $viewer): array {
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $viewer->unsetRelation('roles')->unsetRelation('permissions');
        [$from, $to] = ContactBirthdays::thisWeek($this->organization);

        return array_map(
            static fn (array $row): array => [$row['date'], $row['name'], $row['party']],
            app(ContactBirthdays::class)->between($this->organization, $viewer, $from, $to),
        );
    }

    /** @param list<Permission> $permissions */
    private function member(array $permissions): User {
        $user = User::factory()->create(['organization_id' => $this->organization->id]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        if ($permissions !== []) {
            $user->givePermissionTo(array_map(static fn (Permission $p): string => $p->value, $permissions));
        }
        $user->unsetRelation('permissions');

        return $user;
    }

    /**
     * @param list<array<string, mixed>> $persons
     * @param array<string, mixed>       $attributes
     */
    private function customer(string $name, ?string $birthDate, array $persons = [], array $attributes = []): Customer {
        return Customer::factory()->create([
            'organization_id' => $this->organization->id,
            'name' => $name,
            'birth_date' => $birthDate,
            'contact_persons' => $persons,
            ...$attributes,
        ]);
    }
}
