<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : LocalDayFilterTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Enums\Claims\{ClaimSource, ClaimStatus};
use App\Enums\Sync\SyncCommandStatus;
use App\Models\Audit\AuditLog;
use App\Models\Claims\ClaimCase;
use App\Models\Customer\Customer;
use App\Models\Diary\DiaryEntry;
use App\Models\Integration\SyncCommand;
use App\Models\Platform\{PluginError, User};
use App\Models\Sales\Lead;
use App\Models\Tenders\TenderNotice;
use App\Models\Travel\PerDiemTrip;
use App\Plugins\Support\PluginHttpFactory;
use App\Services\Sales\LeadReport;
use App\Services\Search\Dto\SearchDomainFilters;
use App\Services\Tenders\TenderNoticeImporter;
use App\Services\UI\DateRangeContext;
use App\Support\Query\DateRange;
use App\Support\Tz;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\Support\FakeTenderNoticeHttpFactory;
use Tests\TestCase;
use ZipArchive;

/**
 * Zeitraum- und Tagesfilter auf Zeitstempeln meinen den Ortstag, den die Liste anzeigt (MVP-1959). Sommer: 10.07.2027,
 * 22:30 Uhr UTC ist in Berlin der 11.07., 00:30 Uhr. Winter: 31.12.2027, 23:30 Uhr UTC ist der 01.01.2028, 00:30 Uhr.
 */
