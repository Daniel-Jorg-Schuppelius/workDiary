<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : HandoverSheetTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Delegation;

use App\Enums\Delegation\WorkDelegationKind;
use App\Enums\Diary\Status as DiaryStatus;
use App\Enums\User\UserRole;
use App\Models\Communication\CommunicationNote;
use App\Models\Delegation\{WorkDelegation, WorkDelegationNote};
use App\Models\Diary\DiaryEntry;
use App\Models\Platform\User;
use App\Models\WorkQueue\{WorkDigestDelivery, WorkQuestion, WorkQuestionEvent};
use App\Services\Delegation\Handover\{HandoverSheet, ReturnSummary};
use App\Support\Sqid;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Übergabezettel und „Während Sie weg waren“ (Feature 202, MVP-2056): der
 * Zettel zeigt die offene Arbeit der vertretenen Person nur, soweit der
 * Betrachter sie selbst öffnen darf; Übergabenotizen je Vorgang; die
 * Rückkehr-Übersicht erscheint einmal und nur der vertretenen Person.
 */
final class HandoverSheetTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $lead;

    private User $anna;

    private User $ben;

    private DiaryEntry $order;

    protected function setUp(): void {
        parent::setUp();
        // Bis `morph-map:generate` die neuen Modelle kennt.
        Relation::morphMap([
            'work_delegation_notes' => WorkDelegationNote::class,
            'work_questions' => WorkQuestion::class,
            'work_question_events' => WorkQuestionEvent::class,
            'work_digest_deliveries' => WorkDigestDelivery::class,
        ]);
        Carbon::setTestNow('2026-12-18 09:00:00');
        $this->setUpOrganization(['timezone' => 'Europe/Berlin']);
        $this->lead = $this->userWithRole(UserRole::Teamleitung->value, attributes: ['name' => 'Lea Leitung']);
        $this->anna = $this->userWithRole(UserRole::User->value, attributes: ['name' => 'Anna Beispiel']);
        $this->ben = $this->userWithRole(UserRole::User->value, attributes: ['name' => 'Ben Muster']);
        $this->order = DiaryEntry::factory()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->lead->id,
            'assigned_user_id' => $this->anna->id,
            'title' => 'Heizung Beispielweg 3',
            'response' => 'Ersatzteil bestellt, Termin folgt',
            'status' => DiaryStatus::Open->value,
            'due_date' => '2026-12-22',
            'planned_at' => null,
        ]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
    }

    /** @param  array<string, mixed>  $attributes */
    private function delegation(string $from, ?string $until, array $attributes = []): WorkDelegation {
        return WorkDelegation::factory()->create(array_merge([
            'organization_id' => $this->organization->id,
            'represented_user_id' => $this->anna->id,
            'deputy_user_id' => $this->ben->id,
            'valid_from' => $from,
            'valid_until' => $until,
            'kind' => WorkDelegationKind::Vacation,
            'created_by' => $this->anna->id,
        ], $attributes));
    }

    public function test_creating_a_delegation_opens_the_sheet_with_the_open_work(): void {
        CommunicationNote::factory()->create([
            'organization_id' => $this->organization->id,
            'notable_id' => $this->order->id,
            'next_action' => 'Kundin Frau Beispiel zurückrufen',
            'next_action_due_at' => '2026-12-21 10:00:00',
            'next_action_user_id' => $this->anna->id,
            'created_by_user_id' => $this->lead->id,
        ]);

        $this->actingAs($this->anna)->post(route('delegations.store'), [
            'represented_user_id' => Sqid::encode(User::class, (int) $this->anna->id),
            'deputy_user_id' => Sqid::encode(User::class, (int) $this->ben->id),
            'valid_from' => '2026-12-18',
            'valid_until' => '2026-12-24',
            'kind' => WorkDelegationKind::Other->value,
        ])->assertRedirect(route('delegations.sheet.show', WorkDelegation::query()->sole()));
        $delegation = WorkDelegation::query()->sole();

        $this->actingAs($this->anna)->get(route('delegations.sheet.show', $delegation))
            ->assertOk()
            ->assertSee('data-handover-section="open_orders"', false)
            ->assertSee('Heizung Beispielweg 3')
            ->assertSee('Ersatzteil bestellt, Termin folgt')
            ->assertSee('Kundin Frau Beispiel zurückrufen');

        // Die Vertretung öffnet den Auftrag während der Vertretung selbst – also steht er auch auf ihrem Zettel.
        $this->actingAs($this->ben)->get(route('delegations.sheet.show', $delegation))
            ->assertOk()
            ->assertSee('Heizung Beispielweg 3');

        $this->actingAs($this->anna)->get(route('delegations.index'))
            ->assertOk()
            ->assertSee('data-handover-link', false);
    }

    public function test_the_deputy_sees_only_what_they_may_open_and_gets_no_rights(): void {
        $delegation = $this->delegation('2026-12-21', '2026-12-24');
        $clara = $this->userWithRole(UserRole::User->value, attributes: ['name' => 'Clara Probe']);

        // Vor dem Beginn sieht Ben Annas Auftrag nicht – der Zettel zählt ihn nur.
        $this->actingAs($this->ben)->get(route('delegations.sheet.show', $delegation))
            ->assertOk()
            ->assertDontSee('Heizung Beispielweg 3')
            ->assertSee('1 weiterer Eintrag ist für Sie nicht sichtbar.');

        $this->actingAs($clara)->get(route('delegations.sheet.show', $delegation))->assertForbidden();
        $this->actingAs($clara)->get(route('delegations.sheet.pdf', $delegation))->assertForbidden();

        $reference = HandoverSheet::reference($this->order);
        $this->actingAs($this->ben)->put(route('delegations.sheet.note.update', $delegation), ['subject' => $reference, 'note' => 'Notiz'])->assertForbidden();
        $this->assertSame(0, WorkDelegationNote::query()->count());
    }

    public function test_handover_note_is_shown_on_sheet_and_pdf_and_removed_when_empty(): void {
        $delegation = $this->delegation('2026-12-18', '2026-12-24');
        $reference = HandoverSheet::reference($this->order);

        $this->actingAs($this->anna)->get(route('delegations.sheet.note.edit', [$delegation, 'subject' => $reference, 'dialog' => 1]))
            ->assertOk()
            ->assertSee('name="note"', false);
        $this->actingAs($this->anna)->put(route('delegations.sheet.note.update', $delegation), [
            'subject' => $reference,
            'note' => 'Schlüssel liegt beim Hausmeister.',
        ])->assertRedirect(route('delegations.sheet.show', $delegation));

        $note = WorkDelegationNote::query()->sole();
        $this->assertSame((int) $this->anna->id, (int) $note->created_by);
        $this->actingAs($this->ben)->get(route('delegations.sheet.show', $delegation))
            ->assertOk()
            ->assertSee('data-handover-note', false)
            ->assertSee('Schlüssel liegt beim Hausmeister.');

        $pdf = $this->actingAs($this->ben)->get(route('delegations.sheet.pdf', $delegation));
        $pdf->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());

        // Ein Vorgang, der nicht auf dem Zettel steht, nimmt keine Notiz an.
        $foreign = DiaryEntry::factory()->create(['organization_id' => $this->organization->id, 'user_id' => $this->lead->id, 'assigned_user_id' => $this->lead->id, 'status' => DiaryStatus::Open->value]);
        $this->actingAs($this->anna)->put(route('delegations.sheet.note.update', $delegation), [
            'subject' => HandoverSheet::reference($foreign),
            'note' => 'Falscher Vorgang',
        ])->assertNotFound();

        $this->actingAs($this->anna)->put(route('delegations.sheet.note.update', $delegation), ['subject' => $reference, 'note' => ''])
            ->assertSessionHas('success', 'Die Übergabenotiz wurde entfernt.');
        $this->assertSame(0, WorkDelegationNote::query()->count());
    }

    public function test_return_summary_is_shown_once_and_only_to_the_returning_person(): void {
        $delegation = $this->delegation('2026-12-14', '2026-12-17');
        // Während der Vertretung arbeitet Ben am Auftrag weiter.
        Carbon::setTestNow('2026-12-15 10:00:00');
        $this->actingAs($this->ben);
        $this->order->update(['response' => 'Monteur war vor Ort']);
        Carbon::setTestNow('2026-12-18 09:00:00');

        $this->assertTrue(app(ReturnSummary::class)->pendingFor($this->anna)?->is($delegation));
        $this->actingAs($this->anna)->get(route('work-queue.index'))
            ->assertOk()
            ->assertSee('data-delegation-return', false)
            ->assertSee(route('delegations.return.show', $delegation), false);

        $this->actingAs($this->ben)->get(route('delegations.return.show', $delegation))->assertForbidden();
        $this->actingAs($this->lead)->get(route('delegations.return.show', $delegation))->assertForbidden();

        $this->actingAs($this->anna)->get(route('delegations.return.show', $delegation))
            ->assertOk()
            ->assertSee('data-return-subject', false)
            ->assertSee('Heizung Beispielweg 3');
        $this->assertNotNull($delegation->fresh()?->return_seen_at);

        $this->actingAs($this->anna)->get(route('work-queue.index'))
            ->assertOk()
            ->assertDontSee('data-delegation-return', false);
    }

    public function test_no_return_notice_while_running_or_when_ended_before_the_start(): void {
        $running = $this->delegation('2026-12-17', '2026-12-20');
        $this->assertNull(app(ReturnSummary::class)->pendingFor($this->anna));

        $running->update(['ended_at' => '2026-12-16 12:00:00']);
        $this->assertNull(app(ReturnSummary::class)->pendingFor($this->anna));
    }

    public function test_dismiss_marks_the_notice_seen_without_an_audit_row(): void {
        $delegation = $this->delegation('2026-12-14', '2026-12-17');
        $before = $delegation->auditLogs()->count();

        $this->actingAs($this->anna)->from(route('work-queue.index'))
            ->post(route('delegations.return.dismiss', $delegation))
            ->assertRedirect(route('work-queue.index'));

        $this->assertNotNull($delegation->fresh()?->return_seen_at);
        $this->assertSame($before, $delegation->auditLogs()->count());
        $this->assertNull(app(ReturnSummary::class)->pendingFor($this->anna));
    }
}
