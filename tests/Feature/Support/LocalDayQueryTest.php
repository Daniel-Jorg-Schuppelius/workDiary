<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : LocalDayQueryTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Enums\Applications\JobApplicationStatus;
use App\Enums\Asset\AssetHealth;
use App\Enums\Document\DocumentStatus;
use App\Enums\Guarantee\{GuaranteeDirection, GuaranteeKind, GuaranteeStatus};
use App\Enums\Invoicing\IncomingEInvoiceStatus;
use App\Enums\Invoicing\{InvoiceStatus, RetentionKind, RetentionStatus};
use App\Enums\Safety\HazardAssessmentStatus;
use App\Enums\Warranty\{WarrantyBasis, WarrantySide};
use App\Models\Applications\JobApplication;
use App\Models\Asset\{Asset, MaintenancePlan};
use App\Models\Document\Document;
use App\Models\Fleet\DriverLicenseCheck;
use App\Models\Guarantee\Guarantee;
use App\Models\Invoicing\IncomingEInvoice;
use App\Models\Invoicing\{Invoice, InvoiceRetention};
use App\Models\Isms\{IsmsRisk, IsmsVulnerability};
use App\Models\Platform\{Organization, User};
use App\Models\Safety\{HazardAssessment, MedicalCheckup};
use App\Models\Training\{TrainingAssignment, TrainingCourse};
use App\Models\Warranty\WarrantyPeriod;
use App\Services\Applications\Retention\ApplicationsRetentionPolicies;
use App\Services\Asset\{AssetHealthService, AssetLifecycleService};
use App\Services\Billing\{DocumentFeedFilters, DocumentFeedQuery};
use App\Services\Billing\Sepa\PaymentProposalService;
use App\Services\Document\Retention\DocumentRetentionPolicies;
use App\Services\Fleet\DriverLicenseCheckService;
use App\Services\Notification\DeadlineScans\DeadlineScanOptions;
use App\Services\Notification\NotificationDispatcher;
use App\Services\Org\UserOffboardingService;
use App\Services\Retention\DeadlineScans\RetentionReleaseScan;
use App\Services\Retention\RetentionPolicy;
use App\Support\{MorphMap, Tz};
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Fristen in Abfragen nach dem Ortstag (MVP-1930). Gemessen um 22:30 Uhr UTC: In Berlin
 * ist dann schon der 11., in UTC noch der 10. Juli.
 */