final class LocalDayFilterTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string SUMMER = '2027-07-10 22:30:00';

    private const string WINTER = '2027-12-31 23:30:00';

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        $this->travelTo('2028-01-15 10:00:00');
        $this->setUpOrganization(['timezone' => 'Europe/Berlin']);
        $this->admin = $this->orgAdmin();
    }

    protected function tearDown(): void {
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        parent::tearDown();
    }

    /** Die gemeinsamen Bausteine: Zeitraum, globale Suche und Auftragsliste. */
    public function test_shared_filters_use_the_local_day(): void {
        foreach ([self::SUMMER => ['2027-07-10', '2027-07-11'], self::WINTER => ['2027-12-31', '2028-01-01']] as $at => [$utcDay, $localDay]) {
            $customer = Customer::factory()->create(['organization_id' => $this->organization->id]);
            $customer->forceFill(['created_at' => $at])->save();
            $order = DiaryEntry::factory()->create(['organization_id' => $this->organization->id, 'mode' => 'fixed', 'start_at' => $at, 'end_at' => CarbonImmutable::parse($at)->addHour()]);

            $range = function (string $day) use ($customer): bool {
                $query = Customer::query()->whereKey($customer->id);
                DateRange::whereTimestampBetween($query, 'created_at', $day, $day);

                return $query->exists();
            };
            $search = function (string $day) use ($customer): bool {
                $query = Customer::query()->whereKey($customer->id);
                (new SearchDomainFilters($day, $day))->range($query, 'created_at');

                return $query->exists();
            };
            $orders = fn (string $day): bool => DiaryEntry::query()->whereKey($order->id)->overlappingDateRange($day, $day)->exists();

            foreach ([$range, $search, $orders] as $i => $hit) {
                $this->assertTrue($hit($localDay), "Filter {$i}, {$localDay}");
                $this->assertFalse($hit($utcDay), "Filter {$i}, {$utcDay}");
            }
            // Westlich von UTC gehört derselbe Zeitpunkt zum Vortag.
            Tz::within('America/New_York', fn () => $this->assertTrue($range($utcDay)));
        }
    }

    /** Ein reines Datum wandert in keiner Zeitzone. */
    public function test_dates_stay_on_their_day(): void {
        $order = DiaryEntry::factory()->create(['organization_id' => $this->organization->id, 'mode' => 'deadline', 'start_at' => null, 'end_at' => null, 'due_date' => '2027-07-11']);

        foreach (['Europe/Berlin', 'America/New_York', 'Pacific/Auckland'] as $zone) {
            Tz::within($zone, function () use ($order, $zone): void {
                $hit = fn (string $day): bool => DiaryEntry::query()->whereKey($order->id)->overlappingDateRange($day, $day)->exists();
                $this->assertTrue($hit('2027-07-11'), $zone);
                $this->assertFalse($hit('2027-07-10'), $zone);
                $this->assertFalse($hit('2027-07-12'), $zone);
            });
        }
    }

    /** Listen über den Zeitraum im Seitenkopf. */
    public function test_lists_follow_the_local_day(): void {
        PerDiemTrip::factory()->create(['user_id' => $this->admin->id, 'organization_id' => $this->organization->id, 'location' => 'Nachtreise', 'started_at' => self::WINTER, 'ended_at' => '2028-01-01 08:00:00']);
        $this->travelTo(self::WINTER);
        $this->admin->audit('probe.night');
        $log = AuditLog::query()->where('event', 'probe.night')->firstOrFail();
        $this->travelTo('2028-01-15 10:00:00');

        $this->actingAs($this->admin);
        $range = fn (string $from, string $to) => app(DateRangeContext::class)->set(DateRangeContext::PRESET_CUSTOM, $from, $to);

        $range('2028-01-01', '2028-01-01');
        $this->get(route('per-diem-trips.index'))->assertOk()->assertSee('Nachtreise');
        $this->assertContains($log->id, $this->get(route('audit.index'))->assertOk()->viewData('logs')->pluck('id')->all());

        $range('2027-12-31', '2027-12-31');
        $this->get(route('per-diem-trips.index'))->assertOk()->assertDontSee('Nachtreise');
        $this->assertNotContains($log->id, $this->get(route('audit.index'))->assertOk()->viewData('logs')->pluck('id')->all());
    }

    /** Admin-Listen mit dem Zeitraum in der Adresse; eine unlesbare Eingabe lässt den Zeitraum der Kopfzeile stehen. */
    public function test_admin_lists_with_the_period_of_the_address(): void {
        $command = SyncCommand::query()->create(['organization_id' => $this->organization->id, 'user_id' => $this->admin->id, 'client_uuid' => (string) Str::uuid(), 'type' => 'night.probe', 'result_status' => SyncCommandStatus::Applied->value]);
        $command->forceFill(['created_at' => self::SUMMER])->save();
        PluginError::query()->create(['plugin_id' => 'probe', 'organization_id' => $this->organization->id, 'phase' => PluginError::PHASE_RUNTIME, 'message' => 'Nachtfehler', 'occurred_at' => self::SUMMER, 'acknowledged_at' => self::SUMMER]);

        foreach (['admin.offline-sync.index' => ['night.probe', ''], 'admin.plugin-errors.index' => ['Nachtfehler', 'acknowledged']] as $route => [$text, $status]) {
            $this->actingAs($this->admin);
            $list = fn (string $day): TestResponse => $this->get(route($route, ['from' => $day, 'to' => $day, 'status' => $status]))->assertOk();
            $this->assertStringContainsString($text, $this->rows($list('2027-07-11')), $route);
            $this->assertStringNotContainsString($text, $this->rows($list('2027-07-10')), $route);
            app(DateRangeContext::class)->set(DateRangeContext::PRESET_CUSTOM, '2027-07-11', '2027-07-11');
            $this->assertStringContainsString($text, $this->rows($list('kein-datum')), $route);
        }
    }

    /** Auswertungen zählen denselben Tag wie die Liste. */
    public function test_reports_count_the_local_day(): void {
        $lead = Lead::query()->create(['organization_id' => $this->organization->id, 'source' => 'web', 'company' => 'Nachtanfrage']);
        $lead->forceFill(['created_at' => self::WINTER])->save();
        $total = fn (string $day): int => app(LeadReport::class)->build((int) $this->organization->id, CarbonImmutable::parse($day), CarbonImmutable::parse($day))['totals']['total'];
        $this->assertSame(1, $total('2028-01-01'));
        $this->assertSame(0, $total('2027-12-31'));

        ClaimCase::create([
            'organization_id' => $this->organization->id, 'number' => 'RK-1', 'status' => ClaimStatus::Received->value, 'source' => ClaimSource::Internal->value,
            'priority' => 'normal', 'severity' => 'minor', 'title' => 'Mangel', 'reported_at' => self::WINTER,
        ]);
        $this->actingAs($this->admin);
        foreach (['2028-01-01' => true, '2027-12-31' => false] as $day => $expected) {
            app(DateRangeContext::class)->set(DateRangeContext::PRESET_CUSTOM, $day, $day);
            $this->assertSame($expected ? 1 : 0, $this->get(route('claims.reports.index'))->assertOk()->viewData('data')['total'], $day);
        }
    }

    /** Die Abgabefrist nennt den Tag der Bekanntmachung — für neue Abrufe wie für den Bestand. */
    public function test_the_tender_radar_keeps_the_day_of_the_source(): void {
        $path = (string) tempnam(sys_get_temp_dir(), 'notice-test-');
        $archive = new ZipArchive;
        $archive->open($path, ZipArchive::OVERWRITE);
        $archive->addFromString('releases.json', (string) json_encode(['releases' => [[
            'ocid' => 'ocds-mnwr74-nacht', 'id' => 'nacht', 'date' => '2028-01-10T09:00:00+01:00', 'tag' => ['tender'], 'buyer' => ['name' => 'Stadt Musterhausen'],
            'tender' => ['title' => 'Nachtfrist', 'procurementMethod' => 'open', 'tenderPeriod' => ['endDate' => '2028-02-01T00:30:00+01:00'], 'items' => []],
        ]]]));
        $archive->close();
        $zip = (string) file_get_contents($path);
        unlink($path);
        $this->app->instance(PluginHttpFactory::class, new FakeTenderNoticeHttpFactory([FakeTenderNoticeHttpFactory::zip($zip)]));

        app(TenderNoticeImporter::class)->importDay(CarbonImmutable::parse('2028-01-14'));
        $notice = TenderNotice::query()->firstOrFail();
        $this->assertSame('2028-01-31 23:30:00', $notice->submission_deadline?->format('Y-m-d H:i:s'));
        $this->assertSame('2028-02-01', $notice->deadlineDay()?->toDateString());

        // Altbestand: Die Uhrzeit der Quelle stand ohne Umrechnung in der Spalte.
        $notice->forceFill(['submission_deadline' => '2028-02-01 23:30:00', 'payload' => array_replace_recursive((array) $notice->payload, ['tender' => ['tenderPeriod' => ['endDate' => '2028-02-01T23:30:00+01:00']]])])->save();
        $this->assertSame('2028-02-01', $notice->refresh()->deadlineDay()?->toDateString());
    }

    /** Nur der Seiteninhalt; die Filterfelder nennen ihre Werte selbst. */
    private function rows(TestResponse $response): string {
        $html = (string) $response->getContent();

        return preg_match('~<tbody.*?</tbody>~s', $html, $body) === 1 ? $body[0] : '';
    }
}
