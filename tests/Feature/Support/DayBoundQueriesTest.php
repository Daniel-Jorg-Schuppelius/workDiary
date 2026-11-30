<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DayBoundQueriesTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Enums\Notification\NotificationEvent;
use App\Enums\Shift\ScheduledShiftStatus;
use App\Models\Article\MetalQuotation;
use App\Models\Domain\{DomainProjection, DomainProviderConnection};
use App\Models\Notification\NotificationDispatchLog;
use App\Models\Platform\User;
use App\Models\Sales\Lead;
use App\Models\Schedule\ScheduledShift;
use App\Services\Domain\DeadlineScans\DomainExpiryScan;
use App\Services\Domain\DomainReportService;
use App\Services\Notification\DeadlineScans\DeadlineScanOptions;
use App\Services\Notification\NotificationDispatcher;
use App\Services\Sales\LeadReport;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * MVP-1880: Zeitraumgrenzen ohne Uhrzeit dürfen den Randtag nicht verlieren —
 * weder der letzte Tag an einer Zeitstempel-Spalte noch „heute“ an einer
 * DATE-Spalte; Suche nach einem Tag trifft beide Speicherformen.
 */
final class DayBoundQueriesTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization(['timezone' => 'UTC']);
        $this->travelTo('2026-10-14 10:30:00');
    }

    /** Leitungssicht und Monatsbericht reichen den letzten Tag als Datum ohne Uhrzeit herein. */
    public function test_lead_report_counts_leads_of_the_last_day_when_the_bound_has_no_time(): void {
        $this->lead('2026-10-01 00:00:00');
        $this->lead('2026-10-13 16:45:00');
        $this->lead('2026-10-14 00:00:00');

        $from = CarbonImmutable::parse('2026-10-01');
        $lastDayWithoutTime = CarbonImmutable::parse('2026-10-13');

        $this->assertSame(2, app(LeadReport::class)->build((int) $this->organization->id, $from, $lastDayWithoutTime)['totals']['total']);
        // Die Berichtsseite reicht das Tagesende herein: dieselbe Menge.
        $this->assertSame(2, app(LeadReport::class)->build((int) $this->organization->id, $from, $lastDayWithoutTime->endOfDay())['totals']['total']);
    }

    /** Eine Domain, die heute abläuft, zählt zu „läuft in N Tagen ab“ und wird gemeldet. */
    public function test_a_domain_expiring_today_is_within_the_expiry_window(): void {
        $this->orgAdmin();
        $connection = DomainProviderConnection::factory()->create(['organization_id' => $this->organization->id]);
        $today = $this->domain($connection, 'heute.example', '2026-10-14');
        $this->domain($connection, 'gestern.example', '2026-10-13');
        $edge = $this->domain($connection, 'rand.example', '2026-11-13');
        $this->domain($connection, 'danach.example', '2026-11-14');

        $this->assertSame(2, app(DomainReportService::class)->expiryCorridors((int) $this->organization->id)[30]);

        app(DomainExpiryScan::class)->run(app(NotificationDispatcher::class), new DeadlineScanOptions(7, 30));
        $logged = NotificationDispatchLog::query()->where('event', NotificationEvent::DomainExpiring->value)->pluck('subject_id')->map('intval')->all();
        $this->assertEqualsCanonicalizing([$today->id, $edge->id], $logged);
    }

    /** Der `date`-Cast speichert `Y-m-d 00:00:00`; die zweite Notierung desselben Tages muss die erste finden. */
    public function test_a_second_metal_quotation_of_the_same_day_replaces_the_first(): void {
        $admin = $this->orgAdmin();
        app()->instance('currentOrganization', $this->organization);

        foreach (['8.10', '8.45'] as $price) {
            $this->actingAs($admin)
                ->post(route('supplier-catalogs.metal-quotations.store'), ['metal' => 'CU', 'price_per_kg' => $price, 'quoted_at' => '2026-10-13'])
                ->assertRedirect()
                ->assertSessionHas('success');
        }

        $quotation = MetalQuotation::query()->where('organization_id', $this->organization->id)->sole();
        $this->assertSame('8.4500', $quotation->price_per_kg?->getAmount());
        $this->assertSame('2026-10-13', $quotation->quoted_at?->toDateString());
    }

    /** `date:Y-m-d` speichert ein Zeitobjekt mit Uhrzeit: der Import muss die Schicht trotzdem wiederfinden. */
    public function test_schedule_import_updates_a_shift_stored_with_a_time_part(): void {
        Storage::fake('local');
        $admin = $this->orgAdmin();
        $worker = User::factory()->user()->create(['organization_id' => $this->organization->id, 'name' => 'Uta Tester']);
        app()->instance('currentOrganization', $this->organization);
        ScheduledShift::query()->create([
            'organization_id' => $this->organization->id, 'user_id' => $worker->id,
            'date' => CarbonImmutable::parse('2026-10-20'), 'start_time' => '06:00', 'end_time' => '14:00',
            'status' => ScheduledShiftStatus::Draft, 'created_by' => $admin->id, 'updated_by' => $admin->id,
        ]);
        $csv = UploadedFile::fake()->createWithContent('plan.csv', "Datum;Mitarbeiter;Von;Bis\n2026-10-20;Uta Tester;08:00;16:00\n2026-10-21;Uta Tester;08:00;16:00\n");

        $this->actingAs($admin)->post(route('schedule.import.preview'), ['file' => $csv])->assertOk();
        $this->actingAs($admin)
            ->post(route('schedule.import.confirm'), ['map' => ['date', 'user', 'start_time', 'end_time']])
            ->assertRedirect()
            ->assertSessionHas('success');

        $shifts = ScheduledShift::query()->where('user_id', $worker->id)->orderBy('id')->get();
        $this->assertSame(['2026-10-20', '2026-10-21'], $shifts->map(fn (ScheduledShift $shift): string => $shift->date->toDateString())->all());
        $this->assertStringStartsWith('08:00', (string) $shifts[0]->start_time);
    }

    private function lead(string $createdAt): void {
        $lead = Lead::query()->create([
            'organization_id' => $this->organization->id, 'company' => 'Muster GmbH', 'source' => 'referral', 'status' => 'new',
        ]);
        $lead->forceFill(['created_at' => $createdAt])->saveQuietly();
    }

    private function domain(DomainProviderConnection $connection, string $name, string $expiresOn): DomainProjection {
        return DomainProjection::factory()->create([
            'organization_id' => $this->organization->id, 'connection_id' => $connection->id, 'external_domain' => $name,
            'domain_hash' => DomainProjection::hashFor($name), 'status' => 'ACTIVE', 'renewal_mode' => 'AUTORENEW', 'synced_at' => now(),
            'expiration_at' => $expiresOn, 'failure_at' => null,
        ]);
    }
}
