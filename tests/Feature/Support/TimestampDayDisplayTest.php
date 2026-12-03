<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TimestampDayDisplayTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Enums\Claims\{ClaimSource, ClaimStatus};
use App\Enums\Isms\{IncidentSeverity, SecurityIncidentCategory};
use App\Enums\Privacy\DataSubjectRequestType;
use App\Mail\ExternalParticipantInvitedMail;
use App\Models\Claims\ClaimCase;
use App\Models\Communication\ExternalParticipant;
use App\Models\Customer\Customer;
use App\Models\Invoicing\Invoice;
use App\Models\Isms\IsmsSecurityIncident;
use App\Models\Platform\{Organization, User, UserGroup};
use App\Models\Privacy\DataSubjectRequest;
use App\Models\Project\Project;
use App\Services\Invoicing\Relations\InvoiceNode;
use App\Services\Isms\SecurityIncidentService;
use App\Services\Privacy\{DataProtectionPermissions, DataSubjectRequestService};
use App\Support\Tz;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Zeitstempel, die nur als Datum erscheinen, nennen den Ortstag (MVP-1951). Sommer: 10.07.2027, 22:30 Uhr UTC ist in
 * Berlin der 11.07., 00:30 Uhr. Winter: 31.12.2027, 23:30 Uhr UTC ist der 01.01.2028, 00:30 Uhr.
 */
