<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : EntryTypePortalStagesTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Diary;

use App\Enums\Diary\Status;
use App\Models\Classification\EntryType;
use App\Models\Platform\Organization;
use App\Services\Classification\BranchProfileInstaller;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Portalstufen und Status nach Kundenfreigabe je Eintragsart (Feature 218):
 * nur eigene Arten der Organisation, Status gehört zu genau einer Stufe, das
 * Branchenprofil füllt nur leere Einstellungen und schaltet nichts sichtbar.
 */
final class EntryTypePortalStagesTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
    }

    public function test_the_admin_sets_stages_visibility_and_the_status_after_approval(): void {
        $admin = $this->orgAdmin();
        $type = EntryType::factory()->create(['organization_id' => $this->organization->id, 'label' => 'Steuererklärung']);

        $this->actingAs($admin)->get(route('admin.entry-types.portal.edit', $type) . '?dialog=1')->assertOk()
            ->assertSee(__('portal_flow.entry_type.visible'));
        $this->actingAs($admin)->put(route('admin.entry-types.portal.update', $type), [
            'is_portal_visible' => '1',
            'stages' => [
                ['label' => 'Eingegangen', 'statuses' => ['planned', 'accepted']],
                ['label' => 'In Arbeit', 'statuses' => ['in_progress', 'planned']],
                ['label' => '', 'statuses' => ['completed']],
                ['label' => 'Fertig', 'statuses' => ['completed']],
            ],
            'approval_next_status' => (string) Status::Done->value,
        ])->assertSessionHasNoErrors();

        $type->refresh();
        $this->assertTrue($type->is_portal_visible);
        $this->assertSame([
            ['label' => 'Eingegangen', 'statuses' => ['planned', 'accepted']],
            ['label' => 'In Arbeit', 'statuses' => ['in_progress']],
            ['label' => 'Fertig', 'statuses' => ['completed']],
        ], $type->portalStages());
        $this->assertSame(Status::Done, $type->approvalNextStatus());

        $this->actingAs($admin)->put(route('admin.entry-types.portal.update', $type), ['approval_next_status' => (string) Status::Invoiced->value])
            ->assertSessionHasErrors('approval_next_status');
        $this->actingAs($admin)->put(route('admin.entry-types.portal.update', $type), ['stages' => [['label' => 'X', 'statuses' => ['erfunden']]]])
            ->assertSessionHasErrors('stages.0.statuses.0');

        // Ohne eigene Stufen gilt die Vorgabe; ohne Haken ist die Art nicht mehr sichtbar.
        $this->actingAs($admin)->put(route('admin.entry-types.portal.update', $type), [])->assertSessionHasNoErrors();
        $type->refresh();
        $this->assertFalse($type->is_portal_visible);
        $this->assertFalse($type->hasOwnPortalStages());
        $this->assertSame(EntryType::defaultPortalStages(), $type->portalStages());
        $this->assertNull($type->approvalNextStatus());
    }

    public function test_global_foreign_and_unpermitted_types_are_refused(): void {
        $admin = $this->orgAdmin();
        $global = EntryType::factory()->create();
        // Der Organisationsbezug füllt sich beim Anlegen; globale Arten stammen aus dem Bestand.
        EntryType::query()->withoutGlobalScopes()->whereKey($global->id)->update(['organization_id' => null]);
        $global->refresh();
        $foreign = EntryType::factory()->create(['organization_id' => Organization::factory()->create()->id]);
        $own = EntryType::factory()->create(['organization_id' => $this->organization->id]);

        $this->actingAs($admin)->put(route('admin.entry-types.portal.update', $global), ['is_portal_visible' => '1'])->assertNotFound();
        $this->actingAs($admin)->put(route('admin.entry-types.portal.update', $foreign), ['is_portal_visible' => '1'])->assertNotFound();
        $this->actingAs($this->orgUser())->put(route('admin.entry-types.portal.update', $own), ['is_portal_visible' => '1'])->assertForbidden();

        $this->assertFalse((bool) $global->fresh()->is_portal_visible);
        $this->assertFalse((bool) $foreign->fresh()->is_portal_visible);
        $this->assertFalse((bool) $own->fresh()->is_portal_visible);
    }

    public function test_the_tax_profile_fills_empty_stages_and_never_switches_the_portal_on(): void {
        $admin = $this->orgAdmin();
        $own = [['label' => 'Eigene Stufe', 'statuses' => ['planned']]];
        EntryType::factory()->create(['organization_id' => $this->organization->id, 'slug' => 'abschluss', 'label' => 'Jahresabschluss', 'portal_stages' => $own]);

        $result = app(BranchProfileInstaller::class)->install($this->organization, 'steuerberater', $admin);

        $this->assertSame(11, $result['version']);
        $declaration = EntryType::query()->where('organization_id', $this->organization->id)->where('slug', 'steuererklaerung')->sole();
        $this->assertSame(['Unterlagen eingegangen', 'In Arbeit', 'In Prüfung', 'Beim Finanzamt', 'Bescheid da'], array_column($declaration->portalStages(), 'label'));
        $this->assertSame(Status::Done, $declaration->approvalNextStatus());
        $this->assertFalse($declaration->is_portal_visible);

        $closing = EntryType::query()->where('organization_id', $this->organization->id)->where('slug', 'abschluss')->sole();
        $this->assertSame($own, $closing->portalStages());
        $this->assertSame(Status::Done, $closing->approvalNextStatus());
        $this->assertFalse($closing->is_portal_visible);
    }
}
