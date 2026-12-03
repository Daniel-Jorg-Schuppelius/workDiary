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
use App\Enums\Notification\{NotificationChannel, NotificationEvent};
use App\Enums\User\UserRole;
use App\Models\Contract\{Contract, ContractObligation};
use App\Models\Notification\{NotificationDispatchLog, NotificationRule};
use App\Models\Platform\{Organization, User};
use App\Notifications\GenericEventNotification;
use App\Services\CarryForward\CarryForwardNotes;
use App\Services\Contract\ContractService;
use App\Services\Reselling\Register\ResaleContractObligationSync;
use App\Support\MorphMap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Vertragspflicht ändern, verschieben und löschen: geändert werden die
 * fachlichen Felder einer offenen oder versäumten Pflicht; nach einer
 * Erinnerung verschoben, wird für den neuen Termin wieder erinnert; gelöscht
 * wird nur, solange nichts an ihr hängt (Erinnerung, Merker, erledigter
 * Vorgänger). Erfundene Verträge.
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

    /** Regel ohne Rollen: nur die verantwortliche Person wird erinnert. */
    private function remindResponsible(): void {
        NotificationRule::factory()->forEvent(NotificationEvent::ContractDeadlineDue)->create([
            'organization_id' => $this->organization->id,
            'channels' => [NotificationChannel::InApp->value],
            'notify_affected' => true,
            'recipient_roles' => [],
        ]);
    }

    /** @return list<string> */
    private function stages(ContractObligation $obligation): array {
        return NotificationDispatchLog::query()->withoutGlobalScopes()
            ->where('subject_type', $obligation->getMorphClass())
            ->where('subject_id', $obligation->id)
            ->orderBy('id')
            ->pluck('stage')
            ->all();
    }

    /** MVP-1948: auf der Vertragsseite ist eine verstrichene offene Pflicht als überfällig zu erkennen, heute fällige nicht. */
    public function test_the_contract_page_marks_overdue_obligations(): void {
        $this->travelTo('2026-03-02 09:00:00');
        $today = $this->contract('Heute fällig');
        $this->obligation($today, ['due_on' => '2026-03-02']);
        $late = $this->contract('Gestern fällig');
        $this->obligation($late, ['due_on' => '2026-03-01']);
        $done = $this->contract('Erledigt');
        $this->obligation($done, ['due_on' => '2026-03-01', 'status' => ContractObligationStatus::Done]);

        $this->actingAs($this->admin)->get(route('contracts.show', $late))->assertOk()
            ->assertSee('<span class="text-error">01.03.2026</span>', false)->assertSee('Überfällig');
        $this->get(route('contracts.show', $today))->assertOk()->assertDontSee('<span class="text-error">02.03.2026</span>', false);
        $this->get(route('contracts.show', $done))->assertOk()->assertDontSee('<span class="text-error">01.03.2026</span>', false);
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

    public function test_rescheduling_after_a_reminder_reminds_again_for_the_new_date(): void {
        Notification::fake();
        $this->remindResponsible();
        $contract = $this->contract('Wartungsvertrag Erinnert');
        $obligation = $this->obligation($contract, ['due_on' => '2026-03-10', 'responsible_user_id' => $this->admin->id]);
        $service = app(ContractService::class);

        $service->scanObligations($this->organization);
        $this->assertSame([NotificationDispatchLog::STAGE_INITIAL], $this->stages($obligation));
        $this->actingAs($this->admin)->get(route('contracts.obligations.edit', $obligation))->assertOk()
            ->assertSee(__('contract.obligation.reschedule_reminded'));

        $this->actingAs($this->admin)->put(route('contracts.obligations.update', $obligation), ['due_on' => '2026-05-20'])
            ->assertSessionHasNoErrors();
        $obligation->refresh();
        $this->assertSame('2026-05-20', $obligation->due_on->toDateString());
        $this->assertSame(1, $obligation->reminder_round);
        $this->assertSame(ContractObligationStatus::Open, $obligation->status);
        $this->assertDatabaseHas('audit_logs', ['auditable_type' => MorphMap::stableKey(Contract::class), 'auditable_id' => $contract->id, 'event' => 'contract.obligationRescheduled']);
        $this->actingAs($this->admin)->get(route('contracts.obligations.edit', $obligation))->assertOk()
            ->assertDontSee(__('contract.obligation.reschedule_reminded'));

        // Vor der neuen Vorwarnzeit bleibt es still; das Protokoll der ersten Erinnerung steht unverändert.
        $service->scanObligations($this->organization);
        $this->assertSame([NotificationDispatchLog::STAGE_INITIAL], $this->stages($obligation));

        $this->travelTo('2026-05-04 09:00:00');
        $service->scanObligations($this->organization);
        $service->scanObligations($this->organization);
        $this->assertSame([NotificationDispatchLog::STAGE_INITIAL, NotificationDispatchLog::STAGE_INITIAL . '#1'], $this->stages($obligation));
        Notification::assertSentToTimes($this->admin, GenericEventNotification::class, 2);

        // Die versandten Erinnerungen halten die Pflicht weiter fest.
        $this->actingAs($this->admin)->delete(route('contracts.obligations.destroy', $obligation))->assertSessionHasErrors('status');
    }

    public function test_changing_the_warning_period_after_a_reminder_starts_a_new_round_too(): void {
        $reminded = $this->obligation($this->contract('Wartungsvertrag Vorwarnzeit'));
        $this->remind($reminded);

        $this->actingAs($this->admin)->put(route('contracts.obligations.update', $reminded), ['warn_days_before' => 7, 'title' => 'Nachweis nachreichen'])
            ->assertSessionHasNoErrors();
        $reminded->refresh();
        $this->assertSame(7, $reminded->warn_days_before);
        $this->assertSame('Nachweis nachreichen', $reminded->title);
        $this->assertSame(1, $reminded->reminder_round);

        // Ein zweites Verschieben ohne neue Erinnerung braucht keine weitere Fassung.
        $this->actingAs($this->admin)->put(route('contracts.obligations.update', $reminded), ['due_on' => '2026-08-01'])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, $reminded->refresh()->reminder_round);
        $this->assertSame(1, NotificationDispatchLog::query()->withoutGlobalScopes()->where('subject_id', $reminded->id)->count());
    }

    public function test_rescheduling_without_a_reminder_or_other_changes_keep_the_round(): void {
        $contract = $this->contract('Wartungsvertrag Unberührt');
        $fresh = $this->obligation($contract);
        $this->actingAs($this->admin)->put(route('contracts.obligations.update', $fresh), ['due_on' => '2026-07-15'])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, $fresh->refresh()->reminder_round);
        $this->assertDatabaseHas('audit_logs', ['auditable_type' => MorphMap::stableKey(Contract::class), 'auditable_id' => $contract->id, 'event' => 'contract.obligationRescheduled']);

        $other = $this->contract('Wartungsvertrag Nur Titel');
        $reminded = $this->obligation($other);
        $this->remind($reminded);
        $this->actingAs($this->admin)->put(route('contracts.obligations.update', $reminded), ['due_on' => '2026-06-30', 'title' => 'Nur der Titel'])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, $reminded->refresh()->reminder_round);
        $this->assertDatabaseMissing('audit_logs', ['auditable_type' => MorphMap::stableKey(Contract::class), 'auditable_id' => $other->id, 'event' => 'contract.obligationRescheduled']);
    }

    public function test_a_missed_obligation_is_open_again_with_a_date_from_today(): void {
        Notification::fake();
        $this->remindResponsible();
        $contract = $this->contract('Wartungsvertrag Nachfrist');
        $missed = $this->obligation($contract, ['due_on' => '2026-02-01', 'status' => ContractObligationStatus::Missed, 'responsible_user_id' => $this->admin->id]);
        $this->remind($missed);

        $this->actingAs($this->admin)->get(route('contracts.obligations.edit', $missed))->assertOk()
            ->assertSee(__('contract.obligation.reschedule_missed'));

        // Eine Notiz allein oder ein weiterhin verstrichener Termin lassen die Pflicht versäumt.
        $this->actingAs($this->admin)->put(route('contracts.obligations.update', $missed), ['note' => 'Nachfrist mit der Verwaltung vereinbart.'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->put(route('contracts.obligations.update', $missed), ['due_on' => '2026-02-20'])
            ->assertSessionHasNoErrors();
        $missed->refresh();
        $this->assertSame(ContractObligationStatus::Missed, $missed->status);
        $this->assertSame('2026-02-20', $missed->due_on->toDateString());
        $this->assertSame('Nachfrist mit der Verwaltung vereinbart.', $missed->note);
        $this->assertSame(1, $missed->reminder_round);

        // Heute zählt noch: fällig bis zum Tagesende.
        $this->actingAs($this->admin)->put(route('contracts.obligations.update', $missed), ['due_on' => '2026-03-02'])
            ->assertSessionHasNoErrors();
        $missed->refresh();
        $this->assertSame(ContractObligationStatus::Open, $missed->status);
        $this->assertSame(1, $missed->reminder_round);

        app(ContractService::class)->scanObligations($this->organization);
        $this->assertSame([NotificationDispatchLog::STAGE_INITIAL, NotificationDispatchLog::STAGE_INITIAL . '#1'], $this->stages($missed));
        $this->assertSame(ContractObligationStatus::Open, $missed->refresh()->status);

        // Verstreicht auch die Nachfrist, ist die Pflicht wieder versäumt.
        $this->travelTo('2026-03-03 09:00:00');
        app(ContractService::class)->scanObligations($this->organization);
        $this->assertSame(ContractObligationStatus::Missed, $missed->refresh()->status);
    }

    public function test_dispatch_stages_carry_the_round_only_for_subjects_that_have_one(): void {
        $contract = $this->contract('Wartungsvertrag Stufen');
        $obligation = $this->obligation($contract);
        $this->assertSame('initial', NotificationDispatchLog::stageFor($obligation, NotificationDispatchLog::STAGE_INITIAL));
        $obligation->reminder_round = 3;
        $this->assertSame('escalation#3', NotificationDispatchLog::stageFor($obligation, NotificationDispatchLog::STAGE_ESCALATION));
        $this->assertSame('initial', NotificationDispatchLog::stageFor($contract, NotificationDispatchLog::STAGE_INITIAL));

        $this->assertSame(0, NotificationDispatchLog::roundOf('initial'));
        $this->assertSame(0, NotificationDispatchLog::roundOf(NotificationDispatchLog::smsStageFor(17)));
        $this->assertSame(0, NotificationDispatchLog::roundOf('overdue:2026-08-10'));
        $this->assertSame(3, NotificationDispatchLog::roundOf('escalation2#3'));
        $this->assertSame(12, NotificationDispatchLog::roundOf(NotificationDispatchLog::smsStageFor(17, 'initial#12')));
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
