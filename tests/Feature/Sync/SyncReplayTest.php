<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SyncReplayTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Enums\Sync\SyncCommandStatus;
use App\Models\Integration\SyncCommand;
use App\Models\Platform\User;
use App\Models\Time\Attendance;
use App\Services\Attendance\Sync\AttendanceSyncHandler;
use App\Services\Sync\Contracts\SyncCommandHandler;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\{Carbon, Str};
use Illuminate\Support\Facades\{Exceptions, Log};
use Illuminate\Testing\TestResponse;
use PDOException;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;
use Throwable;

/**
 * Wiederholung eines Offline-Befehls (MVP-1873): ging die erste Antwort
 * verloren, bekommt das Gerät die gespeicherte Antwort — Ablehnung und
 * Konflikt mit ihren Angaben, nur ein angewendeter Befehl ist `duplicate`.
 * Ein vorübergehender Datenbankfehler wird nicht gespeichert und nicht
 * beantwortet; der Befehl bleibt in der Outbox des Geräts.
 */
final class SyncReplayTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $user;

    protected function setUp(): void {
        parent::setUp();
        $this->travelTo(Carbon::parse('2030-01-16 18:00:00'));
        $this->setUpOrganization(['timezone' => 'UTC']);
        $this->user = User::factory()->user()->create(['organization_id' => $this->organization->id]);
    }

    /** @param array<string, mixed> $command */
    private function send(array $command): TestResponse {
        return $this->actingAs($this->user)->postJson(route('api.internal.sync.commands'), ['commands' => [$command]]);
    }

    public function test_a_replayed_rejection_comes_back_as_rejection_with_its_errors(): void {
        // Offener Stempel: ein zweites Einstempeln wird fachlich abgelehnt.
        $this->send(['client_uuid' => (string) Str::uuid(), 'type' => 'attendance.clock-in', 'payload' => ['started_at' => now()->subHour()->toIso8601String()]])
            ->assertJsonPath('results.0.status', 'applied');
        $command = ['client_uuid' => (string) Str::uuid(), 'type' => 'attendance.clock-in', 'payload' => ['started_at' => now()->toIso8601String()]];

        $first = $this->send($command)->assertOk()->assertJsonPath('results.0.status', 'rejected');
        $errors = $first->json('results.0.errors');
        $this->assertNotEmpty($errors);

        // Die erste Antwort ging verloren, das Gerät sendet erneut: vorher `duplicate`, der Befehl verschwand ohne Meldung.
        $second = $this->send($command)->assertOk()->assertJsonPath('results.0.status', 'rejected');
        $this->assertSame($errors, $second->json('results.0.errors'));
        $this->assertNull($second->json('results.0.ref'));
        $this->assertSame(1, SyncCommand::query()->where('client_uuid', $command['client_uuid'])->count());
        $this->assertSame(1, Attendance::query()->where('user_id', $this->user->id)->count());
    }

    public function test_a_replayed_conflict_comes_back_with_the_server_state(): void {
        $attendance = Attendance::factory()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->user->id,
            'started_at' => '2030-01-16 08:00:00',
            'ended_at' => '2030-01-16 16:00:00',
            'date' => '2030-01-16',
        ]);
        $stale = $attendance->correctionVersion();
        $attendance->forceFill(['started_at' => '2030-01-16 09:00:00'])->save();
        $command = [
            'client_uuid' => (string) Str::uuid(),
            'type' => 'attendance.correct',
            'payload' => ['attendance' => $attendance->sqid, 'base_version' => $stale, 'started_at' => '2030-01-16T07:30', 'reason' => 'Vergessen auszustempeln, Baustelle ohne Empfang am Nachmittag.'],
        ];

        $first = $this->send($command)->assertOk()->assertJsonPath('results.0.status', 'conflict');
        $conflict = $first->json('results.0.conflict');
        $this->assertNotEmpty($conflict['server'] ?? null);
        $this->assertNotEmpty($conflict['current_version'] ?? null);

        $second = $this->send($command)->assertOk()->assertJsonPath('results.0.status', 'conflict');
        $this->assertSame($first->json('results.0.errors'), $second->json('results.0.errors'));
        $this->assertSame($conflict, $second->json('results.0.conflict'), 'Ohne Serverstand fehlten dem Gerät die Auswege des Konflikts.');
        $row = SyncCommand::query()->where('client_uuid', $command['client_uuid'])->sole();
        $this->assertSame(SyncCommandStatus::Conflict, $row->result_status);
        $this->assertSame($conflict, $row->result_conflict);
    }

    public function test_an_applied_command_is_still_a_duplicate(): void {
        $command = ['client_uuid' => (string) Str::uuid(), 'type' => 'attendance.clock-in', 'payload' => ['started_at' => now()->toIso8601String()]];

        $first = $this->send($command)->assertJsonPath('results.0.status', 'applied');
        $second = $this->send($command)->assertOk()->assertJsonPath('results.0.status', 'duplicate');

        $this->assertSame($first->json('results.0.ref'), $second->json('results.0.ref'));
        $this->assertNull($second->json('results.0.errors'));
        $this->assertSame(1, Attendance::query()->where('user_id', $this->user->id)->count());
    }

    public function test_a_deadlock_is_neither_stored_nor_answered_and_the_resend_applies(): void {
        Exceptions::fake();
        $handler = new SyncReplayScriptedHandler([
            new QueryException('mysql', 'insert into `geheime_tabelle` (`a`) values (?)', [1], new PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction')),
        ]);
        $this->app->instance(AttendanceSyncHandler::class, $handler);
        $command = ['client_uuid' => (string) Str::uuid(), 'type' => 'attendance.clock-in', 'payload' => []];

        $first = $this->send($command)->assertOk();

        // Keine Antwort zu diesem Befehl: das Gerät behält ihn in der Outbox.
        $this->assertSame([], $first->json('results'));
        $this->assertStringNotContainsString('geheime_tabelle', (string) $first->getContent());
        $this->assertSame(0, SyncCommand::query()->where('client_uuid', $command['client_uuid'])->count());
        // Der Fehler steht im Protokoll (je nach Transaktionstiefe als Query- oder DeadlockException).
        Exceptions::assertReportedCount(1);

        // Beim nächsten Senden läuft der Befehl durch — vorher stand er als endgültige Ablehnung im Register.
        $this->send($command)->assertOk()->assertJsonPath('results.0.status', 'applied')->assertJsonPath('results.0.ref', 'probe:' . $this->user->id);
        $this->assertSame(2, $handler->calls);
    }

    /** MVP-1879: Scheitert derselbe Befehl immer wieder „vorübergehend“, wird er nach fünf Versuchen abgelehnt. */
    public function test_a_command_that_keeps_deadlocking_is_rejected_after_five_attempts(): void {
        Exceptions::fake();
        Log::spy();
        $handler = new SyncReplayScriptedHandler(array_fill(0, 6, self::deadlock()));
        $this->app->instance(AttendanceSyncHandler::class, $handler);
        $command = ['client_uuid' => (string) Str::uuid(), 'type' => 'attendance.clock-in', 'payload' => []];

        foreach (range(1, 4) as $attempt) {
            $this->assertSame([], $this->send($command)->assertOk()->json('results'), 'Versuch ' . $attempt);
        }
        $this->assertSame(0, SyncCommand::query()->where('client_uuid', $command['client_uuid'])->count());

        $fifth = $this->send($command)->assertOk()->assertJsonPath('results.0.status', 'rejected');

        $this->assertSame(['command' => [__('sync.error.failed')]], $fifth->json('results.0.errors'));
        $this->assertStringNotContainsString('geheime_tabelle', (string) $fifth->getContent());
        $row = SyncCommand::query()->where('client_uuid', $command['client_uuid'])->sole();
        $this->assertSame(SyncCommandStatus::Rejected, $row->result_status);
        Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context): bool => $context['client_uuid'] === $command['client_uuid']
            && $context['user_id'] === $this->user->id
            && $context['type'] === 'attendance.clock-in'
            && $context['attempts'] === 5);

        // Die Ablehnung steht im Register: eine weitere Wiederholung führt nichts mehr aus.
        $this->send($command)->assertOk()->assertJsonPath('results.0.status', 'rejected');
        $this->assertSame(5, $handler->calls);
    }

    /** MVP-1879: Unterhalb der Grenze bleibt alles wie bisher, und der Zähler gilt je Befehl. */
    public function test_attempts_are_counted_per_command_and_a_late_success_applies(): void {
        Exceptions::fake();
        $handler = new SyncReplayScriptedHandler(array_fill(0, 4, self::deadlock()));
        $this->app->instance(AttendanceSyncHandler::class, $handler);
        $stuck = ['client_uuid' => (string) Str::uuid(), 'type' => 'attendance.clock-in', 'payload' => []];
        $other = ['client_uuid' => (string) Str::uuid(), 'type' => 'attendance.clock-in', 'payload' => []];

        foreach (range(1, 3) as $attempt) {
            $this->assertSame([], $this->send($stuck)->json('results'));
        }
        // Vierter Deadlock trifft einen anderen Befehl: sein Zähler beginnt bei eins.
        $this->assertSame([], $this->send($other)->json('results'));

        $this->send($stuck)->assertJsonPath('results.0.status', 'applied');
        $this->send($other)->assertJsonPath('results.0.status', 'applied');
        $this->assertSame(0, SyncCommand::query()->where('result_status', SyncCommandStatus::Rejected->value)->count());
    }

    private static function deadlock(): QueryException {
        return new QueryException('mysql', 'insert into `geheime_tabelle` (`a`) values (?)', [1], new PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction'));
    }

    public function test_a_permanent_database_error_is_rejected_without_the_database_text(): void {
        Exceptions::fake();
        $handler = new SyncReplayScriptedHandler([
            new QueryException('mysql', 'insert into `geheime_tabelle` (`a`) values (?)', [1], new PDOException("SQLSTATE[23000]: Integrity constraint violation: 1048 Column 'a' cannot be null")),
        ]);
        $this->app->instance(AttendanceSyncHandler::class, $handler);
        $command = ['client_uuid' => (string) Str::uuid(), 'type' => 'attendance.clock-in', 'payload' => []];

        $response = $this->send($command)->assertOk()->assertJsonPath('results.0.status', 'rejected');

        $this->assertSame(['command' => [__('sync.error.failed')]], $response->json('results.0.errors'));
        $this->assertStringNotContainsString('geheime_tabelle', (string) $response->getContent());
        $this->assertStringNotContainsString('SQLSTATE', (string) $response->getContent());
        $row = SyncCommand::query()->where('client_uuid', $command['client_uuid'])->sole();
        $this->assertSame([SyncCommandStatus::Rejected, ['command' => [__('sync.error.failed')]]], [$row->result_status, $row->result_errors]);
        Exceptions::assertReported(QueryException::class);
    }
}

/** Handler, der seine Fehler der Reihe nach wirft und danach anwendet. */
final class SyncReplayScriptedHandler implements SyncCommandHandler {
    public int $calls = 0;

    /** @param list<Throwable> $failures */
    public function __construct(private array $failures) {}

    public function types(): array {
        return ['attendance.clock-in'];
    }

    public function handle(User $user, string $type, array $payload): string {
        $this->calls++;
        $failure = array_shift($this->failures);
        if ($failure instanceof Throwable) {
            throw $failure;
        }

        return 'probe:' . $user->id;
    }
}
