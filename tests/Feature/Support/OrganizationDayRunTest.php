<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrganizationDayRunTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Console\Concerns\IteratesOrganizations;
use App\Enums\Event\ParticipantStatus;
use App\Enums\Invoicing\{InvoiceScheduleStatus, InvoiceStatus, RetentionKind, RetentionStatus};
use App\Enums\Isms\NormConformityStatus;
use App\Models\Asset\{Asset, MaintenancePlan};
use App\Models\Audit\AuditLog;
use App\Models\Calendar\{Event, EventParticipant};
use App\Models\Customer\Customer;
use App\Models\Document\Document;
use App\Models\Fleet\Vehicle;
use App\Models\Invoicing\{Invoice, InvoiceRetention, InvoiceSchedule};
use App\Models\Isms\{IsmsCertificate, IsmsNormStatus, IsmsScope, IsmsVulnerability};
use App\Models\Platform\{Organization, User};
use App\Models\Travel\TravelLog;
use App\Notifications\Event\CertificateExpiryNotification;
use App\Services\Document\Retention\DocumentRetentionPolicies;
use App\Services\Event\CertificateService;
use App\Services\Invoicing\RecurringInvoiceService;
use App\Services\Notification\NotificationDispatcher;
use App\Services\Org\UserOffboardingService;
use App\Services\Retention\RetentionPolicy;
use App\Services\Travel\TravelLogService;
use App\Support\{MorphMap, Tz};
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Tests\TestCase;

/**
 * Läufe über alle Organisationen nehmen den Ortstag der jeweiligen Organisation (MVP-1942). Gemessen im Winter um
 * 11:30 Uhr UTC am 10. Dezember: In Auckland ist es schon der 11. (00:30 Uhr), in Berlin und New York noch der 10.
 * Im Sommer dasselbe um 04:30 Uhr UTC am 11. Juli: In New York ist es der 11. (00:30), in Honolulu noch der 10.
 */
final class OrganizationDayRunTest extends TestCase {
    use RefreshDatabase;

    private const string WINTER = '2027-12-10 11:30:00';

    private Organization $berlin;

    private Organization $auckland;

    private Organization $newYork;

    protected function setUp(): void {
        parent::setUp();
        $this->travelTo('2027-12-01 12:00:00');
        $this->berlin = Organization::factory()->create(['timezone' => 'Europe/Berlin']);
        $this->auckland = Organization::factory()->create(['timezone' => 'Pacific/Auckland']);
        $this->newYork = Organization::factory()->create(['timezone' => 'America/New_York']);
    }

    /** @return list<Organization> */
    private function organizations(): array {
        return [$this->berlin, $this->auckland, $this->newYork];
    }

    /**
     * Fristen-Lauf mit Mitschrift: Organisation und Titel jeder Meldung.
     *
     * @return list<array{0: int, 1: string}>
     */
    private function scan(): array {
        $sent = [];
        $dispatcher = $this->createStub(NotificationDispatcher::class);
        $dispatcher->method('notify')->willReturnCallback(static function (mixed $event, Model $subject, mixed $affected, array $payload) use (&$sent): int {
            $sent[] = [(int) $subject->getAttribute('organization_id'), $subject->getMorphClass() . ':' . ($payload['message_key'] ?? $payload['title_key'] ?? '')];

            return 1;
        });
        $this->app->instance(NotificationDispatcher::class, $dispatcher);
        $this->artisan('notifications:scan-deadlines')->assertSuccessful();

        return $sent;
    }

    public function test_a_pass_sets_the_zone_and_takes_it_back(): void {
        $this->travelTo(self::WINTER);

        $this->assertNull(Tz::zone());
        $this->assertSame(['2027-12-11', '2027-12-10'], Tz::within('Pacific/Auckland', static fn (): array => [
            Tz::today()->toDateString(), Tz::within('America/New_York', static fn (): string => Tz::today()->toDateString()),
        ]));
        $this->assertNull(Tz::zone());
        $this->assertSame('2027-12-11', Tz::latestToday()->toDateString());
        try {
            Tz::within('Pacific/Auckland', static fn () => throw new \RuntimeException('x'));
        } catch (\RuntimeException) {
        }
        $this->assertNull(Tz::zone(), 'Auch nach einem Fehler.');
    }

    /** Befund zur Schleife: {@see IteratesOrganizations::forEachOrganization()} bindet die Organisation, Tz nimmt sie. */
    public function test_the_organization_loop_already_binds_its_day(): void {
        $this->travelTo(self::WINTER);
        $command = new class extends Command {
            use IteratesOrganizations;

            /** @var array<int, string> */
            public array $days = [];

            protected $signature = 'test:organization-day {--organization=}';

            public function handle(): int {
                return $this->forEachOrganization(function (Organization $organization): void {
                    $this->days[(int) $organization->id] = Tz::today()->toDateString() . ' ' . Tz::now()->format('H:i');
                });
            }
        };
        $command->setLaravel($this->app);
        $command->run(new ArrayInput([]), new NullOutput);

        $this->assertSame([
            (int) $this->berlin->id => '2027-12-10 12:30',
            (int) $this->auckland->id => '2027-12-11 00:30',
            (int) $this->newYork->id => '2027-12-10 06:30',
        ], $command->days);
    }

