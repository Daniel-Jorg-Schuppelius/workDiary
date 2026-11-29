<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ContractObligationMaintenanceTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Contract;

use App\Enums\Contract\{ContractKind, ContractObligationKind, ContractObligationStatus, ContractStatus};
use App\Enums\Notification\NotificationEvent;
use App\Enums\User\UserRole;
use App\Models\Contract\{Contract, ContractObligation};
use App\Models\Notification\NotificationDispatchLog;
use App\Models\Platform\{Organization, User};
use App\Services\CarryForward\CarryForwardNotes;
use App\Services\Reselling\Register\ResaleContractObligationSync;
use App\Support\MorphMap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Vertragspflicht ändern und löschen: geändert werden die fachlichen Felder
 * einer offenen oder versäumten Pflicht; gelöscht wird nur, solange nichts an
 * ihr hängt (Erinnerung, Merker, erledigter Vorgänger). Erfundene Verträge.
 */
final class ContractObligationMaintenanceTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        $this->travelTo('2026-03-02 09:00:00');
        $this->setUpOrganization();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $this->admin = $this->orgAdmin();
    }

    private function contract(string $title, ?Organization $organization = null): Contract {
        return Contract::factory()->create([
            'organization_id' => ($organization ?? $this->organization)->id,
            'kind' => ContractKind::Service,
            'title' => $title,
            'status' => ContractStatus::Active,
        ]);
    }

    /** @param array<string, mixed> $attributes */
    private function obligation(Contract $contract, array $attributes = []): ContractObligation {
        return ContractObligation::query()->create(array_replace([
            'organization_id' => $contract->organization_id,
            'contract_id' => $contract->id,
            'kind' => ContractObligationKind::Documentation,
            'title' => 'Wartungsnachweis einreichen',
            'due_on' => '2026-06-30',
            'warn_days_before' => 21,
            'recurring' => false,
            'recurrence_months' => null,
            'status' => ContractObligationStatus::Open,
        ], $attributes));
    }

    private function remind(ContractObligation $obligation): void {
        NotificationDispatchLog::query()->create([
            'organization_id' => $obligation->organization_id,
            'event' => NotificationEvent::ContractDeadlineDue->value,
            'subject_type' => $obligation->getMorphClass(),
            'subject_id' => $obligation->id,
            'stage' => NotificationDispatchLog::STAGE_INITIAL,
            'recipient_count' => 1,
        ]);
    }

    public function test_the_source_marker_of_the_model_is_the_marker_of_the_reselling_sync(): void {
        $this->assertContains(ResaleContractObligationSync::MARKER_PREFIX, ContractObligation::SOURCE_MARKERS);
    }

    public function test_an_open_obligation_is_changed_and_the_contract_logs_it(): void {
        $contract = $this->contract('Wartungsvertrag Ändern');
        $obligation = $this->obligation($contract);
        $colleague = $this->orgUser();

        $this->actingAs($this->admin)->get(route('contracts.obligations.edit', $obligation))->assertOk()
            ->assertSee('Wartungsnachweis einreichen')
            ->assertSee('action="' . route('contracts.obligations.destroy', $obligation) . '"', false);

        $this->actingAs($this->admin)->put(route('contracts.obligations.update', $obligation), [
            'title' => 'Wartungsnachweis und Prüfbericht einreichen',
            'due_on' => '2026-07-15',
            'warn_days_before' => 14,
            'recurring' => '1',
            'recurrence_months' => 12,
            'responsible_user_id' => $colleague->sqid,
            'note' => 'An die Hausverwaltung senden.',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $obligation->refresh();
        $this->assertSame('Wartungsnachweis und Prüfbericht einreichen', $obligation->title);
        $this->assertSame('2026-07-15', $obligation->due_on->toDateString());
        $this->assertSame(14, $obligation->warn_days_before);
        $this->assertTrue($obligation->recurring);
        $this->assertSame(12, $obligation->recurrence_months);
        $this->assertSame($colleague->id, (int) $obligation->responsible_user_id);
        $this->assertSame('An die Hausverwaltung senden.', $obligation->note);
        $this->assertSame(ContractObligationKind::Documentation, $obligation->kind);
        $this->assertSame(ContractObligationStatus::Open, $obligation->status);
        $this->assertDatabaseHas('audit_logs', ['auditable_type' => MorphMap::stableKey(Contract::class), 'auditable_id' => $contract->id, 'event' => 'contract.obligationUpdated']);
    }

    public function test_update_changes_only_the_fields_that_were_sent(): void {
        $obligation = $this->obligation($this->contract('Wartungsvertrag Teiländerung'), [
            'recurring' => true,
            'recurrence_months' => 6,
            'responsible_user_id' => $this->admin->id,
            'note' => 'Bleibt stehen.',
        ]);

        $this->actingAs($this->admin)->put(route('contracts.obligations.update', $obligation), ['title' => 'Neuer Titel'])
            ->assertSessionHasNoErrors();

        $obligation->refresh();
        $this->assertSame('Neuer Titel', $obligation->title);
        $this->assertSame('2026-06-30', $obligation->due_on->toDateString());
        $this->assertTrue($obligation->recurring);
        $this->assertSame(6, $obligation->recurrence_months);
        $this->assertSame($this->admin->id, (int) $obligation->responsible_user_id);
        $this->assertSame('Bleibt stehen.', $obligation->note);
    }

    public function test_recurrence_needs_an_interval_and_ends_without_one(): void {
        $obligation = $this->obligation($this->contract('Wartungsvertrag Wiederholung'), ['recurring' => true, 'recurrence_months' => 3]);

        $this->actingAs($this->admin)->put(route('contracts.obligations.update', $obligation), ['recurring' => '1', 'recurrence_months' => ''])
            ->assertSessionHasErrors('recurrence_months');
        $this->assertSame(3, $obligation->refresh()->recurrence_months);

        // Ohne Wiederholung entfällt der Abstand, auch wenn er mitgesendet wird.
        $this->actingAs($this->admin)->put(route('contracts.obligations.update', $obligation), ['recurring' => '0', 'recurrence_months' => 3])
            ->assertSessionHasNoErrors();
        $obligation->refresh();
        $this->assertFalse($obligation->recurring);
        $this->assertNull($obligation->recurrence_months);
    }

    public function test_due_date_and_warning_period_are_fixed_once_reminded_or_missed(): void {
        $contract = $this->contract('Wartungsvertrag Erinnert');
        $reminded = $this->obligation($contract);
        $this->remind($reminded);

        $this->actingAs($this->admin)->get(route('contracts.obligations.edit', $reminded))->assertOk()
            ->assertSee(__('contract.obligation.schedule_locked'));
        $this->actingAs($this->admin)->put(route('contracts.obligations.update', $reminded), ['due_on' => '2026-08-01'])
            ->assertSessionHasErrors('due_on');
        $this->actingAs($this->admin)->put(route('contracts.obligations.update', $reminded), ['warn_days_before' => 7])
            ->assertSessionHasErrors('due_on');
        // Unveränderte Fälligkeit und übrige Felder gehen weiter durch.
        $this->actingAs($this->admin)->put(route('contracts.obligations.update', $reminded), ['due_on' => '2026-06-30', 'title' => 'Nachweis nachreichen'])
            ->assertSessionHasNoErrors();
        $reminded->refresh();
        $this->assertSame('2026-06-30', $reminded->due_on->toDateString());
        $this->assertSame(21, $reminded->warn_days_before);
        $this->assertSame('Nachweis nachreichen', $reminded->title);

        $missed = $this->obligation($contract, ['due_on' => '2026-02-01', 'status' => ContractObligationStatus::Missed]);
        $this->actingAs($this->admin)->put(route('contracts.obligations.update', $missed), ['due_on' => '2026-09-01'])
            ->assertSessionHasErrors('due_on');
        $this->actingAs($this->admin)->put(route('contracts.obligations.update', $missed), ['note' => 'Nachfrist mit der Verwaltung vereinbart.'])
            ->assertSessionHasNoErrors();
        $missed->refresh();
        $this->assertSame(ContractObligationStatus::Missed, $missed->status);
        $this->assertSame('2026-02-01', $missed->due_on->toDateString());
        $this->assertSame('Nachfrist mit der Verwaltung vereinbart.', $missed->note);
    }

    public function test_settled_and_source_managed_obligations_cannot_be_changed(): void {
        $contract = $this->contract('Wartungsvertrag Fest');
        foreach ([ContractObligationStatus::Done, ContractObligationStatus::Closed] as $status) {
            $settled = $this->obligation($contract, ['status' => $status]);
            $this->actingAs($this->admin)->get(route('contracts.obligations.edit', $settled))->assertNotFound();
            $this->actingAs($this->admin)->put(route('contracts.obligations.update', $settled), ['title' => 'Nachträglich'])
                ->assertSessionHasErrors('status');
            $this->assertSame('Wartungsnachweis einreichen', $settled->refresh()->title);
            $this->actingAs($this->admin)->delete(route('contracts.obligations.destroy', $settled))->assertSessionHasErrors('status');
            $this->assertDatabaseHas('contract_obligations', ['id' => $settled->id]);
        }

        $managed = $this->obligation($contract, ['note' => ResaleContractObligationSync::MARKER_PREFIX . '41']);
        $this->actingAs($this->admin)->get(route('contracts.obligations.edit', $managed))->assertNotFound();
        $this->actingAs($this->admin)->put(route('contracts.obligations.update', $managed), ['title' => 'Von Hand'])
            ->assertSessionHasErrors('status');
        $this->actingAs($this->admin)->delete(route('contracts.obligations.destroy', $managed))->assertSessionHasErrors('status');
        $this->assertSame('Wartungsnachweis einreichen', $managed->refresh()->title);

        // Der Marker lässt sich auch nicht von Hand setzen.
        $own = $this->obligation($contract);
        $this->actingAs($this->admin)->put(route('contracts.obligations.update', $own), ['note' => ResaleContractObligationSync::MARKER_PREFIX . '41'])
            ->assertSessionHasErrors('note');
        $this->assertNull($own->refresh()->note);

        // Die Vertragsakte bietet den Stift nur an der eigenen offenen Pflicht.
        $this->actingAs($this->admin)->get(route('contracts.show', $contract))->assertOk()
            ->assertSee(route('contracts.obligations.edit', $own), false)
            ->assertDontSee(route('contracts.obligations.edit', $managed), false);
    }

    public function test_an_untouched_open_obligation_is_deleted(): void {
        $contract = $this->contract('Wartungsvertrag Tippfehler');
        $obligation = $this->obligation($contract);

        $this->actingAs($this->admin)->delete(route('contracts.obligations.destroy', $obligation))
            ->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseMissing('contract_obligations', ['id' => $obligation->id]);
        $this->assertDatabaseHas('audit_logs', ['auditable_type' => MorphMap::stableKey(Contract::class), 'auditable_id' => $contract->id, 'event' => 'contract.obligationDeleted']);
    }

    public function test_reminders_notes_and_completed_predecessors_keep_an_obligation(): void {
        $contract = $this->contract('Wartungsvertrag Gelebt');

        $reminded = $this->obligation($contract, ['kind' => ContractObligationKind::Payment]);
        $this->remind($reminded);

        $withNote = $this->obligation($contract, ['kind' => ContractObligationKind::Review, 'recurring' => true, 'recurrence_months' => 12]);
        app(CarryForwardNotes::class)->create($withNote, 'Beim nächsten Mal den Zählerstand mitnehmen.', $this->admin);

        $done = $this->obligation($contract, ['recurring' => true, 'recurrence_months' => 3, 'due_on' => '2026-03-31']);
        $this->actingAs($this->admin)->post(route('contracts.obligations.complete', $done))->assertSessionHasNoErrors();
        $successor = ContractObligation::query()->where('contract_id', $contract->id)
            ->where('kind', ContractObligationKind::Documentation->value)->where('status', ContractObligationStatus::Open->value)->sole();

        foreach ([$reminded, $withNote, $successor] as $kept) {
            $this->actingAs($this->admin)->delete(route('contracts.obligations.destroy', $kept))->assertSessionHasErrors('status');
            $this->assertDatabaseHas('contract_obligations', ['id' => $kept->id]);
            // Der Dialog bietet statt des Löschens das Schließen ohne Erledigung.
            $this->actingAs($this->admin)->get(route('contracts.obligations.edit', $kept))->assertOk()
                ->assertDontSee('value="DELETE"', false)
                ->assertSee('action="' . route('contracts.obligations.close', $kept) . '"', false);
        }

        // Eine neue Serie derselben Art nach einer geschlossenen ist kein Nachfolger.
        $other = $this->contract('Wartungsvertrag Neu begonnen');
        $this->obligation($other, ['recurring' => true, 'recurrence_months' => 3, 'due_on' => '2026-01-31', 'status' => ContractObligationStatus::Closed]);
        $fresh = $this->obligation($other, ['recurring' => true, 'recurrence_months' => 3]);
        $this->actingAs($this->admin)->delete(route('contracts.obligations.destroy', $fresh))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('contract_obligations', ['id' => $fresh->id]);
    }

    public function test_people_without_permission_and_other_organisations_are_rejected(): void {
        $obligation = $this->obligation($this->contract('Wartungsvertrag geschützt'));
        $worker = $this->userWithRole(UserRole::User->value);

        $this->actingAs($worker)->get(route('contracts.obligations.edit', $obligation))->assertForbidden();
        $this->actingAs($worker)->put(route('contracts.obligations.update', $obligation), ['title' => 'Fremd'])->assertForbidden();
        $this->actingAs($worker)->delete(route('contracts.obligations.destroy', $obligation))->assertForbidden();
        $this->assertSame('Wartungsnachweis einreichen', $obligation->refresh()->title);

        $foreignOrganization = Organization::factory()->create();
        $foreign = $this->obligation($this->contract('Fremder Wartungsvertrag', $foreignOrganization));
        $this->actingAs($this->admin)->get(route('contracts.obligations.edit', $foreign))->assertNotFound();
        $this->actingAs($this->admin)->put(route('contracts.obligations.update', $foreign), ['title' => 'Fremd'])->assertNotFound();
        $this->actingAs($this->admin)->delete(route('contracts.obligations.destroy', $foreign))->assertNotFound();
        $this->assertDatabaseHas('contract_obligations', ['id' => $foreign->id, 'title' => 'Wartungsnachweis einreichen']);

        // Zuständig wird nur, wer zur eigenen Organisation gehört.
        $stranger = User::factory()->create(['organization_id' => $foreignOrganization->id]);
        $this->actingAs($this->admin)->put(route('contracts.obligations.update', $obligation), ['responsible_user_id' => $stranger->sqid])
            ->assertSessionHasErrors('responsible_user_id');
        $this->assertNull($obligation->refresh()->responsible_user_id);
    }
}
