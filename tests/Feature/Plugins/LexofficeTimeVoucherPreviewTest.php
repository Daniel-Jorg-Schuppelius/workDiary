<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : LexofficeTimeVoucherPreviewTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Plugins;

use App\Enums\Finance\BillingMode;
use App\Enums\Project\ProjectStatus;
use App\Enums\TimeEntry\TimeEntryKind;
use App\Models\Customer\Customer;
use App\Models\Diary\DiaryEntry;
use App\Models\Integration\ExternalReference;
use App\Models\Platform\User;
use App\Models\Project\Project;
use App\Models\Time\TimeEntry;
use App\Plugins\Lexoffice\LexofficePlugin;
use App\Plugins\Lexoffice\Models\LexofficeTimeVoucher;
use App\Plugins\PluginManager;
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\NumberHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Concerns\{WithOrganization, WithPluginSecrets};
use Tests\Support\FakePluginHttp;
use Tests\TestCase;

/**
 * MVP-1864: „Zeiten als Beleg“ sendet nicht mehr sofort. Die Aktion öffnet
 * eine Vorschau mit Positionen, Summen, Warnungen und offenen Belegen; erst
 * die Bestätigung daraus überträgt an Lexoffice.
 */
final class LexofficeTimeVoucherPreviewTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;
    use WithPluginSecrets;

    private const string VOUCHERS = 'https://api.lexware.io/v1/vouchers*';

    private const array PERIOD = ['from' => '2030-04-01', 'to' => '2030-04-30'];

    private User $accountant;

    private User $admin;

    private Customer $customer;

    private Project $project;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->organization->update(['settings' => ['einvoice' => ['country' => 'DE']]]);
        $this->accountant = User::factory()->buchhaltung()->create(['organization_id' => $this->organization->id]);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->actingAs($this->accountant);
        $this->pluginSecret(LexofficePlugin::ID, ['base_url' => 'https://api.lexware.io/v1', 'api_key' => 'test-key']);
        $this->customer = $this->previewCustomer('K-4711', 'EUR');
        $this->project = $this->previewProject($this->customer, 'Wartung Halle 3');
        app(PluginManager::class)->flushRuntimeCaches();
    }

    public function test_transfer_without_confirmation_opens_the_preview_and_sends_nothing(): void {
        $fake = FakePluginHttp::fake([self::VOUCHERS => FakePluginHttp::response(['id' => 'voucher-a'], 201)]);
        $entry = $this->entry($this->project, '2030-04-01', 60);

        $this->actingAs($this->admin)
            ->from(route('customers.show', $this->customer))
            ->post(route('customers.lexoffice.time-export', $this->customer), self::PERIOD)
            ->assertRedirect(route('customers.show', $this->customer))
            ->assertSessionHas('open_dialog', route('customers.lexoffice.time-export.preview', ['customer' => $this->customer] + self::PERIOD));

        $fake->assertNothingSent();
        $this->assertSame(0, LexofficeTimeVoucher::query()->count());
        $this->assertFalse((bool) $entry->refresh()->exported);
    }

    public function test_preview_shows_positions_and_the_totals_of_the_voucher_sent_after_confirmation(): void {
        $fake = FakePluginHttp::fake([self::VOUCHERS => FakePluginHttp::response(['id' => 'voucher-a'], 201)]);
        $this->entry($this->project, '2030-04-01', 60);
        $this->entry($this->project, '2030-04-02', 30);
        $other = $this->previewProject($this->customer, 'Umbau Lager');
        $this->entry($other, '2030-04-03', 120);
        $outside = $this->entry($this->project, '2030-05-02', 45);

        $preview = app(LexofficePlugin::class)->previewCustomerTime($this->customer, CarbonImmutable::parse('2030-04-01')->startOfDay(), CarbonImmutable::parse('2030-04-30')->endOfDay());
        $response = $this->actingAs($this->admin)
            ->get(route('customers.lexoffice.time-export.preview', ['customer' => $this->customer] + self::PERIOD))
            ->assertOk()
            ->assertSee('Wartung Halle 3')
            ->assertSee('Umbau Lager')
            ->assertSee(__('lexoffice::finance.time_voucher.preview.submit'))
            ->assertSee('name="confirmed" value="1"', false)
            ->assertSee('name="from" value="2030-04-01"', false)
            ->assertSee(route('customers.lexoffice.time-export', $this->customer), false)
            ->assertDontSee('data-flat-repeat-warning', false)
            ->assertDontSee('data-open-time-voucher', false);
        $fake->assertNothingSent();
        $this->assertSame(0, LexofficeTimeVoucher::query()->count());
        $this->assertCount(2, $preview['lines']);
        $this->assertSame(3, $preview['totals']['entries']);
        $this->assertSame(210, $preview['totals']['minutes']);

        $this->actingAs($this->admin)
            ->from(route('customers.show', $this->customer))
            ->post(route('customers.lexoffice.time-export', $this->customer), self::PERIOD + ['confirmed' => 1])
            ->assertRedirect(route('customers.show', $this->customer))
            ->assertSessionHas('success');

        $sent = $this->sentVouchers($fake);
        $this->assertCount(1, $sent);
        $this->assertEqualsWithDelta((float) $sent[0]['totalGrossAmount'], $preview['totals']['gross'], 0.001);
        $this->assertEqualsWithDelta((float) $sent[0]['totalTaxAmount'], $preview['totals']['tax'], 0.001);
        $this->assertEqualsWithDelta(array_sum(array_column($sent[0]['voucherItems'], 'amount')), $preview['totals']['net'], 0.001);
        $this->assertEqualsWithDelta($preview['totals']['net'], array_sum(array_map(static fn (array $line): float => $line['net']->toFloat(), $preview['lines'])), 0.001);
        $this->assertGreaterThan(0.0, $preview['totals']['gross']);
        $response->assertSee(NumberHelper::toGermanFormat($preview['totals']['gross'], 2, withThousandsSeparator: true) . ' €');
        $response->assertSee(NumberHelper::toGermanFormat($preview['totals']['net'], 2, withThousandsSeparator: true) . ' €');
        $this->assertSame(0, TimeEntry::query()->where('exported', false)->whereKeyNot($outside->id)->count());
        $this->assertFalse((bool) $outside->refresh()->exported, 'Zeiten außerhalb des Zeitraums bleiben offen.');
    }

    /** MVP-1850 warnte erst nach dem Anlegen; die Vorschau nennt die erneute Pauschale vor dem Senden. */
    public function test_preview_warns_about_a_repeated_flat_rate_before_sending(): void {
        $this->project->billingRules()->create([
            'organization_id' => $this->organization->id,
            'applies_to_kind' => null,
            'item_type' => 'service',
            'unit_name' => 'Pauschale',
            'net_unit_price' => 250.0,
        ]);
        $order = DiaryEntry::factory()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->accountant->id,
            'project_id' => $this->project->id,
            'customer_id' => $this->customer->id,
            'title' => 'Wartung Kessel 2',
        ]);
        $fake = FakePluginHttp::fake([self::VOUCHERS => FakePluginHttp::response(['id' => 'voucher-1'], 201)]);
        $this->entry($this->project, '2030-04-01', 60)->update(['diary_entry_id' => $order->id]);
        $url = route('customers.lexoffice.time-export.preview', ['customer' => $this->customer] + self::PERIOD);

        $this->actingAs($this->admin)->get($url)->assertOk()->assertDontSee('data-flat-repeat-warning', false);
        app(LexofficePlugin::class)->exportCustomerTime($this->customer, CarbonImmutable::parse('2030-04-01')->startOfDay(), CarbonImmutable::parse('2030-04-30')->endOfDay());
        $late = $this->entry($this->project, '2030-04-02', 30);
        $late->update(['diary_entry_id' => $order->id]);

        $this->actingAs($this->admin)->get($url)
            ->assertOk()
            ->assertSee('data-flat-repeat-warning', false)
            ->assertSee(trans_choice('lexoffice::finance.time_voucher.preview.flat_repeat', 1, ['count' => 1, 'orders' => 'Wartung Kessel 2']))
            ->assertSee('name="confirmed" value="1"', false);

        $this->assertCount(1, $this->sentVouchers($fake), 'Die Vorschau hat einen Beleg gesendet.');
        $this->assertFalse((bool) $late->refresh()->exported);
    }

    public function test_preview_names_an_open_voucher_and_leaves_its_times_out(): void {
        $fake = FakePluginHttp::fake([self::VOUCHERS => FakePluginHttp::response(['message' => 'internal error'], 500)]);
        $this->entry($this->project, '2030-04-01', 60);
        try {
            app(LexofficePlugin::class)->exportCustomerTime($this->customer, CarbonImmutable::parse('2030-04-01')->startOfDay(), CarbonImmutable::parse('2030-04-30')->endOfDay());
            $this->fail('Beleg ohne Antwort von Lexoffice als angelegt gemeldet.');
        } catch (RuntimeException) {
            // Der Beleg bleibt offen.
        }
        $open = LexofficeTimeVoucher::query()->sole();
        $this->entry($this->project, '2030-04-02', 30);
        $requests = count($fake->recorded());

        $preview = app(LexofficePlugin::class)->previewCustomerTime($this->customer, CarbonImmutable::parse('2030-04-01')->startOfDay(), CarbonImmutable::parse('2030-04-30')->endOfDay());
        $this->assertSame(1, $preview['totals']['entries']);
        $this->assertSame(30, $preview['totals']['minutes']);
        $this->assertSame([(int) $open->id], $preview['open']->modelKeys());

        $this->actingAs($this->admin)
            ->get(route('customers.lexoffice.time-export.preview', ['customer' => $this->customer] + self::PERIOD))
            ->assertOk()
            ->assertSee('data-open-time-voucher', false)
            ->assertSee(__('lexoffice::finance.time_voucher.incomplete', ['number' => $open->voucher_number]))
            ->assertSee(__('lexoffice::finance.time_voucher.preview.open_note'))
            ->assertSee('name="confirmed" value="1"', false);
        $this->assertCount($requests, $fake->recorded(), 'Die Vorschau fragt Lexoffice nicht.');
        $this->assertNull($open->refresh()->completed_at);
    }

    public function test_preview_blocks_a_voucher_lexoffice_cannot_carry_and_shows_an_empty_period(): void {
        $fake = FakePluginHttp::fake([self::VOUCHERS => FakePluginHttp::response(['id' => 'voucher-a'], 201)]);
        $foreign = $this->previewCustomer('K-4712', 'USD');
        $this->entry($this->previewProject($foreign, 'Auslandsprojekt'), '2030-04-01', 60);

        $this->actingAs($this->admin)
            ->get(route('customers.lexoffice.time-export.preview', ['customer' => $foreign] + self::PERIOD))
            ->assertOk()
            ->assertSee('data-time-voucher-blocked', false)
            ->assertSee(__('lexoffice::finance.tax_case.time_voucher_currency', ['currency' => 'USD']))
            ->assertDontSee('name="confirmed"', false);

        // Ohne offene Zeiten: Hinweis statt Tabelle, nichts zu bestätigen.
        $this->actingAs($this->admin)
            ->get(route('customers.lexoffice.time-export.preview', ['customer' => $this->customer] + self::PERIOD))
            ->assertOk()
            ->assertSee(__('Keine abrechenbaren, noch nicht übertragenen Zeiten im Zeitraum.'))
            ->assertDontSee('name="confirmed"', false);

        $this->actingAs($this->admin)
            ->get(route('customers.lexoffice.time-export.preview', ['customer' => $this->customer, 'from' => '2030-04-30', 'to' => '2030-04-01']))
            ->assertSessionHasErrors('to');
        $fake->assertNothingSent();
    }

    public function test_preview_needs_the_right_to_change_the_customer(): void {
        FakePluginHttp::fake([]);
        $user = User::factory()->user()->create(['organization_id' => $this->organization->id]);

        $this->actingAs($user)
            ->get(route('customers.lexoffice.time-export.preview', ['customer' => $this->customer] + self::PERIOD))
            ->assertForbidden();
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

    private function previewCustomer(string $number, string $currency): Customer {
        $customer = Customer::query()->create([
            'organization_id' => $this->organization->id,
            'name' => 'Kunde ' . $number,
            'number' => $number,
            'email' => 'buchhaltung@kunde.example',
            'country' => 'DE',
            'currency' => $currency,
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

    private function previewProject(Customer $customer, string $name): Project {
        return Project::factory()->create([
            'organization_id' => $this->organization->id,
            'customer_id' => $customer->id,
            'name' => $name,
            'status' => ProjectStatus::Active->value,
            'is_default' => false,
        ]);
    }

    private function entry(Project $project, string $date, int $minutes): TimeEntry {
        return TimeEntry::create([
            'organization_id' => $this->organization->id,
            'project_id' => $project->id,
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
