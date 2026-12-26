<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PrivateNotePrivacyTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Communication;

use App\Enums\Communication\{CommunicationDirection, CommunicationNoteType, CommunicationVisibility, ParticipantParty};
use App\Enums\Notification\NotificationEvent;
use App\Models\Audit\AuditLog;
use App\Models\Communication\{CommunicationNote, CommunicationNoteParticipant};
use App\Models\Customer\Customer;
use App\Models\Notification\NotificationDispatchLog;
use App\Models\Platform\User;
use App\Services\Ai\Exceptions\AiException;
use App\Services\Ai\Suggestions\CommunicationNoteSuggestionService;
use App\Services\Audit\AuditChainVerifier;
use App\Services\Communication\CommunicationNoteService;
use App\Services\Communication\DeadlineScans\CommunicationFollowupScan;
use App\Services\Communication\Offboarding\PrivateNotesOffboardingStep;
use App\Services\Communication\WorkQueue\CommunicationFollowupWorkItemSource;
use App\Services\Metrics\OperationsMetricsService;
use App\Services\Notification\DeadlineScans\DeadlineScanOptions;
use App\Services\Notification\NotificationDispatcher;
use App\Services\Privacy\SubjectData\CommunicationNotesSection;
use App\Services\WorkQueue\Dto\WorkItem;
use App\Support\MorphMap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\WithOrganization;
use Tests\Support\FakeAiProviderFactory;
use Tests\TestCase;

/**
 * Datenschutzlücken privater Notizen (MVP-2087): Jede Lücke mit Gegenprobe an
 * einer Notiz der Organisation. Private Notizen gehören allein der Verfasserin,
 * auch gegenüber dem Org-Admin, in Audit, Frist-Scan, KI, Auskunft und Kennzahl.
 */
