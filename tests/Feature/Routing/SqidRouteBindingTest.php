<?php
/*
 * Created on   : Wed May 27 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SqidRouteBindingTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Routing;

use App\Models\Customer\Customer;
use App\Models\Integration\PendingExternalConflict;
use App\Models\Platform\User;
use App\Models\Procedure\ProcedureStepRun;
use App\Models\Time\Attendance;
use App\Services\TimeApproval\TimeCorrectionService;
use App\Support\{MorphMap, SqidEncoder};
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

class SqidRouteBindingTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    public function test_customer_show_works_with_sqid(): void {
        $this->setUpOrganization();
        $user = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $customer = Customer::factory()->create([
            'organization_id' => $this->organization->id,
            'created_by' => $user->id,
        ]);

        $sqid = $customer->sqid;
        $this->assertNotEmpty($sqid);
        $this->assertGreaterThanOrEqual(10, strlen($sqid));

        $this->actingAs($user)
            ->get("/customers/{$sqid}")
            ->assertOk();
    }

    public function test_customer_show_with_numeric_id_returns_404(): void {
        $this->setUpOrganization();
        $user = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $customer = Customer::factory()->create([
            'organization_id' => $this->organization->id,
            'created_by' => $user->id,
        ]);

        $this->actingAs($user)
            ->get("/customers/{$customer->id}")
            ->assertNotFound();
    }

    public function test_customer_show_with_cross_model_sqid_returns_404(): void {
        $this->setUpOrganization();
        $user = User::factory()->admin()->create(['organization_id' => $this->organization->id]);

        // Sqid eines anderen Modells (User) darf nicht für Customer auflösen.
        $foreignSqid = app(SqidEncoder::class)->encode(User::class, 1);

        $this->actingAs($user)
            ->get("/customers/{$foreignSqid}")
            ->assertNotFound();
    }

    /** MVP-1955: Adressen aus Mails und Benachrichtigungen, die noch die Nummer tragen, öffnen weiter. */
    public function test_old_numeric_links_of_marked_models_still_open(): void {
        $this->setUpOrganization();
        $user = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $request = app(TimeCorrectionService::class)->createDraft($user, CarbonImmutable::parse('2026-06-01'), 'Stempelung vergessen.', [[
            'target_type' => MorphMap::alias(Attendance::class), 'target_id' => null, 'action' => 'create', 'before' => null,
            'after' => [
                'organization_id' => $this->organization->id, 'user_id' => $user->id, 'date' => '2026-06-01',
                'started_at' => '2026-06-01 08:00:00', 'ended_at' => '2026-06-01 16:00:00',
            ],
        ]], $user);

        $link = route('corrections.show', $request);
        $this->assertStringEndsWith('/' . $request->sqid, $link);
        $this->actingAs($user)->get($link)->assertOk();
        $this->actingAs($user)->get('/corrections/' . $request->id)->assertOk();
        $this->actingAs($user)->get('/corrections/99999999')->assertNotFound();

        // Die Nummer umgeht keine Rechte: fremde Anträge bleiben verschlossen.
        $other = User::factory()->user()->create(['organization_id' => $this->organization->id]);
        $this->assertContains($this->actingAs($other)->get('/corrections/' . $request->id)->getStatusCode(), [403, 404]);
    }

    /** MVP-1955: Adressen von Prozedurschritt und Bestandskonflikt tragen keine Nummer mehr. */
    public function test_step_and_conflict_addresses_carry_no_number(): void {
        $step = new ProcedureStepRun;
        $step->id = 4711;
        $conflict = new PendingExternalConflict;
        $conflict->id = 4711;

        foreach ([
            route('procedure-runs.steps.backup.form', ['run' => 'abc', 'stepRun' => $step]),
            route('inventory.conflicts.compensate', $conflict),
        ] as $url) {
            $this->assertStringNotContainsString('4711', $url);
        }
        $this->assertNull($step->resolveRouteBinding('4711'));
        $this->assertNull($conflict->resolveRouteBinding('4711'));
    }
}
