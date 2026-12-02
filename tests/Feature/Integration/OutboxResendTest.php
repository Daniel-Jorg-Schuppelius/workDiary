<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OutboxResendTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Integration;

use APIToolkit\Exceptions\UnprocessableEntityException;
use App\Contracts\Integration\IntegrationOutboxDispatcher;
use App\Enums\Integration\{IntegrationInboxStatus, IntegrationOutboxStatus};
use App\Enums\User\UserRole;
use App\Jobs\Integration\IntegrationOutboxDeliveryJob;
use App\Models\Audit\AuditLog;
use App\Models\Integration\{IntegrationInboxItem, IntegrationOutboxEntry};
use App\Models\Platform\{Organization, User};
use App\Plugins\OrgaMax\OrgaMaxPlugin;
use App\Services\Integration\{IntegrationOutboxDispatcherResolver, IntegrationOutboxService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;
use Throwable;

/**
 * MVP-1892: Eine endgültig gescheiterte Outbox-Zustellung lässt sich für jedes
 * Plugin am Fall im Integrations-Eingang erneut senden; bei unklarem Ausgang
 * nur mit ausdrücklicher Bestätigung.
 */
final class OutboxResendTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string PLUGIN = 'fake-resend';

    private User $admin;

    /** Antwort des Fremdsystems je Aufruf: Ausnahme oder Bestätigung. */
    private Throwable|bool $remote = true;

    private int $calls = 0;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);

        app(IntegrationOutboxDispatcherResolver::class)->register(new class(fn (): bool => $this->answer()) implements IntegrationOutboxDispatcher {
            /** @var callable(): bool */
            private $onDispatch;

            public function __construct(callable $onDispatch) {
                $this->onDispatch = $onDispatch;
            }

            public function pluginId(): string {
                return 'fake-resend';
            }

            public function dispatch(IntegrationOutboxEntry $entry): bool {
                return ($this->onDispatch)();
            }
        });
    }

    private function answer(): bool {
        $this->calls++;
        if ($this->remote instanceof Throwable) {
            throw $this->remote;
        }

        return $this->remote;
    }

    /**
     * Eintrag, dessen Zustellung mit der gegebenen Antwort endgültig gescheitert ist.
     *
     * @return array{0: IntegrationOutboxEntry, 1: IntegrationInboxItem}
     */
    private function failedEntry(Throwable|bool $remote, string $key = 'op:1'): array {
        $this->remote = $remote;
        // Synchrone Queue: der erste Fehlschlag kompensiert sofort.
        $entry = app(IntegrationOutboxService::class)->enqueue($this->organization->id, self::PLUGIN, 'demo.push', ['x' => 1], $key);
        $entry->refresh();
        $this->assertSame(IntegrationOutboxStatus::CompensationRequired, $entry->status);
        $this->calls = 0;

        $case = IntegrationInboxItem::withoutGlobalScopes()
            ->where('dedupe_key', IntegrationInboxItem::DEDUPE_OUTBOX_FAILED . $key)
            ->sole();

        return [$entry, $case];
    }

    public function test_rejected_entry_is_resent_and_delivered(): void {
        [$entry, $case] = $this->failedEntry(new UnprocessableEntityException('Pflichtfeld fehlt', 422));
        $this->assertFalse($case->outboxOutcomeUnclear());

        $this->actingAs($this->admin)
            ->get(route('admin.integration.inbox'))
            ->assertOk()
            ->assertSee(__('integration.outbox.resend.action'))
            // Abgelehnt: direkt senden, ohne den Dialog mit Warnung (gleiche URL, dort als Link).
            ->assertSee('action="' . route('admin.integration.inbox.resend-outbox', $case) . '"', false)
            ->assertDontSee('href="' . route('admin.integration.inbox.resend-outbox.confirm', $case) . '"', false);

        $this->remote = true;
        $this->actingAs($this->admin)
            ->post(route('admin.integration.inbox.resend-outbox', $case))
            ->assertRedirect()
            ->assertSessionHas('success', __('integration.outbox.resend.delivered'));

        $this->assertSame(1, $this->calls);
        $entry->refresh();
        $this->assertSame(IntegrationOutboxStatus::Confirmed, $entry->status);
        $this->assertSame(1, $entry->attempts);
        $this->assertSame(IntegrationInboxStatus::ResolvedLocal, $case->refresh()->status);

        $audit = AuditLog::query()->where('event', 'integration.outbox_resent')->sole();
        $this->assertSame($this->admin->id, (int) $audit->user_id);
        $this->assertSame($entry->id, $audit->changes['outbox_entry']);
        $this->assertSame('demo.push', $audit->changes['operation']);
        $this->assertSame(IntegrationInboxItem::OUTBOX_NOT_EXECUTED, $audit->changes['outcome']);
    }

    public function test_unclear_outcome_requires_explicit_confirmation(): void {
        [$entry, $case] = $this->failedEntry(new RuntimeException('Verbindung nach dem Senden abgebrochen'));
        $this->assertTrue($case->outboxOutcomeUnclear());

        $this->actingAs($this->admin)
            ->get(route('admin.integration.inbox'))
            ->assertOk()
            ->assertSee('href="' . route('admin.integration.inbox.resend-outbox.confirm', $case) . '"', false)
            ->assertDontSee('action="' . route('admin.integration.inbox.resend-outbox', $case) . '"', false);

        $this->remote = true;
        $this->actingAs($this->admin)
            ->from(route('admin.integration.inbox'))
            ->post(route('admin.integration.inbox.resend-outbox', $case))
            ->assertRedirect(route('admin.integration.inbox'))
            ->assertSessionHasErrors('confirmed');

        $this->assertSame(0, $this->calls);
        $this->assertSame(IntegrationOutboxStatus::CompensationRequired, $entry->refresh()->status);
        $this->assertTrue($case->refresh()->isOpen());
        $this->assertSame(0, AuditLog::query()->where('event', 'integration.outbox_resent')->count());

        $this->actingAs($this->admin)
            ->get(route('admin.integration.inbox.resend-outbox.confirm', $case))
            ->assertOk()
            ->assertSee(__('integration.outbox.resend.unclear_title'))
            ->assertSee(__('integration.outbox.resend.confirmed', ['plugin' => 'Fake-resend']))
            ->assertSee('name="confirmed"', false);

        $this->actingAs($this->admin)
            ->post(route('admin.integration.inbox.resend-outbox', $case), ['confirmed' => '1'])
            ->assertRedirect()
            ->assertSessionHas('success', __('integration.outbox.resend.delivered'));

        $this->assertSame(1, $this->calls);
        $this->assertSame(IntegrationOutboxStatus::Confirmed, $entry->refresh()->status);
        $this->assertSame(IntegrationInboxStatus::ResolvedLocal, $case->refresh()->status);
        $this->assertSame(
            IntegrationInboxItem::OUTBOX_UNCLEAR,
            AuditLog::query()->where('event', 'integration.outbox_resent')->sole()->changes['outcome'],
        );
    }

    /** Abbruch durch die Queue und „extern nicht bestätigt“ sagen nichts über die Ankunft. */
    public function test_queue_abort_and_unconfirmed_answer_count_as_unclear(): void {
        [, $unconfirmed] = $this->failedEntry(false, 'op:unconfirmed');
        $this->assertTrue($unconfirmed->outboxOutcomeUnclear());

        Queue::fake();
        $entry = app(IntegrationOutboxService::class)->enqueue($this->organization->id, self::PLUGIN, 'demo.push', [], 'op:timeout');
        (new IntegrationOutboxDeliveryJob($entry->id))->failed(new \Illuminate\Queue\TimeoutExceededException('timed out'));

        $timeout = IntegrationInboxItem::withoutGlobalScopes()->where('dedupe_key', 'outbox-failed:op:timeout')->sole();
        $this->assertTrue($timeout->outboxOutcomeUnclear());

        // Fälle aus der Zeit vor dem Vermerk gelten als unklar.
        $timeout->forceFill(['remote_snapshot' => []])->save();
        $this->assertTrue($timeout->refresh()->outboxOutcomeUnclear());
    }

    public function test_failed_resend_keeps_the_case_open_with_the_new_reason(): void {
        [$entry, $case] = $this->failedEntry(new UnprocessableEntityException('Pflichtfeld fehlt', 422));

        $this->remote = new RuntimeException('Zeitüberschreitung drüben');
        $this->actingAs($this->admin)
            ->post(route('admin.integration.inbox.resend-outbox', $case))
            ->assertRedirect()
            ->assertSessionHas('error', __('integration.outbox.resend.failed', ['reason' => 'Zeitüberschreitung drüben']));

        $this->assertSame(IntegrationOutboxStatus::CompensationRequired, $entry->refresh()->status);
        $case->refresh();
        $this->assertTrue($case->isOpen());
        $this->assertSame('Zeitüberschreitung drüben', $case->display_subtitle);
        // Der zweite Versuch ging hinaus: ab jetzt nur noch mit Bestätigung.
        $this->assertTrue($case->outboxOutcomeUnclear());
        $this->assertSame(1, IntegrationInboxItem::withoutGlobalScopes()->where('dedupe_key', $case->dedupe_key)->count());
    }

    public function test_rejection_after_an_unclear_attempt_stays_unclear(): void {
        [$entry, $case] = $this->failedEntry(new RuntimeException('Zeitüberschreitung'));

        // Der frühere Versuch kann angekommen sein: eine spätere Ablehnung macht den Ausgang nicht sicher.
        $this->remote = new UnprocessableEntityException('Nummer bereits vergeben', 422);
        $this->actingAs($this->admin)
            ->post(route('admin.integration.inbox.resend-outbox', $case), ['confirmed' => '1'])
            ->assertRedirect();

        $this->assertSame(IntegrationOutboxStatus::CompensationRequired, $entry->refresh()->status);
        $this->assertTrue($case->refresh()->outboxOutcomeUnclear());
    }

    public function test_second_requeue_of_the_same_entry_is_refused(): void {
        [$entry] = $this->failedEntry(new UnprocessableEntityException('Pflichtfeld fehlt', 422));
        Queue::fake();
        $outbox = app(IntegrationOutboxService::class);
        // Zwei Anfragen mit demselben geladenen Stand (Doppelklick).
        $second = IntegrationOutboxEntry::withoutGlobalScopes()->findOrFail($entry->id);

        $this->assertTrue($outbox->requeue($entry));
        $this->assertFalse($outbox->requeue($second));

        Queue::assertPushed(IntegrationOutboxDeliveryJob::class, 1);
        $this->assertSame(IntegrationOutboxStatus::Pending, $entry->refresh()->status);
    }

    public function test_running_entry_offers_no_resend(): void {
        [$entry, $case] = $this->failedEntry(new UnprocessableEntityException('Pflichtfeld fehlt', 422));
        $entry->forceFill(['status' => IntegrationOutboxStatus::Pending])->save();

        $this->actingAs($this->admin)
            ->get(route('admin.integration.inbox'))
            ->assertOk()
            ->assertDontSee(route('admin.integration.inbox.resend-outbox', $case), false)
            ->assertDontSee(__('integration.outbox.resend.action'));
        $this->actingAs($this->admin)
            ->post(route('admin.integration.inbox.resend-outbox', $case))
            ->assertNotFound();
        $this->assertSame(0, $this->calls);
    }

    public function test_foreign_organization_gets_404(): void {
        [$entry, $case] = $this->failedEntry(new UnprocessableEntityException('Pflichtfeld fehlt', 422));
        $foreignAdmin = User::factory()->admin()->create(['organization_id' => Organization::factory()->create()->id]);

        $this->remote = true;
        $this->actingAs($foreignAdmin)->post(route('admin.integration.inbox.resend-outbox', $case))->assertNotFound();
        $this->actingAs($foreignAdmin)->get(route('admin.integration.inbox.resend-outbox.confirm', $case))->assertNotFound();

        $this->assertSame(0, $this->calls);
        $this->assertSame(IntegrationOutboxStatus::CompensationRequired, $entry->refresh()->status);
    }

    public function test_user_without_right_gets_403(): void {
        [$entry, $case] = $this->failedEntry(new UnprocessableEntityException('Pflichtfeld fehlt', 422));
        $user = User::factory()->create(['organization_id' => $this->organization->id]);
        $user->assignRole(UserRole::Callcenter->value);

        $this->remote = true;
        $this->actingAs($user)->post(route('admin.integration.inbox.resend-outbox', $case))->assertForbidden();
        $this->actingAs($user)->get(route('admin.integration.inbox.resend-outbox.confirm', $case))->assertForbidden();

        $this->assertSame(0, $this->calls);
        $this->assertSame(IntegrationOutboxStatus::CompensationRequired, $entry->refresh()->status);
    }

    /** Ein Plugin mit eigenen Aktionen am Fall (orgaMAX: eigenes Recht, eigener Prüfweg) wird nicht umgangen. */
    public function test_plugin_with_own_case_actions_is_not_resent_on_the_general_way(): void {
        Queue::fake();
        $entry = app(IntegrationOutboxService::class)->enqueue($this->organization->id, OrgaMaxPlugin::ID, 'payment.push', ['invoice_id' => '5'], 'orgamax:payment:5');
        (new IntegrationOutboxDeliveryJob($entry->id))->failed(new RuntimeException('Ausgang unklar'));
        $case = IntegrationInboxItem::withoutGlobalScopes()->where('dedupe_key', 'outbox-failed:orgamax:payment:5')->sole();

        $this->actingAs($this->admin)
            ->post(route('admin.integration.inbox.resend-outbox', $case), ['confirmed' => '1'])
            ->assertNotFound();

        $this->assertSame(IntegrationOutboxStatus::CompensationRequired, $entry->refresh()->status);
        Queue::assertPushed(IntegrationOutboxDeliveryJob::class, 1);
    }

    public function test_resend_without_dispatcher_is_refused_with_a_message(): void {
        Queue::fake();
        $entry = app(IntegrationOutboxService::class)->enqueue($this->organization->id, 'abgeschaltet', 'demo.push', [], 'op:off');
        (new IntegrationOutboxDeliveryJob($entry->id))->handle(app(IntegrationOutboxService::class), app(IntegrationOutboxDispatcherResolver::class));
        $case = IntegrationInboxItem::withoutGlobalScopes()->where('dedupe_key', 'outbox-failed:op:off')->sole();

        $this->actingAs($this->admin)
            ->post(route('admin.integration.inbox.resend-outbox', $case))
            ->assertRedirect()
            ->assertSessionHas('warning', __('integration.outbox.resend.no_dispatcher', ['plugin' => 'Abgeschaltet']));

        $this->assertSame(IntegrationOutboxStatus::CompensationRequired, $entry->refresh()->status);
        $this->assertTrue($case->refresh()->isOpen());
        Queue::assertPushed(IntegrationOutboxDeliveryJob::class, 1);
    }
}
