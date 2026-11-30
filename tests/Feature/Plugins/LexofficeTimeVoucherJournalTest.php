<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : LexofficeTimeVoucherJournalTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Plugins;

use APIToolkit\Exceptions\ApiException;
use App\Enums\Finance\BillingMode;
use App\Enums\Project\ProjectStatus;
use App\Enums\TimeEntry\TimeEntryKind;
use App\Models\Customer\Customer;
use App\Models\Integration\ExternalReference;
use App\Models\Platform\User;
use App\Models\Project\Project;
use App\Models\Time\TimeEntry;
use App\Models\Travel\Expense;
use App\Plugins\Lexoffice\LexofficePlugin;
use App\Plugins\Lexoffice\Models\LexofficeTimeVoucher;
use App\Plugins\Lexoffice\Services\LexofficeTimeVouchers;
use App\Plugins\PluginManager;
use App\Support\MorphMap;
use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Psr\Http\Message\RequestInterface;
use RuntimeException;
use Tests\Concerns\{WithOrganization, WithPluginSecrets};
use Tests\Support\FakePluginHttp;
use Tests\TestCase;

/**
 * MVP-1856: Jeder Zeitbeleg hat einen eigenen Datensatz, an dem seine
 * Fremdreferenz hängt. Am Kunden trug `extref_unique` nur eine Referenz — der
 * zweite Beleg scheiterte, nachdem Lexoffice ihn schon angelegt hatte, und
 * die Zeiten blieben offen.
 */
final class LexofficeTimeVoucherJournalTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;
    use WithPluginSecrets;

    private const string VOUCHERS = 'https://api.lexware.io/v1/vouchers*';

    private User $accountant;

    private Customer $customer;

    private Project $project;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->organization->update(['settings' => ['einvoice' => ['country' => 'DE']]]);
        $this->accountant = User::factory()->buchhaltung()->create(['organization_id' => $this->organization->id]);
        $this->actingAs($this->accountant);
        $this->pluginSecret(LexofficePlugin::ID, ['base_url' => 'https://api.lexware.io/v1', 'api_key' => 'test-key']);
        $this->customer = $this->customer('K-4711');
        $this->project = Project::factory()->create([
            'organization_id' => $this->organization->id,
            'customer_id' => $this->customer->id,
            'name' => 'Wartung Halle 3',
            'status' => ProjectStatus::Active->value,
            'is_default' => false,
        ]);
    }

    public function test_two_vouchers_in_a_row_get_consecutive_numbers_and_their_own_records(): void {
        $fake = FakePluginHttp::fake([self::VOUCHERS => [
            FakePluginHttp::response(['id' => 'voucher-a'], 201),
            FakePluginHttp::response(['id' => 'voucher-b'], 201),
        ]]);

        $this->entry('2030-04-01', 60);
        $first = $this->export();
        $this->entry('2030-04-02', 30);
        $second = $this->export();

        $this->assertSame('voucher-a', $first['external_id']);
        $this->assertSame('voucher-b', $second['external_id']);
        $this->assertSame(['ZE-K-4711-20300430-1', 'ZE-K-4711-20300430-2'], array_column($this->sentVouchers($fake), 'voucherNumber'));
        $this->assertSame(0, TimeEntry::query()->where('exported', false)->count());

        $vouchers = LexofficeTimeVoucher::query()->orderBy('id')->get();
        $this->assertSame(['ZE-K-4711-20300430-1', 'ZE-K-4711-20300430-2'], $vouchers->pluck('voucher_number')->all());
        $this->assertSame(['voucher-a', 'voucher-b'], $vouchers->pluck('external_id')->all());
        $this->assertSame([], $vouchers->whereNull('completed_at')->all());
        $this->assertSame('2030-04-01', $vouchers[0]->service_starts_on?->toDateString());
        $this->assertSame('2030-04-30', $vouchers[0]->service_ends_on?->toDateString());

        $references = $this->voucherReferences();
        $this->assertSame([MorphMap::alias(LexofficeTimeVoucher::class)], $references->pluck('referenceable_type')->unique()->values()->all());
        $this->assertSame($vouchers->modelKeys(), $references->pluck('referenceable_id')->map(static fn (mixed $id): int => (int) $id)->all());
        $this->assertSame(['voucher-a', 'voucher-b'], $references->pluck('external_id')->all());
    }

    public function test_customer_panel_lists_both_vouchers(): void {
        FakePluginHttp::fake([self::VOUCHERS => [
            FakePluginHttp::response(['id' => 'voucher-panel-a'], 201),
            FakePluginHttp::response(['id' => 'voucher-panel-b'], 201),
        ]]);
        $this->entry('2030-04-01', 60);
        $this->export();
        $this->entry('2030-04-02', 30);
        $this->export();
        app(PluginManager::class)->flushRuntimeCaches();

        $this->actingAs(User::factory()->admin()->create(['organization_id' => $this->organization->id]))
            ->get(route('customers.show', $this->customer))
            ->assertOk()
            ->assertSee(__('Letzte Belege'))
            ->assertSee('voucher-panel-a')
            ->assertSee('voucher-panel-b');
    }

    public function test_time_voucher_source_returns_every_voucher_with_its_period(): void {
        FakePluginHttp::fake([self::VOUCHERS => [
            FakePluginHttp::response(['id' => 'voucher-april'], 201),
            FakePluginHttp::response(['id' => 'voucher-may'], 201),
        ]]);
        $this->entry('2030-04-10', 60);
        $this->export();
        $this->entry('2030-05-10', 60);
        $this->export('2030-05-01', '2030-05-31');
        // Eine Auslage trägt denselben Referenztyp an einem anderen Ziel und gehört nicht dazu.
        ExternalReference::create([
            'organization_id' => $this->organization->id,
            'plugin_id' => LexofficePlugin::ID,
            'external_type' => LexofficePlugin::EXT_TYPE_VOUCHER,
            'referenceable_type' => MorphMap::alias(Expense::class),
            'referenceable_id' => 4711,
            'external_id' => 'voucher-expense',
            'synced_at' => now(),
        ]);

        $found = app(LexofficeTimeVouchers::class)->timeVouchers($this->customer);

        $this->assertSame(['voucher-april', 'voucher-may'], array_map(static fn (array $voucher): string => $voucher['reference']->external_id, $found));
        $this->assertSame(
            [['2030-04-01', '2030-04-30'], ['2030-05-01', '2030-05-31']],
            array_map(static fn (array $voucher): array => [$voucher['from']->toDateString(), $voucher['to']->toDateString()], $found),
        );
        $this->assertSame("Lexoffice-Zeitbeleg #{$found[0]['reference']->id}", $found[0]['label']);
        $this->assertSame([], app(LexofficeTimeVouchers::class)->timeVouchers($this->customer('K-4712')));
    }

    /** Eine Ablehnung (4xx) hat nichts angelegt: kein Datensatz bleibt, die Nummer wird wiederverwendet. */
    public function test_rejected_voucher_leaves_no_record_and_the_times_stay_open(): void {
        $fake = FakePluginHttp::fake([self::VOUCHERS => [
            FakePluginHttp::response(['message' => 'bad request'], 400),
            FakePluginHttp::response(['id' => 'voucher-after-fix'], 201),
        ]]);
        $this->entry('2030-04-01', 60);

        try {
            $this->export();
            $this->fail('Abgelehnter Beleg als angelegt gemeldet.');
        } catch (ApiException $e) {
            $this->assertSame(400, $e->getCode());
        }

        $this->assertSame(0, LexofficeTimeVoucher::query()->count());
        $this->assertSame(1, TimeEntry::query()->where('exported', false)->count());
        $this->assertCount(0, $this->voucherReferences());

        $this->assertSame('voucher-after-fix', $this->export()['external_id']);
        $this->assertSame(['ZE-K-4711-20300430-1', 'ZE-K-4711-20300430-1'], array_column($this->sentVouchers($fake), 'voucherNumber'));
        $this->assertSame(0, TimeEntry::query()->where('exported', false)->count());
    }

    /**
     * Bricht die Übernahme nach dem Anlegen in Lexoffice ab, bleibt der Beleg
     * mit seiner ID offen sichtbar; die nächste Übertragung schließt ihn ab,
     * ohne die Zeiten ein zweites Mal zu senden.
     */
    public function test_failure_after_the_api_call_is_completed_by_the_next_run_without_sending_again(): void {
        $fake = FakePluginHttp::fake([self::VOUCHERS => FakePluginHttp::response(['id' => 'voucher-kept'], 201)]);
        $entry = $this->entry('2030-04-01', 60);
        $fail = true;
        LexofficeTimeVoucher::updating(static function (LexofficeTimeVoucher $voucher) use (&$fail): void {
            if ($fail && $voucher->isDirty('completed_at')) {
                throw new RuntimeException('Abbruch der Übernahme');
            }
        });

        try {
            $this->export();
            $this->fail('Übernahme trotz Abbruch gemeldet.');
        } catch (RuntimeException $e) {
            $this->assertSame('Abbruch der Übernahme', $e->getMessage());
        }

        $open = LexofficeTimeVoucher::query()->sole();
        $this->assertSame('voucher-kept', $open->external_id);
        $this->assertNull($open->completed_at);
        $this->assertSame([(int) $entry->id], $open->time_entry_ids);
        $this->assertFalse((bool) $entry->refresh()->exported, 'Die Übernahme läuft in einem Zug: ohne Abschluss ist nichts markiert.');
        $this->assertCount(0, $this->voucherReferences());
        app(PluginManager::class)->flushRuntimeCaches();
        $this->actingAs(User::factory()->admin()->create(['organization_id' => $this->organization->id]))
            ->get(route('customers.show', $this->customer))
            ->assertOk()
            ->assertSee(__('lexoffice::finance.time_voucher.incomplete', ['number' => 'ZE-K-4711-20300430-1']));

        $fail = false;
        $result = $this->actingAs($this->accountant)->export();

        $this->assertSame('voucher-kept', $result['external_id']);
        $this->assertCount(1, $this->sentVouchers($fake), 'Die Zeiten gingen ein zweites Mal an Lexoffice.');
        $this->assertTrue((bool) $entry->refresh()->exported);
        $this->assertNotNull($open->refresh()->completed_at);
        $reference = $this->voucherReferences()->sole();
        $this->assertSame((int) $open->id, (int) $reference->referenceable_id);
        $this->assertSame('voucher-kept', $reference->external_id);
    }

    /**
     * Ohne Antwort (5xx, Zeitüberschreitung) ist offen, ob Lexoffice angelegt
     * hat: Der Datensatz sperrt, nach der Frist fragt der nächste Lauf über
     * die Belegnummer nach und übernimmt den gefundenen Beleg.
     */
    public function test_unclear_outcome_blocks_and_adopts_the_voucher_found_by_its_number(): void {
        $fake = FakePluginHttp::fake([self::VOUCHERS => static fn (RequestInterface $request) => $request->getMethod() === 'POST'
            ? FakePluginHttp::response(['message' => 'internal error'], 500)
            : FakePluginHttp::response(['content' => [['id' => 'voucher-found', 'voucherNumber' => 'ZE-K-4711-20300430-1']], 'totalElements' => 1])]);
        $entry = $this->entry('2030-04-01', 60);
        $unclear = (string) __('lexoffice::finance.time_voucher.outcome_unclear', ['number' => 'ZE-K-4711-20300430-1']);

        $this->assertSame($unclear, $this->exportFailure());
        $open = LexofficeTimeVoucher::query()->sole();
        $this->assertNull($open->external_id);
        $this->assertNull($open->completed_at);
        $this->assertFalse((bool) $entry->refresh()->exported);
        $sent = count($this->sentVouchers($fake));

        // Innerhalb der Frist: weder Nachfrage noch neuer Beleg.
        $requests = count($fake->recorded());
        $this->assertSame($unclear, $this->exportFailure());
        $this->assertCount($requests, $fake->recorded());

        $this->travel(3)->minutes();
        $result = $this->export();

        $this->assertSame('voucher-found', $result['external_id']);
        $this->assertCount($sent, $this->sentVouchers($fake), 'Der Beleg wurde erneut gesendet statt übernommen.');
        $this->assertTrue((bool) $entry->refresh()->exported);
        $this->assertSame('voucher-found', $open->refresh()->external_id);
        $this->assertNotNull($open->completed_at);
        $this->assertSame((int) $open->id, (int) $this->voucherReferences()->sole()->referenceable_id);
    }

    /** Kennt Lexoffice die Belegnummer nach der Frist nicht, entfällt der offene Datensatz und die Zeiten gehen neu hinaus. */
    public function test_unclear_outcome_without_a_voucher_in_lexoffice_sends_the_times_again(): void {
        $down = true;
        $fake = FakePluginHttp::fake([self::VOUCHERS => static function (RequestInterface $request) use (&$down) {
            if ($request->getMethod() !== 'POST') {
                return FakePluginHttp::response(['content' => [], 'totalElements' => 0]);
            }

            return $down ? FakePluginHttp::response(['message' => 'internal error'], 500) : FakePluginHttp::response(['id' => 'voucher-second-try'], 201);
        }]);
        $entry = $this->entry('2030-04-01', 60);

        $this->exportFailure();
        $sent = count($this->sentVouchers($fake));
        $down = false;
        $this->travel(3)->minutes();
        $result = $this->export();

        $this->assertSame('voucher-second-try', $result['external_id']);
        $this->assertCount($sent + 1, $this->sentVouchers($fake));
        $voucher = LexofficeTimeVoucher::query()->sole();
        $this->assertSame('ZE-K-4711-20300430-1', $voucher->voucher_number);
        $this->assertNotNull($voucher->completed_at);
        $this->assertTrue((bool) $entry->refresh()->exported);
    }

    /**
     * Bestand: je Referenz am Kunden ein Datensatz, die Referenz behält ihre
     * ID; andere Belegreferenzen bleiben. Der Rückweg hängt zurück, solange je
     * Kunde nur ein Beleg existiert.
     */
    public function test_migration_moves_existing_references_to_their_own_records_and_back(): void {
        $withPayload = $this->legacyReference($this->customer, 'voucher-old-1', [
            'voucherNumber' => 'ZE-K-4711-20300331-1',
            'remark' => 'Zeiterfassung 01.03.2030 – 31.03.2030: Wartung Halle 3',
        ]);
        $other = $this->customer('K-4712');
        $withoutPayload = $this->legacyReference($other, 'voucher-old-2', null);
        $expense = ExternalReference::create([
            'organization_id' => $this->organization->id,
            'plugin_id' => LexofficePlugin::ID,
            'external_type' => LexofficePlugin::EXT_TYPE_VOUCHER,
            'referenceable_type' => MorphMap::alias(Expense::class),
            'referenceable_id' => 4711,
            'external_id' => 'voucher-expense',
            'synced_at' => now(),
        ]);
        $contact = ExternalReference::query()->where('external_type', LexofficePlugin::EXT_TYPE_CONTACT)->where('referenceable_id', $this->customer->id)->sole();
        $migration = $this->migration();

        $migration->up();

        $moved = $withPayload->fresh();
        $this->assertNotNull($moved, 'Die Referenz behält ihre ID.');
        $this->assertSame(MorphMap::alias(LexofficeTimeVoucher::class), $moved->referenceable_type);
        $voucher = LexofficeTimeVoucher::query()->findOrFail($moved->referenceable_id);
        $this->assertSame((int) $this->customer->id, (int) $voucher->customer_id);
        $this->assertSame((int) $this->organization->id, (int) $voucher->organization_id);
        $this->assertSame('ZE-K-4711-20300331-1', $voucher->voucher_number);
        $this->assertSame('voucher-old-1', $voucher->external_id);
        $this->assertSame('2030-03-01', $voucher->service_starts_on?->toDateString());
        $this->assertSame('2030-03-31', $voucher->service_ends_on?->toDateString());
        $this->assertNotNull($voucher->completed_at);

        $bare = LexofficeTimeVoucher::query()->findOrFail($withoutPayload->fresh()?->referenceable_id);
        $this->assertSame((int) $other->id, (int) $bare->customer_id);
        $this->assertNull($bare->voucher_number);
        $this->assertNull($bare->service_starts_on);
        $this->assertNotNull($bare->completed_at);

        $this->assertSame(MorphMap::alias(Expense::class), $expense->fresh()?->referenceable_type);
        $this->assertSame($this->customer->getMorphClass(), $contact->fresh()?->referenceable_type);
        $this->assertSame(['voucher-old-1'], array_map(static fn (array $found): string => $found['reference']->external_id, app(LexofficeTimeVouchers::class)->timeVouchers($this->customer)));

        // Der nächste Beleg zählt den Bestand mit.
        $fake = FakePluginHttp::fake([self::VOUCHERS => FakePluginHttp::response(['id' => 'voucher-new'], 201)]);
        $this->entry('2030-04-01', 60);
        $this->export();
        $this->assertSame(['ZE-K-4711-20300430-2'], array_column($this->sentVouchers($fake), 'voucherNumber'));

        // Mit zwei Belegen je Kunde passt der alte Stand nicht mehr unter `extref_unique`.
        try {
            $migration->down();
            $this->fail('Rückweg trotz mehrerer Belege eines Kunden.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('lexoffice_time_vouchers', $e->getMessage());
        }
        $this->assertSame(MorphMap::alias(LexofficeTimeVoucher::class), $withPayload->fresh()?->referenceable_type, 'Der Rückweg bricht ab, bevor er etwas ändert.');

        $second = ExternalReference::query()->where('external_id', 'voucher-new')->sole();
        LexofficeTimeVoucher::query()->whereKey($second->referenceable_id)->delete();
        $second->delete();
        $migration->down();

        $this->assertSame($this->customer->getMorphClass(), $withPayload->fresh()?->referenceable_type);
        $this->assertSame((int) $this->customer->id, (int) $withPayload->fresh()?->referenceable_id);
        $this->assertSame((int) $other->id, (int) $withoutPayload->fresh()?->referenceable_id);
        $this->assertSame(0, LexofficeTimeVoucher::query()->count());
        $this->assertSame(MorphMap::alias(Expense::class), $expense->fresh()?->referenceable_type);
    }

    private function migration(): Migration {
        return require app_path('Plugins/Lexoffice/Database/Migrations/2027_05_05_100100_move_lexoffice_time_voucher_references.php');
    }

    /** @param array<string, mixed>|null $payload */
    private function legacyReference(Customer $customer, string $externalId, ?array $payload): ExternalReference {
        return ExternalReference::create([
            'organization_id' => $this->organization->id,
            'plugin_id' => LexofficePlugin::ID,
            'external_type' => LexofficePlugin::EXT_TYPE_VOUCHER,
            'referenceable_type' => $customer->getMorphClass(),
            'referenceable_id' => $customer->id,
            'external_id' => $externalId,
            'payload' => $payload,
            'synced_at' => '2030-04-02 10:00:00',
        ]);
    }

    /** @return array{external_id: string, external_type: string, payload?: array<string, mixed>, warnings?: list<string>} */
    private function export(string $from = '2030-04-01', string $to = '2030-04-30'): array {
        return app(LexofficePlugin::class)->exportCustomerTime($this->customer, CarbonImmutable::parse($from)->startOfDay(), CarbonImmutable::parse($to)->endOfDay());
    }

    private function exportFailure(): string {
        try {
            $this->export();
        } catch (RuntimeException $e) {
            return $e->getMessage();
        }
        $this->fail('Beleg ohne Antwort von Lexoffice als angelegt gemeldet.');
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, ExternalReference> */
    private function voucherReferences(): \Illuminate\Database\Eloquent\Collection {
        return ExternalReference::query()
            ->where('plugin_id', LexofficePlugin::ID)
            ->where('external_type', LexofficePlugin::EXT_TYPE_VOUCHER)
            ->orderBy('id')
            ->get();
    }

    /** @return list<array<string, mixed>> gesendete Belege in Reihenfolge */
    private function sentVouchers(FakePluginHttp $fake): array {
        $sent = [];
        foreach ($fake->recorded() as $entry) {
            $request = $entry['request'];
            if ($request->getMethod() === 'POST' && str_contains((string) $request->getUri(), '/vouchers')) {
                $sent[] = (array) json_decode((string) $request->getBody(), true);
            }
        }

        return $sent;
    }

    private function customer(string $number): Customer {
        $customer = Customer::query()->create([
            'organization_id' => $this->organization->id,
            'name' => 'Kunde ' . $number,
            'number' => $number,
            'email' => 'buchhaltung@kunde.example',
            'country' => 'DE',
            'currency' => 'EUR',
            'hourly_rate' => '90.00',
            'billing_mode' => BillingMode::Lexoffice,
            'created_by' => $this->accountant->id,
        ]);
        ExternalReference::create([
            'organization_id' => $this->organization->id,
            'plugin_id' => LexofficePlugin::ID,
            'external_type' => LexofficePlugin::EXT_TYPE_CONTACT,
            'referenceable_type' => $customer->getMorphClass(),
            'referenceable_id' => $customer->id,
            'external_id' => 'e5b7a6c4-1f2d-4c3b-9a8e-7d6c5b4a3f' . substr($number, -2),
            'synced_at' => now(),
        ]);

        return $customer;
    }

    private function entry(string $date, int $minutes): TimeEntry {
        return TimeEntry::create([
            'organization_id' => $this->organization->id,
            'project_id' => $this->project->id,
            'user_id' => $this->accountant->id,
            'date' => $date,
            'minutes' => $minutes,
            'kind' => TimeEntryKind::Work->value,
            'billable' => true,
            'exported' => false,
            'hourly_rate' => '90.00',
        ]);
    }
}