    /** Überfällig seit dem 10.: gemeldet wird nur, wo der 11. begonnen hat — und je Organisation genau einmal. */
    public function test_the_deadline_scan_follows_each_organization(): void {
        foreach ($this->organizations() as $organization) {
            IsmsVulnerability::factory()->create(['organization_id' => $organization->id, 'due_on' => '2027-12-10']);
            InvoiceRetention::query()->create([
                'organization_id' => $organization->id, 'invoice_id' => Invoice::factory()->create(['organization_id' => $organization->id, 'customer_id' => Customer::factory()->create(['organization_id' => $organization->id])->id, 'status' => InvoiceStatus::Issued])->id,
                'kind' => RetentionKind::Warranty->value, 'base_amount' => '1000.00', 'amount' => '50.00', 'currency' => 'EUR', 'due_on' => '2027-12-10', 'status' => RetentionStatus::Open->value,
            ]);
        }
        $of = static fn (array $sent, string $class, string $key = ''): array => array_values(array_map(
            static fn (array $row): int => $row[0],
            array_filter($sent, static fn (array $row): bool => str_starts_with($row[1], MorphMap::alias($class) . ':') && str_contains($row[1], $key)),
        ));

        $this->travelTo(self::WINTER);
        $sent = $this->scan();
        $this->assertSame([(int) $this->auckland->id], $of($sent, IsmsVulnerability::class));
        $this->assertSame([(int) $this->auckland->id], $of($sent, InvoiceRetention::class, 'overdue'));
        $this->assertEqualsCanonicalizing([(int) $this->berlin->id, (int) $this->newYork->id], $of($sent, InvoiceRetention::class, '_due'));

        $this->travelTo('2027-12-11 12:00:00');
        $ids = array_map(static fn (Organization $organization): int => (int) $organization->id, $this->organizations());
        $this->assertEqualsCanonicalizing($ids, $of($this->scan(), IsmsVulnerability::class), 'Am Mittag des 11. UTC alle, jede einmal.');
    }

    /** Sommer, westlich von UTC: Der Lauf meldet New York, Honolulu erst fünf Stunden später. */
    public function test_the_deadline_scan_west_of_utc(): void {
        $this->travelTo('2027-07-01 12:00:00');
        $honolulu = Organization::factory()->create(['timezone' => 'Pacific/Honolulu']);
        foreach ([$this->newYork, $honolulu] as $organization) {
            IsmsVulnerability::factory()->create(['organization_id' => $organization->id, 'due_on' => '2027-07-10']);
        }
        $organizations = static fn (array $sent): array => array_values(array_unique(array_map(static fn (array $row): int => $row[0], array_filter($sent, static fn (array $row): bool => str_starts_with($row[1], MorphMap::alias(IsmsVulnerability::class) . ':')))));

        $this->travelTo('2027-07-11 04:30:00');
        $this->assertSame([(int) $this->newYork->id], $organizations($this->scan()));
        $this->travelTo('2027-07-11 10:30:00');
        $this->assertEqualsCanonicalizing([(int) $this->newYork->id, (int) $honolulu->id], $organizations($this->scan()));
    }

    /** Der automatische Verfall im Scan (ohne Meldung) hält sich ebenso an den Tag der Organisation. */
    public function test_a_certificate_expires_on_the_day_of_its_organization(): void {
        $statuses = [];
        foreach ($this->organizations() as $organization) {
            $status = IsmsNormStatus::factory()->create(['organization_id' => $organization->id, 'isms_scope_id' => IsmsScope::factory()->create(['organization_id' => $organization->id])->id, 'status' => NormConformityStatus::Certified]);
            IsmsCertificate::factory()->create(['organization_id' => $organization->id, 'isms_norm_status_id' => $status->id, 'valid_from' => '2024-12-11', 'valid_until' => '2027-12-10']);
            $statuses[(int) $organization->id] = $status;
        }

        $this->travelTo(self::WINTER);
        $this->scan();

        $expired = array_keys(array_filter($statuses, static fn (IsmsNormStatus $status): bool => $status->refresh()->status === NormConformityStatus::CertificateExpired));
        $this->assertSame([(int) $this->auckland->id], $expired);
    }