final class TimestampDayDisplayTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string SUMMER = '2027-07-10 22:30:00';

    private const string WINTER = '2027-12-31 23:30:00';

    private User $admin;

    private Customer $customer;

    protected function setUp(): void {
        parent::setUp();
        $this->travelTo('2027-07-01 10:00:00');
        $this->setUpOrganization(['timezone' => 'Europe/Berlin']);
        $this->admin = $this->orgAdmin();
        $this->customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'currency' => 'EUR']);
    }

    protected function tearDown(): void {
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        parent::tearDown();
    }

    public function test_the_bounds_of_local_days(): void {
        $bounds = fn (string $from, string $to, ?Organization $organization = null): array => array_map(static fn (CarbonImmutable $at): string => $at->format('Y-m-d H:i:s e'), Tz::dayBounds(CarbonImmutable::parse($from), CarbonImmutable::parse($to), $organization));

        $this->assertSame(['2027-07-10 22:00:00 UTC', '2027-07-11 21:59:59 UTC'], $bounds('2027-07-11', '2027-07-11 23:59:59'));
        $this->assertSame(['2027-12-31 23:00:00 UTC', '2028-01-31 22:59:59 UTC'], $bounds('2028-01-01', '2028-01-31'));
        // Am Tag der Zeitumstellung hat der Ortstag 23 Stunden.
        $this->assertSame(['2027-03-27 23:00:00 UTC', '2027-03-28 21:59:59 UTC'], $bounds('2027-03-28', '2027-03-28'));
        $this->assertSame(['2027-07-11 04:00:00 UTC', '2027-07-12 03:59:59 UTC'], $bounds('2027-07-11', '2027-07-11', new Organization(['timezone' => 'America/New_York'])));
    }

    public function test_pages_show_the_local_day(): void {
        $group = UserGroup::create(['organization_id' => $this->organization->id, 'name' => 'Leitstelle', 'is_system' => false]);
        $group->members()->attach($this->admin->id, ['joined_at' => self::SUMMER]);
        // Der Beitritt stand bisher gar nicht da: Die Pivot-Spalte ist ein Text.
        $this->actingAs($this->admin)->get(route('admin.access.groups.show', $group))->assertOk()->assertSee('11.07.2027')->assertDontSee('10.07.2027');

        $this->customer->forceFill(['portal_settings' => ['enabled' => true, 'capabilities' => ['claims']]])->save();
        $portalUser = User::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id]);
        $this->claim(['reported_at' => self::WINTER, 'customer_id' => $this->customer->id]);
        $this->actingAs($portalUser, 'customer')->get(route('customer.claims.index'))->assertOk()->assertSee('01.01.2028')->assertDontSee('31.12.2027');
    }

    /** Die Ausgabe folgt der Zeitzone; ein reines Datum bleibt in jeder, wie es ist. */
    public function test_exports_name_the_local_day_and_dates_do_not_move(): void {
        $this->customer->forceFill(['created_at' => self::SUMMER, 'archived_at' => self::WINTER])->save();
        $csv = $this->actingAs($this->admin)->get(route('customers.export', ['status' => 'all', 'archived' => 1]))->assertOk()->streamedContent();
        $this->assertStringContainsString('2027-07-11', $csv);
        $this->assertStringNotContainsString('2027-07-10', $csv);

        $project = Project::factory()->create(['organization_id' => $this->organization->id, 'starts_on' => '2027-07-11']);
        $draft = Invoice::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'issued_on' => null]);
        $draft->forceFill(['created_at' => self::WINTER])->save();
        $issued = Invoice::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'issued_on' => '2027-07-11']);
        $this->assertSame('01.01.2028', InvoiceNode::of($draft->fresh())->date?->fdate());
        $this->assertSame('11.07.2027', InvoiceNode::of($issued->fresh())->date?->fdate());

        Tz::within('America/New_York', function () use ($draft, $issued, $project): void {
            $this->assertSame('31.12.2027', InvoiceNode::of($draft->fresh())->date?->fdate());
            $this->assertSame('11.07.2027', InvoiceNode::of($issued->fresh())->date?->fdate());
            $this->assertSame('11.07.2027', $project->fresh()?->starts_on?->fdate());
        });
    }

    /** In einer Mail zählt der Tag der Organisation, nicht der des Auslösers oder der Warteschlange. */
    public function test_a_mail_names_the_day_of_the_organization(): void {
        $participant = ExternalParticipant::factory()->create(['organization_id' => $this->organization->id, 'invited_by_user_id' => $this->admin->id, 'expires_at' => self::WINTER]);

        Tz::within('America/New_York', function () use ($participant): void {
            $html = (new ExternalParticipantInvitedMail($participant->fresh(), 'https://example.test/x'))->render();
            $this->assertStringContainsString('01.01.2028', $html);
            $this->assertStringNotContainsString('31.12.2027', $html);
        });
    }

    /** Die verlängerte Auskunftsfrist endet mit dem Ortstag; früher gespeicherte Fristen behalten ihren Tag. */
    public function test_the_access_request_deadline_keeps_its_day(): void {
        Mail::fake();
        config()->set('dataprotection.key', base64_encode(random_bytes(32)));
        DataProtectionPermissions::seedOrganization($this->organization);
        $officer = User::factory()->create(['organization_id' => $this->organization->id]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $officer->assignRole(DataProtectionPermissions::ROLE_DATENSCHUTZ);

        $this->travelTo(self::SUMMER);
        $dsr = app(DataSubjectRequestService::class)->open($this->organization, DataSubjectRequestType::Access, 'Erika Muster', 'Bitte Auskunft.', 'email', null, 'erika@example.test');
        $first = $dsr->deadlineDay($dsr->deadline_at);
        $this->assertSame(Tz::day(CarbonImmutable::parse((string) $dsr->deadline_at), $this->organization)->toDateString(), $first?->toDateString());
        $latest = $dsr->latestPossibleDeadline()?->toDateString();
        $this->assertSame($first?->addMonthsNoOverflow(2)->toDateString(), $latest);

        // Der letzte erlaubte Tag geht, der Tag danach nicht, der heutige Tag der Frist auch nicht.
        $extend = fn (string $day) => $this->actingAs($officer)->post(route('dataprotection.requests.extend', $dsr), ['deadline_at' => $day, 'extension_reason' => 'Umfangreiche Recherche']);
        $extend((string) $first?->toDateString())->assertSessionHasErrors('deadline_at');
        $extend((string) CarbonImmutable::parse((string) $latest)->addDay()->toDateString())->assertSessionHasErrors('deadline_at');
        $extend((string) $latest)->assertSessionHasNoErrors();

        $dsr = DataSubjectRequest::query()->findOrFail($dsr->id);
        $this->assertSame($latest, $dsr->deadlineDay($dsr->deadline_at)?->toDateString());
        $this->assertSame($latest . ' 23:59:59', $dsr->deadline_at->copy()->setTimezone('Europe/Berlin')->format('Y-m-d H:i:s'));
        $this->actingAs($officer)->get(route('dataprotection.requests.show', $dsr))->assertOk()->assertSee(CarbonImmutable::parse((string) $latest)->format('d.m.Y'));

        $dsr->forceFill(['deadline_at' => '2027-09-15 23:59:59'])->save();
        $this->assertSame('2027-09-15', $dsr->fresh()?->deadlineDay($dsr->fresh()->deadline_at)?->toDateString());
    }

    /** Das Fristfeld der Reklamation zeigt und speichert denselben Tag, auch westlich von UTC. */
    public function test_the_claim_deadline_field_round_trips(): void {
        foreach (['Europe/Berlin' => '2027-07-11', 'America/New_York' => '2027-07-10'] as $zone => $day) {
            $this->organization->update(['timezone' => $zone]);
            app()->instance('currentOrganization', $this->organization->fresh());
            $claim = $this->claim(['due_at' => self::SUMMER]);
            $base = ['title' => $claim->title, 'source' => ClaimSource::Internal->value, 'priority' => 'normal', 'severity' => 'minor'];

            $this->actingAs($this->admin->fresh())->get(route('claims.edit', $claim))->assertOk()->assertSee('value="' . $day . '"', false);
            $this->put(route('claims.update', $claim), $base + ['due_at' => $day])->assertSessionHasNoErrors();
            $this->assertSame(self::SUMMER, $claim->fresh()?->due_at?->toDateTimeString(), 'Unverändert behält die Frist ihre Uhrzeit.');

            $this->put(route('claims.update', $claim), $base + ['due_at' => '2027-07-20'])->assertSessionHasNoErrors();
            $this->assertSame('2027-07-20', $claim->fresh()?->due_at?->copy()->setTimezone($zone)->toDateString());
        }
    }

    /** Ohne Eingabe gilt der Ortstag; das Feld kennt nur Tage. */
    public function test_a_security_incident_is_detected_on_the_local_day(): void {
        $this->travelTo(self::SUMMER);
        $incident = app(SecurityIncidentService::class)->create($this->admin, ['title' => 'Phishing', 'category' => SecurityIncidentCategory::cases()[0]->value, 'severity' => IncidentSeverity::Low->value]);

        $this->assertSame('2027-07-11', IsmsSecurityIncident::query()->findOrFail($incident->id)->detected_at?->toDateString());
    }

    /** @param array<string, mixed> $attributes */
    private function claim(array $attributes): ClaimCase {
        return ClaimCase::create($attributes + [
            'organization_id' => $this->organization->id,
            'number' => 'RK-' . fake()->unique()->numerify('####'),
            'status' => ClaimStatus::Received->value,
            'source' => ClaimSource::Internal->value,
            'priority' => 'normal',
            'severity' => 'minor',
            'title' => 'Mangel',
            'reported_at' => '2027-07-01 10:00:00',
        ]);
    }
}
