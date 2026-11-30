<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : FritzboxStampNumberTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Plugins;

use App\Models\Integration\ExternalReference;
use App\Models\Platform\User;
use App\Plugins\Fritzbox\Services\FritzboxImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Stempel-Rufnummern (MVP-534): je Benutzer eine. Eine zweite Nummer für
 * denselben Benutzer scheiterte am eindeutigen Index der Fremdreferenzen
 * (MVP-1859); jetzt weist die Seite sie mit einer Meldung ab.
 */
final class FritzboxStampNumberTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
    }

    public function test_a_second_number_for_the_same_user_is_rejected_with_a_message(): void {
        $user = User::factory()->user()->create(['organization_id' => $this->organization->id, 'name' => 'Erika Beispiel']);

        $this->actingAs($this->admin)->post(route('admin.fritzbox.stamp-numbers.store'), ['user' => $user->sqid, 'number' => '030 1234567'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('admin.fritzbox.stamp-numbers.store'), ['user' => $user->sqid, 'number' => '030 7654321'])
            ->assertSessionHasErrors('number');

        $numbers = ExternalReference::query()->withoutGlobalScopes()->where('external_type', FritzboxImportService::EXT_TYPE_STAMP_NUMBER)->pluck('external_id')->all();
        $this->assertSame(['+49301234567'], $numbers);
    }

    public function test_the_same_number_can_be_saved_again_and_moved_to_another_user(): void {
        $first = User::factory()->user()->create(['organization_id' => $this->organization->id]);
        $second = User::factory()->user()->create(['organization_id' => $this->organization->id]);

        foreach ([$first, $first, $second] as $user) {
            $this->actingAs($this->admin)->post(route('admin.fritzbox.stamp-numbers.store'), ['user' => $user->sqid, 'number' => '030 1234567'])
                ->assertSessionHasNoErrors();
        }

        $reference = ExternalReference::query()->withoutGlobalScopes()->where('external_type', FritzboxImportService::EXT_TYPE_STAMP_NUMBER)->sole();
        $this->assertSame((int) $second->id, (int) $reference->referenceable_id);
    }
}