final class LocalDayQueryTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string NIGHT = '2027-07-10 22:30:00';

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization(['timezone' => 'Europe/Berlin']);
        app()->instance('currentOrganization', $this->organization);
    }

    public function test_today_is_the_local_calendar_day(): void {
        $this->travelTo(self::NIGHT);

        $this->assertSame('2027-07-11 00:00:00 UTC', Tz::today()->format('Y-m-d H:i:s e'));
        $this->assertSame('2027-07-10', CarbonImmutable::today()->toDateString(), 'Genau das ist die Falle.');
        $this->assertSame('2027-07-10', Tz::today(new Organization(['timezone' => 'America/New_York']))->toDateString());
        // Passt zum Cast `date`: Tag gleich Tag, ganze Tage Abstand.
        $due = (new Invoice)->forceFill(['due_on' => '2027-07-13'])->due_on;
        $this->assertSame(2.0, (float) Tz::today()->diffInDays($due));
        $this->assertTrue(Tz::today()->equalTo((new Invoice)->forceFill(['due_on' => '2027-07-11'])->due_on));
    }

    /** Nachts um halb eins: Was gestern fällig war, ist überfällig; was heute fällig ist, nicht. */
    public function test_overdue_follows_the_local_day(): void {
        $org = $this->organization->id;
        $make = [
            'Schwachstelle' => fn (string $day) => IsmsVulnerability::factory()->create(['organization_id' => $org, 'due_on' => $day]),
            'Schulung' => fn (string $day) => TrainingAssignment::factory()->create(['organization_id' => $org, 'user_id' => User::factory()->user()->create(['organization_id' => $org])->id, 'training_course_id' => TrainingCourse::factory()->create(['organization_id' => $org])->id, 'due_at' => $day]),
            'Dokument' => fn (string $day) => Document::factory()->create(['organization_id' => $org, 'valid_until' => $day, 'status' => DocumentStatus::Active]),
            'Bürgschaft' => fn (string $day) => $this->guarantee(['expires_on' => $day]),
        ];
        $overdue = [
            'Schwachstelle' => fn () => IsmsVulnerability::query()->overdue(),
            'Schulung' => fn () => TrainingAssignment::query()->overdue(),
            'Dokument' => fn () => Document::query()->expired(),
            'Bürgschaft' => fn () => Guarantee::query()->pastExpiry(),
        ];
        foreach ($make as $name => $create) {
            $yesterday = $create('2027-07-10');
            $today = $create('2027-07-11');

            $this->travelTo('2027-07-10 12:00:00');
            $this->assertSame([], $overdue[$name]()->pluck('id')->all(), $name . ': am 10. mittags ist nichts vorbei');
            $this->travelTo(self::NIGHT);
            $this->assertSame([$yesterday->id], $overdue[$name]()->pluck('id')->all(), $name . ': am 11. nachts ist der 10. vorbei');
            $this->travelTo('2027-07-11 22:30:00');
            $this->assertSame([$yesterday->id, $today->id], $overdue[$name]()->orderBy('id')->pluck('id')->all(), $name . ': am 12. nachts beide');
        }
    }

    /** „Fällig“ (zu prüfen) gilt ab dem Tag selbst, auch kurz nach Mitternacht. */
    public function test_due_starts_with_the_local_day(): void {
        $org = $this->organization->id;
        HazardAssessment::factory()->create(['organization_id' => $org, 'review_due_on' => '2027-07-11', 'status' => HazardAssessmentStatus::Approved]);
        MedicalCheckup::factory()->create(['organization_id' => $org, 'next_due_on' => '2027-07-11']);
        IsmsRisk::factory()->create(['organization_id' => $org, 'review_due_on' => '2027-07-11']);
        $plan = MaintenancePlan::factory()->create(['organization_id' => $org, 'next_due_on' => '2027-07-11', 'tolerance_days' => 0, 'is_active' => true]);
        $due = fn (): array => [HazardAssessment::query()->reviewDue()->count(), MedicalCheckup::query()->due()->count(), IsmsRisk::query()->reviewDue()->count(), $plan->isDue()];

        $this->travelTo('2027-07-10 20:00:00');
        $this->assertSame([0, 0, 0, false], $due());
        $this->travelTo(self::NIGHT);
        $this->assertSame([1, 1, 1, true], $due());
    }

    public function test_the_document_feed_counts_overdue_by_the_local_day(): void {
        Invoice::factory()->create(['organization_id' => $this->organization->id, 'status' => InvoiceStatus::Issued, 'number' => 'RE-1', 'issued_on' => '2027-06-10', 'due_on' => '2027-07-10', 'subtotal' => '100.00', 'tax_amount' => '19.00', 'total' => '119.00']);
        $user = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $count = fn (): int => (int) (new DocumentFeedQuery(new DocumentFeedFilters(
            organizationId: $this->organization->id,
            userId: $user->id,
            from: CarbonImmutable::parse('2027-06-01'),
            to: CarbonImmutable::parse('2027-07-31'),
            sources: ['invoice' => true],
        )))->totals()[0]['overdueCount'];

        $this->travelTo('2027-07-10 21:30:00');
        $this->assertSame(0, $count());
        $this->travelTo(self::NIGHT);
        $this->assertSame(1, $count());
    }

    /** Der Austritt läuft um 00:10 Uhr Ortszeit (22:10 UTC): am Stichtag, nicht einen Tag später. */
    public function test_offboarding_runs_on_the_local_day(): void {
        $member = User::factory()->user()->create(['organization_id' => $this->organization->id, 'left_at' => '2027-07-11']);

        $this->travelTo('2027-07-10 21:50:00');
        $this->assertSame(0, app(UserOffboardingService::class)->runDue());
        $this->travelTo('2027-07-10 22:10:00');
        $this->assertSame(1, app(UserOffboardingService::class)->runDue());
        $this->assertTrue($member->fresh()?->isDeactivated());
    }

    /** „Aufbewahrung bis“: Am Tag selbst wird noch nichts zur Löschung vorgeschlagen. */
    public function test_retention_ends_after_the_last_day(): void {
        $user = User::factory()->user()->create(['organization_id' => $this->organization->id]);
        Document::factory()->create(['organization_id' => $this->organization->id, 'documentable_type' => MorphMap::alias(User::class), 'documentable_id' => $user->id, 'retention_until' => '2027-07-10']);
        JobApplication::query()->create(['organization_id' => $this->organization->id, 'candidate_name' => 'Erika Beispiel', 'email' => 'erika@example.test', 'source' => 'website', 'status' => JobApplicationStatus::Rejected, 'received_at' => '2027-01-10', 'retention_until' => '2027-07-10']);
        $count = fn (): array => array_map(
            fn (array $policies, string $area): int => collect($policies)->first(static fn (RetentionPolicy $policy): bool => $policy->area === $area)->overdueQuery->__invoke($this->organization, CarbonImmutable::now())->count(),
            [(new DocumentRetentionPolicies)->policies(), (new ApplicationsRetentionPolicies)->policies()],
            ['personnel_files', 'applications'],
        );

        $this->travelTo('2027-07-10 12:00:00');
        $this->assertSame([0, 0], $count());
        $this->travelTo(self::NIGHT);
        $this->assertSame([1, 1], $count());
    }

    /** Die Gewährleistung läuft an ihrem letzten Tag noch; erst danach gehört die Bürgschaft zurück. */
    public function test_a_guarantee_goes_back_after_the_warranty(): void {
        $warranty = WarrantyPeriod::query()->create([
            'organization_id' => $this->organization->id, 'side' => WarrantySide::Owed->value, 'basis' => WarrantyBasis::cases()[0]->value,
            'starts_on' => '2022-07-11', 'ends_on' => '2027-07-10',
        ]);
        $this->guarantee(['warranty_period_id' => $warranty->id]);

        $this->travelTo('2027-07-10 12:00:00');
        $this->assertSame(0, Guarantee::query()->returnDue()->count());
        $this->travelTo(self::NIGHT);
        $this->assertSame(1, Guarantee::query()->returnDue()->count());
    }

    /** Einbehalt: Am Freigabetag „fällig“, erst danach „überfällig“. */
    public function test_a_retention_is_overdue_only_after_its_day(): void {
        InvoiceRetention::query()->create([
            'organization_id' => $this->organization->id, 'invoice_id' => Invoice::factory()->create(['organization_id' => $this->organization->id])->id,
            'kind' => RetentionKind::Warranty->value, 'base_amount' => '1000.00', 'amount' => '50.00', 'currency' => 'EUR', 'due_on' => '2027-07-10', 'status' => RetentionStatus::Open->value,
        ]);
        $sent = [];
        $dispatcher = $this->createStub(NotificationDispatcher::class);
        $dispatcher->method('notify')->willReturnCallback(static function (...$args) use (&$sent): int {
            $sent[] = (string) ($args[3]['message_key'] ?? $args[3]['message'] ?? '');

            return 1;
        });
        $run = function () use ($dispatcher, &$sent): string {
            $sent = [];
            app(RetentionReleaseScan::class)->run($dispatcher, new DeadlineScanOptions(dueDays: 3, expiringDays: 14));

            return implode(',', $sent);
        };

        $this->travelTo('2027-07-10 12:00:00');
        $this->assertStringContainsString('retention_release_due', $run());
        $this->travelTo(self::NIGHT);
        $this->assertStringContainsString('retention_release_overdue', $run());
    }

    /** „Heute“ kommt als Parameter oder Vorgabewert in den Vergleich — auch dort gilt der Ortstag. */
    public function test_a_default_day_of_a_service_is_the_local_day(): void {
        $org = $this->organization->id;
        $asset = Asset::factory()->create(['organization_id' => $org, 'next_maintenance_on' => '2027-07-10', 'warranty_until' => '2027-07-10']);
        $license = new DriverLicenseCheck;
        $license->forceFill([
            'organization_id' => $org, 'user_id' => User::factory()->user()->create(['organization_id' => $org])->id,
            'checked_at' => '2027-01-10', 'next_due_on' => '2027-07-10',
        ])->save();
        $invoice = new IncomingEInvoice;
        $invoice->forceFill([
            'organization_id' => $org, 'status' => IncomingEInvoiceStatus::PaymentReleased, 'seller_name' => 'Lieferant GmbH',
            'issue_date' => '2027-07-03', 'due_date' => '2027-08-03', 'discount_days' => 7, 'discount_percent' => '2.00', 'currency' => 'EUR', 'amount_gross' => '100.00',
        ]);
        $state = fn (): array => [
            app(AssetHealthService::class)->resolve($asset),
            app(AssetLifecycleService::class)->warrantyExpired($asset),
            app(DriverLicenseCheckService::class)->isOverdue((int) $license->user_id),
            app(PaymentProposalService::class)->proposalFor($invoice)['amount'],
        ];

        $this->travelTo('2027-07-10 12:00:00');
        $this->assertSame([AssetHealth::Ok, false, false, 98.0], $state(), 'Am 10. selbst gilt alles noch.');
        $this->travelTo(self::NIGHT);
        $this->assertSame([AssetHealth::Degraded, true, true, 100.0], $state(), 'Am 11. nachts ist der 10. vorbei — kein Skonto mehr.');
    }

    /** @param array<string, mixed> $attributes */
    private function guarantee(array $attributes): Guarantee {
        return Guarantee::query()->create($attributes + [
            'organization_id' => $this->organization->id, 'direction' => GuaranteeDirection::Received->value, 'kind' => GuaranteeKind::Warranty->value,
            'reference' => 'BG-' . uniqid(), 'amount' => '1000.00', 'currency' => 'EUR', 'issuer_name' => 'Musterbank AG', 'status' => GuaranteeStatus::Active->value,
        ]);
    }
}