    public function test_recurring_invoices_run_on_the_day_of_the_organization(): void {
        foreach ($this->organizations() as $organization) {
            $schedule = InvoiceSchedule::query()->create([
                'organization_id' => $organization->id, 'customer_id' => Customer::factory()->create(['organization_id' => $organization->id])->id, 'title' => 'Wartung',
                'interval_unit' => InvoiceSchedule::UNIT_MONTH, 'interval_count' => 1, 'billing_period_mode' => InvoiceSchedule::MODE_PREVIOUS,
                'next_run_on' => '2027-12-11', 'status' => InvoiceScheduleStatus::Active,
            ]);
            $schedule->items()->create(['organization_id' => $organization->id, 'position' => 1, 'description' => 'Wartung', 'quantity' => '1.000', 'unit' => 'pausch.', 'unit_price' => '250.0000']);
        }
        $service = app(RecurringInvoiceService::class);

        $this->travelTo(self::WINTER);
        $this->assertSame(1, $service->generateDue()['created']);
        $this->assertSame([(int) $this->auckland->id], Invoice::query()->pluck('organization_id')->map(intval(...))->all());
        $this->assertSame('2027-12-11', InvoiceSchedule::query()->where('organization_id', $this->auckland->id)->sole()->last_run_on?->toDateString());

        $this->travelTo('2027-12-10 23:30:00'); // Berlin 00:30 am 11., New York noch der 10.
        $this->assertSame(1, $service->generateDue()['created']);
        $this->travelTo('2027-12-11 05:30:00');
        $this->assertSame(1, $service->generateDue()['created']);
    }

    public function test_offboarding_logbook_and_retention_follow_the_organization(): void {
        $leaving = $trips = [];
        foreach ($this->organizations() as $organization) {
            $id = (int) $organization->id;
            $leaving[$id] = User::factory()->user()->create(['organization_id' => $id, 'left_at' => '2027-12-11']);
            $driver = User::factory()->user()->create(['organization_id' => $id]);
            $trips[$id] = TravelLog::factory()->create([
                'organization_id' => $id, 'user_id' => $driver->id, 'vehicle_id' => Vehicle::factory()->create(['organization_id' => $id, 'logbook_mode' => true])->id,
                'date' => '2027-12-10', 'started_at' => '2027-12-10 08:00:00', 'ended_at' => '2027-12-10 09:00:00',
            ]);
            Document::factory()->create(['organization_id' => $id, 'documentable_type' => MorphMap::alias(User::class), 'documentable_id' => $driver->id, 'retention_until' => '2027-12-10']);
        }

        $this->travelTo(self::WINTER);
        $this->assertSame(1, app(UserOffboardingService::class)->runDue());
        $this->assertSame(1, app(TravelLogService::class)->lockDue());
        $policy = collect((new DocumentRetentionPolicies)->policies())->sole(static fn (RetentionPolicy $policy): bool => $policy->area === 'personnel_files');
        $due = array_map(fn (Organization $organization): int => $policy->overdueQuery->__invoke($organization, CarbonImmutable::now())->count(), $this->organizations());

        $this->assertSame([0, 1, 0], $due);
        $this->assertTrue($leaving[(int) $this->auckland->id]->fresh()?->isDeactivated());
        $this->assertFalse($leaving[(int) $this->berlin->id]->fresh()?->isDeactivated());
        $this->assertNotNull($trips[(int) $this->auckland->id]->fresh()?->locked_at);
        $this->assertNull($trips[(int) $this->newYork->id]->fresh()?->locked_at);
    }

    /** Wartungspläne und Zertifikate: Die Vorauswahl ist weit, entschieden wird je Organisation. */
    public function test_maintenance_and_certificates_follow_the_organization(): void {
        Notification::fake();
        config(['events.certificate.expiry_warning_days' => [7]]);
        $users = [];
        foreach ($this->organizations() as $organization) {
            $id = (int) $organization->id;
            $asset = Asset::factory()->create(['organization_id' => $id]);
            MaintenancePlan::factory()->create(['organization_id' => $id, 'asset_id' => $asset->id, 'subject_id' => $asset->id, 'next_due_on' => '2027-12-11', 'tolerance_days' => 0, 'is_active' => true]);
            $users[$id] = User::factory()->user()->create(['organization_id' => $id]);
            $pivot = new EventParticipant;
            $pivot->forceFill([
                'organization_id' => $id, 'event_id' => Event::factory()->create(['organization_id' => $id])->id, 'user_id' => $users[$id]->id,
                'status' => ParticipantStatus::Attended, 'certificate_issued_at' => '2026-12-18', 'certificate_expires_at' => '2027-12-18',
            ])->save();
        }

        $this->travelTo(self::WINTER);
        $this->artisan('maintenance:scan-due')->assertSuccessful();
        $this->assertSame([(int) $this->auckland->id], AuditLog::query()->where('event', 'maintenance_plan.due_detected')->pluck('organization_id')->map(intval(...))->all());

        $this->assertSame(1, app(CertificateService::class)->notifyExpiring());
        Notification::assertSentTo($users[(int) $this->auckland->id], CertificateExpiryNotification::class);
        Notification::assertNotSentTo($users[(int) $this->berlin->id], CertificateExpiryNotification::class);
    }
}
