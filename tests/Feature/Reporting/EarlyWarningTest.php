<?php
/*
 * Created on   : Fri Sep 25 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : EarlyWarningTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Dashboard\Widgets\EarlyWarningsWidget;
use App\Enums\Reporting\{ReportTargetMetric, ReportTargetScope};
use App\Enums\User\{Permission, UserRole};
use App\Models\Asset\{Asset, AssetDefect};
use App\Models\Classification\Classification;
use App\Models\Customer\Customer;
use App\Models\Platform\{Organization, User};
use App\Models\Project\Project;
use App\Models\Reporting\ReportTarget;
use App\Models\Time\TimeEntry;
use App\Services\Reporting\Contracts\EarlyWarningSource;
use App\Services\Reporting\Dto\EarlyWarning;
use App\Services\Reporting\EarlyWarningService;
use App\Services\Reselling\EarlyWarnings\ResaleUnbilledWarningSource;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** MVP-889: Frühwarnungen mit Handlungsempfehlung. */
class EarlyWarningTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $this->travelTo(CarbonImmutable::parse('2026-06-15 12:00'));
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
    }

    public function test_recurring_asset_defects_warn_and_notify_once(): void {
        $asset = Asset::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Hebebühne 2']);
        foreach (['2026-06-10', '2026-03-01', '2026-01-10'] as $at) {
            AssetDefect::factory()->create(['organization_id' => $this->organization->id, 'asset_id' => $asset->id, 'reported_by_user_id' => $this->admin->id, 'reported_at' => $at]);
        }

        $warnings = app(EarlyWarningService::class)->collect($this->organization);
        $this->assertSame(['asset_defects'], array_map(static fn ($w): string => $w->kind, $warnings));
        $this->assertSame('Hebebühne 2', $warnings[0]->params['name']);

        $this->artisan('notifications:scan-deadlines')->assertExitCode(0);
        $this->artisan('notifications:scan-deadlines')->assertExitCode(0);
        $notifications = $this->admin->notifications()->get()->filter(static fn ($n): bool => ($n->data['event'] ?? null) === 'report.warning');
        $this->assertCount(1, $notifications);
        $this->assertStringContainsString('Hebebühne 2', (string) $notifications->first()?->data['title']);
    }

    public function test_customer_rework_warns_only_against_a_configured_target(): void {
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Nacharbeit GmbH']);
        $project = Project::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $customer->id, 'is_default' => false]);
        $reason = Classification::query()->create(['organization_id' => $this->organization->id, 'domain' => 'rework_reason', 'code' => 'fehler', 'label' => 'Fehler', 'active' => true]);
        foreach ([['2026-06-01', null], ['2026-06-02', $reason->id]] as [$date, $rework]) {
            TimeEntry::query()->create(['organization_id' => $this->organization->id, 'project_id' => $project->id, 'user_id' => $this->admin->id, 'date' => $date, 'minutes' => 60, 'billable' => $rework === null, 'internal_rate' => 50, 'rework_reason_classification_id' => $rework]);
        }
        $service = app(EarlyWarningService::class);

        $this->assertSame([], $service->collect($this->organization));

        ReportTarget::query()->create(['organization_id' => $this->organization->id, 'metric' => ReportTargetMetric::ReworkShare->value, 'scope' => ReportTargetScope::Org->value, 'target_value' => 10]);
        $warnings = $service->collect($this->organization);

        $this->assertSame(['customer_rework'], array_map(static fn ($w): string => $w->kind, $warnings));
        $this->assertSame('Nacharbeit GmbH', $warnings[0]->params['name']);
        $this->assertSame(50.0, $warnings[0]->params['actual']);
    }

    public function test_widget_lists_warnings_with_recommendation(): void {
        $asset = Asset::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Kompressor']);
        foreach (['2026-06-10', '2026-05-01', '2026-04-01'] as $at) {
            AssetDefect::factory()->create(['organization_id' => $this->organization->id, 'asset_id' => $asset->id, 'reported_by_user_id' => $this->admin->id, 'reported_at' => $at]);
        }
        $this->actingAs($this->admin);

        $html = (string) app(EarlyWarningsWidget::class)->render($this->admin);

        $this->assertStringContainsString('Kompressor', $html);
        $this->assertStringContainsString(__('reporting.warning.asset_defects.recommendation'), $html);
    }

    public function test_the_reselling_source_demands_the_reselling_read_right(): void {
        $this->assertSame(Permission::ResellingView->value, app(ResaleUnbilledWarningSource::class)->requiredAbility());
    }

    public function test_a_viewer_without_the_module_right_does_not_collect_its_warnings(): void {
        $this->fakeResellingSource();
        $without = $this->teamLead(reselling: false);
        $with = $this->teamLead(reselling: true);
        $service = app(EarlyWarningService::class);
        $kinds = static fn (array $warnings): array => array_map(static fn (EarlyWarning $w): string => $w->kind, $warnings);

        $this->assertTrue($without->can(Permission::ReportView->value));
        $this->assertFalse($without->can(Permission::ResellingView->value));

        $this->assertSame([], $kinds($service->collect($this->organization, $without)));
        $this->assertSame(['resale_unbilled'], $kinds($service->collect($this->organization, $with)));
        $this->assertSame(['resale_unbilled'], $kinds($service->collect($this->organization, $this->admin)));

        // Ohne Betrachter (Fristenscan) alle, jede Warnung mit dem Recht ihrer Quelle.
        $all = $service->collect($this->organization);
        $this->assertSame(['resale_unbilled'], $kinds($all));
        $this->assertSame(Permission::ResellingView->value, $all[0]->requiredAbility);
    }

    public function test_the_cache_is_shared_per_organization_but_filtered_per_viewer(): void {
        $source = $this->fakeResellingSource();
        $without = $this->teamLead(reselling: false);
        $with = $this->teamLead(reselling: true);
        $service = app(EarlyWarningService::class);

        $seen = $service->cached($this->organization, $with);
        $this->assertSame(['resale_unbilled'], array_column($seen, 'kind'));
        $this->assertArrayNotHasKey('ability', $seen[0]);
        $this->assertSame([], $service->cached($this->organization, $without));
        $this->assertSame(['resale_unbilled'], array_column($service->cached($this->organization, $this->admin), 'kind'));
        $this->assertSame(1, $source->calls);

        $this->actingAs($without);
        $this->assertStringNotContainsString('Abo Beispiel GmbH', (string) app(EarlyWarningsWidget::class)->render($without));
        $this->actingAs($with);
        $this->assertStringContainsString('Abo Beispiel GmbH', (string) app(EarlyWarningsWidget::class)->render($with));
        $this->assertSame(1, $source->calls);
    }

    public function test_the_notification_reaches_only_holders_of_the_module_right(): void {
        $this->fakeResellingSource();
        $without = $this->teamLead(reselling: false);
        $with = $this->teamLead(reselling: true);

        $this->artisan('notifications:scan-deadlines')->assertExitCode(0);

        $warned = static fn (User $user): int => $user->notifications()->get()
            ->filter(static fn ($n): bool => ($n->data['event'] ?? null) === 'report.warning')->count();
        $this->assertSame(0, $warned($without));
        $this->assertSame(1, $warned($with));
        $this->assertSame(1, $warned($this->admin));
    }

    private function teamLead(bool $reselling): User {
        $user = $this->userWithRole(UserRole::Teamleitung->value);
        if ($reselling) {
            app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
            $user->givePermissionTo(Permission::ResellingView->value);
        }

        return $user;
    }

    /** Quelle mit dem Leserecht des Resellings, die genau eine Warnung liefert und ihre Aufrufe zählt. */
    private function fakeResellingSource(): EarlyWarningSource {
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Abo Beispiel GmbH']);
        $source = new class($customer) implements EarlyWarningSource {
            public int $calls = 0;

            public function __construct(private readonly Customer $subject) {}

            public function key(): string {
                return 'resale_unbilled';
            }

            public function requiredAbility(): ?string {
                return Permission::ResellingView->value;
            }

            public function warnings(Organization $organization): array {
                $this->calls++;

                return [new EarlyWarning(
                    kind: 'resale_unbilled',
                    subject: $this->subject,
                    title: 'reporting.warning.resale_unbilled.title',
                    detail: 'reporting.warning.resale_unbilled.detail',
                    recommendation: 'reporting.warning.resale_unbilled.recommendation',
                    params: ['name' => (string) $this->subject->name, 'count' => 2, 'days' => 120],
                )];
            }
        };
        $this->app->instance(ResaleUnbilledWarningSource::class, $source);

        return $source;
    }
}