final class PrivateNotePrivacyTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $author;

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 10:00:00');
        $this->setUpOrganization();
        $this->author = $this->orgUser(['name' => 'Pia Privat']);
        $this->admin = $this->orgAdmin(['name' => 'Otto Admin']);
    }

    /** @param  array<string, mixed>  $attributes */
    private function note(User $author, CommunicationVisibility $visibility, array $attributes = []): CommunicationNote {
        $this->actingAs($author);

        return app(CommunicationNoteService::class)->create($this->organization, $author, $attributes + [
            'type' => CommunicationNoteType::Internal->value,
            'direction' => CommunicationDirection::Internal->value,
            'occurred_at' => Carbon::now()->subHour()->toDateTimeString(),
            'subject' => 'Geheimer Betreff',
            'body' => 'Persönlicher Gedanke zur Kollegin',
            'next_action' => 'Selbst nachhaken',
            'next_action_due_at' => Carbon::now()->addDay()->toDateTimeString(),
            'visibility' => $visibility->value,
        ]);
    }

    private function auditText(CommunicationNote $note): string {
        return DB::table('audit_logs')
            ->where('auditable_type', MorphMap::stableKey(CommunicationNote::class))
            ->where('auditable_id', $note->id)
            ->pluck('changes')
            ->implode(' ');
    }

    public function test_foreign_private_note_does_not_exist_for_the_admin(): void {
        $note = $this->note($this->author, CommunicationVisibility::Private);

        $this->assertFalse($this->admin->can('view', $note));
        $this->assertFalse($this->admin->can('update', $note));
        $this->actingAs($this->admin)->get(route('communication-notes.show', $note))->assertNotFound();
        $this->actingAs($this->admin)->get(route('communication-notes.edit', $note))->assertNotFound();
        $this->actingAs($this->admin)->post(route('communication-notes.followup-complete', $note))->assertNotFound();
        // Sprung aus der Suche: ?note= öffnete bisher über den Admin-Bypass den Lesedialog.
        $this->actingAs($this->admin)
            ->get(route('communication-notes.index', ['note' => $note->sqid]))
            ->assertOk()
            ->assertViewHas('openNote', null)
            ->assertDontSee('Persönlicher Gedanke zur Kollegin');

        // Gegenprobe: die Verfasserin öffnet sie, und eine Notiz der Organisation sieht der Admin.
        $this->actingAs($this->author)->get(route('communication-notes.show', $note))->assertOk()->assertSee('Persönlicher Gedanke zur Kollegin');
        $shared = $this->note($this->author, CommunicationVisibility::Internal, ['subject' => 'Notiz für alle']);
        $this->actingAs($this->admin)->get(route('communication-notes.show', $shared))->assertOk();
        $this->actingAs($this->admin)
            ->get(route('communication-notes.index', ['note' => $shared->sqid]))
            ->assertViewHas('openNote', fn (?CommunicationNote $open): bool => $open?->is($shared) === true);
    }

    public function test_audit_trail_of_a_private_note_carries_no_text_and_the_chain_holds(): void {
        $note = $this->note($this->author, CommunicationVisibility::Private);
        $service = app(CommunicationNoteService::class);
        $service->update($note, $this->author, ['body' => 'Zweiter privater Gedanke', 'result' => 'Privates Ergebnis']);
        $service->completeFollowup($note->fresh(), $this->author);
        $service->delete($note->fresh(), $this->author, 'Privater Löschgrund');

        $text = $this->auditText($note);
        $this->assertNotSame('', $text);
        foreach (['Geheimer Betreff', 'Persönlicher Gedanke', 'Zweiter privater Gedanke', 'Privates Ergebnis', 'Selbst nachhaken', 'Privater Löschgrund'] as $secret) {
            $this->assertStringNotContainsString($secret, $text);
        }
        $this->assertStringContainsString(trim((string) json_encode(AuditLog::REDACTED), '"'), $text, 'JSON-Spalte trägt die Schwärzung maskiert');
        $this->assertTrue(app(AuditChainVerifier::class)->verify('audit_logs', AuditLog::class)['ok']);

        // Gegenprobe: eine Notiz der Organisation behält ihren Text im Audit.
        $shared = $this->note($this->author, CommunicationVisibility::Internal, ['subject' => 'Offener Betreff']);
        $service->completeFollowup($shared, $this->author);
        $this->assertStringContainsString('Offener Betreff', $this->auditText($shared));
        $this->assertStringContainsString('Selbst nachhaken', $this->auditText($shared));
    }

    public function test_backlog_command_redacts_old_audit_rows_and_keeps_the_chain_verifiable(): void {
        $note = $this->note($this->author, CommunicationVisibility::Private);
        $shared = $this->note($this->author, CommunicationVisibility::Internal, ['subject' => 'Offener Betreff']);
        // Altbestand vor der Schwärzung im Modell: Klartext direkt in der Kette.
        $note->audit('updated', ['before' => ['body' => 'Alter Klartext'], 'after' => ['body' => 'Neuer Klartext']]);
        $note->audit('communication.followup.completed', ['next_action' => 'Alter Folgetext']);
        $shared->audit('updated', ['before' => ['body' => 'Geteilter Klartext'], 'after' => ['body' => 'Geteilt neu']]);

        $this->artisan('communication-notes:redact-private-audit', ['--dry-run' => true])->assertSuccessful();
        $this->assertStringContainsString('Alter Klartext', $this->auditText($note), 'Probelauf schreibt nichts');

        $this->artisan('communication-notes:redact-private-audit')->assertSuccessful();

        $text = $this->auditText($note);
        foreach (['Alter Klartext', 'Neuer Klartext', 'Alter Folgetext'] as $secret) {
            $this->assertStringNotContainsString($secret, $text);
        }
        $this->assertGreaterThan(0, DB::table('audit_redactions')->count());
        $this->assertTrue(app(AuditChainVerifier::class)->verify('audit_logs', AuditLog::class)['ok']);
        // Gegenprobe: fremde, nicht private Zeilen bleiben unberührt.
        $this->assertStringContainsString('Geteilter Klartext', $this->auditText($shared));
    }

    public function test_deadline_scan_never_delivers_private_notes(): void {
        $private = $this->note($this->author, CommunicationVisibility::Private);
        $shared = $this->note($this->author, CommunicationVisibility::Internal, ['subject' => 'Offener Betreff']);

        app(CommunicationFollowupScan::class)->run(app(NotificationDispatcher::class), new DeadlineScanOptions(7, 30));

        $logged = NotificationDispatchLog::query()
            ->where('event', NotificationEvent::CommunicationFollowupDueSoon->value)
            ->pluck('subject_id')->map('intval')->all();
        $this->assertNotContains($private->id, $logged);
        $this->assertContains($shared->id, $logged, 'Gegenprobe: die Notiz der Organisation wird gemeldet');
        $titles = DB::table('notifications')->pluck('data')->implode(' ');
        $this->assertStringNotContainsString('Persönlicher Gedanke', $titles);
    }

    public function test_work_queue_reminds_only_the_author_of_a_private_note(): void {
        $private = $this->note($this->author, CommunicationVisibility::Private);
        $colleague = $this->orgUser(['name' => 'Kai Kollege']);
        $assigned = $this->note($this->admin, CommunicationVisibility::Internal, ['next_action' => 'Rückruf für Kai', 'next_action_user_id' => $colleague->id]);
        $source = app(CommunicationFollowupWorkItemSource::class);
        $items = fn (User $viewer): array => array_map(static fn (WorkItem $item): string => $item->key, iterator_to_array($source->items($viewer, $this->organization), false));

        $this->assertSame([$private->getMorphClass() . ':' . $private->id], $items($this->author));
        $authorItems = iterator_to_array($source->items($this->author, $this->organization), false);
        $this->assertSame('Selbst nachhaken', $authorItems[0]->title);
        $this->assertSame('2026-12-19', $authorItems[0]->dueAt?->toDateString());
        $this->assertSame([], $items($this->admin), 'Admin sieht die private Wiedervorlage nicht');
        $this->assertSame([$assigned->getMorphClass() . ':' . $assigned->id], $items($colleague), 'Gegenprobe: zugewiesene Notiz der Organisation');
    }

    public function test_ai_structure_refuses_foreign_private_notes_even_for_admins(): void {
        $fake = FakeAiProviderFactory::install();
        $note = $this->note($this->author, CommunicationVisibility::Private);

        $this->actingAs($this->admin)->post(route('ai.assist.communication-note', $note))->assertNotFound();
        try {
            app(CommunicationNoteSuggestionService::class)->structure($note, $this->admin);
            $this->fail('KI-Weg hätte die fremde private Notiz annehmen dürfen.');
        } catch (AiException $e) {
            $this->assertSame(__('ai.error.suggestion_subject_missing'), $e->getMessage());
        }
        $this->assertSame(0, $fake->callCount());

        // Gegenprobe: an einer Notiz der Organisation scheitert der Admin nicht an der Sichtbarkeit.
        $shared = $this->note($this->author, CommunicationVisibility::Internal);
        try {
            app(CommunicationNoteSuggestionService::class)->structure($shared, $this->admin);
        } catch (AiException $e) {
            $this->assertNotSame(__('ai.error.suggestion_subject_missing'), $e->getMessage());
        }
    }

    public function test_subject_access_shows_private_notes_only_to_those_whose_data_they_hold(): void {
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id]);
        $this->actingAs($this->author);
        $service = app(CommunicationNoteService::class);
        $atCustomer = $service->create($customer, $this->author, [
            'type' => CommunicationNoteType::Internal->value,
            'direction' => CommunicationDirection::Internal->value,
            'occurred_at' => Carbon::now()->subHour()->toDateTimeString(),
            'subject' => 'Eindruck vom Kunden',
            'body' => 'Privat notiert',
            'visibility' => CommunicationVisibility::Private->value,
        ]);
        $colleague = $this->orgUser(['name' => 'Kai Kollege']);
        CommunicationNoteParticipant::query()->create(['communication_note_id' => $atCustomer->id, 'name' => 'Kai Kollege', 'user_id' => $colleague->id, 'party' => ParticipantParty::Internal->value]);
        $this->note($this->admin, CommunicationVisibility::Internal, ['subject' => 'Rückruf für Kai', 'next_action_user_id' => $colleague->id]);

        // Partei: die Notiz an ihr erscheint, mit Sichtbarkeit für die Abwägung nach Art. 15 Abs. 4.
        $party = (new CommunicationNotesSection)->build($customer)['families'][0];
        $this->assertSame(1, $party['count']);
        $this->assertContains(CommunicationVisibility::Private->label(), $party['rows'][0]);

        // Verfasserin: eigene Notizen, auch private.
        $authored = collect((new CommunicationNotesSection)->build($this->author)['families'])->keyBy('table');
        $this->assertSame(1, $authored['communication_notes_authored']['count']);
        $this->assertSame(0, $authored['communication_notes_private_mentions']['count']);

        // Genannte Kollegin: geteilte und private Notiz mit Betreff — Art. 15 kennt kein „privat“.
        $mentioned = collect((new CommunicationNotesSection)->build($colleague)['families'])->keyBy('table');
        $this->assertSame(1, $mentioned['communication_notes_involved']['count']);
        $this->assertSame('Rückruf für Kai', $mentioned['communication_notes_involved']['rows'][0][2]);
        $this->assertSame(1, $mentioned['communication_notes_private_mentions']['count']);
        $this->assertSame('Eindruck vom Kunden', $mentioned['communication_notes_private_mentions']['rows'][0][2]);

        // Benachrichtigt wird die Verfasserin, nie die Person selbst für eigene Notizen.
        $section = new CommunicationNotesSection;
        $this->assertSame([$this->author->id => 1], $section->privateRecordOwners($colleague));
        $this->assertSame([$this->author->id => 1], $section->privateRecordOwners($customer));
        $this->assertSame([], $section->privateRecordOwners($this->author));
    }

    public function test_metrics_do_not_count_private_notes(): void {
        $this->note($this->author, CommunicationVisibility::Private);
        $counted = fn (): int => (int) DB::table('feature_usage_counters')->where('feature', 'communications.created')->sum('count');
        $this->assertSame(0, $counted());
        $this->assertSame(0, app(OperationsMetricsService::class)->collect()['module_counts']['communication_notes']);

        $this->note($this->author, CommunicationVisibility::Internal);
        $this->assertSame(1, $counted(), 'Gegenprobe: die Notiz der Organisation zählt');
        $this->assertSame(1, app(OperationsMetricsService::class)->collect()['module_counts']['communication_notes']);
    }

    public function test_private_stays_private_and_shared_never_turns_private_silently(): void {
        $service = app(CommunicationNoteService::class);
        $private = $this->note($this->author, CommunicationVisibility::Private);
        $shared = $this->note($this->author, CommunicationVisibility::Internal);

        foreach ([[$private, CommunicationVisibility::Internal], [$shared, CommunicationVisibility::Private]] as [$note, $target]) {
            try {
                $service->update($note, $this->author, ['visibility' => $target->value]);
                $this->fail('Sichtbarkeitswechsel von/zu privat hätte scheitern müssen.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('visibility', $e->errors());
            }
        }

        // Das Formular einer privaten Notiz trägt kein Sichtbarkeitsfeld: Speichern lässt sie privat.
        $this->actingAs($this->author)
            ->from(route('communication-notes.index'))
            ->put(route('communication-notes.update', $private), [
                'type' => CommunicationNoteType::Internal->value,
                'direction' => CommunicationDirection::Internal->value,
                'occurred_at' => Carbon::now()->subHour()->format('Y-m-d H:i'),
                'subject' => 'Neuer privater Betreff',
                'body' => 'Weiter privat',
            ])
            ->assertSessionHasNoErrors();
        $this->assertSame(CommunicationVisibility::Private, $private->fresh()?->visibility);
        $this->assertSame(CommunicationVisibility::Internal, $shared->fresh()?->visibility);
    }

    public function test_private_notes_are_neither_confidential_nor_assigned_to_others(): void {
        $colleague = $this->orgUser();
        foreach ([['confidential' => true], ['next_action_user_id' => $colleague->id]] as $attributes) {
            try {
                $this->note($this->author, CommunicationVisibility::Private, $attributes);
                $this->fail('Private Notiz mit ' . array_key_first($attributes) . ' hätte scheitern müssen.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey(array_key_first($attributes), $e->errors());
            }
        }

        // Gegenprobe: zuständig für die eigene private Notiz ist die Verfasserin selbst.
        $own = $this->note($this->author, CommunicationVisibility::Private, ['next_action_user_id' => $this->author->id]);
        $this->assertSame($this->author->id, $own->next_action_user_id);
    }

    public function test_quick_capture_is_private_only_when_asked(): void {
        $payload = [
            'storage' => 'internal',
            'type' => CommunicationNoteType::Internal->value,
            'occurred_at' => Carbon::now()->subMinutes(10)->format('Y-m-d H:i'),
            'body' => 'Schnell notiert',
        ];

        $this->actingAs($this->author)->post(route('communication-notes.store'), $payload + ['subject' => 'Für mich', 'private' => '1'])->assertSessionHasNoErrors();
        $this->actingAs($this->author)->post(route('communication-notes.store'), $payload + ['subject' => 'Für alle'])->assertSessionHasNoErrors();

        $this->assertSame(CommunicationVisibility::Private, CommunicationNote::query()->where('subject', 'Für mich')->sole()->visibility);
        $this->assertSame(CommunicationVisibility::Internal, CommunicationNote::query()->where('subject', 'Für alle')->sole()->visibility);
    }

    public function test_offboarding_deletes_only_the_leavers_private_notes(): void {
        $private = $this->note($this->author, CommunicationVisibility::Private);
        $shared = $this->note($this->author, CommunicationVisibility::Internal);
        $otherPrivate = $this->note($this->admin, CommunicationVisibility::Private);

        app(PrivateNotesOffboardingStep::class)->onExit($this->author);

        $this->assertNull(CommunicationNote::query()->withoutGlobalScopes()->withTrashed()->find($private->id));
        $this->assertNotNull(CommunicationNote::query()->withoutGlobalScopes()->find($shared->id));
        $this->assertNotNull(CommunicationNote::query()->withoutGlobalScopes()->find($otherPrivate->id));
        $this->assertStringNotContainsString('Persönlicher Gedanke', $this->auditText($private));
    }
}
