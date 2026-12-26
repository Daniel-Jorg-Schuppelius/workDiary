<?php
/*
 * Created on   : Fri Oct 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DatevOnlineTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Plugins\DatevOnline;

use App\Enums\Invoicing\InvoiceStatus;
use App\Models\Customer\Customer;
use App\Models\Finance\DatevBookingBatch;
use App\Models\Invoicing\Invoice;
use App\Models\Platform\User;
use App\Plugins\DatevOnline\Api\DatevOnlineOAuth;
use App\Plugins\DatevOnline\Enums\{DatevConnectionStatus, DatevTransferKind, DatevTransferStatus};
use App\Plugins\DatevOnline\Models\{DatevOnlineConnection, DatevOnlineTransfer};
use App\Services\Finance\DatevBookingService;
use App\Support\Tz;
use GuzzleHttp\{Client as GuzzleClient, HandlerStack};
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Psr\Http\Message\RequestInterface;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\{WithOrganization, WithPluginSecrets};
use Tests\Support\FakePluginHttp;
use Tests\TestCase;

/** MVP-122: Login mit DATEV, Mandantenwahl, EXTF-Import mit Jobstatus, nächtlicher Belegupload. */
final class DatevOnlineTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;
    use WithPluginSecrets;

    private const string CLIENTS = 'https://accounting-clients.api.datev.de/platform-sandbox/v2/clients';

    private const string EXTF = 'https://accounting-extf-files.api.datev.de/platform-sandbox/v3/clients/29098-55003/extf-files';

    private const string DOCUMENTS = 'https://accounting-documents.api.datev.de/platform-sandbox/v2/clients/29098-55003/documents';

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->pluginSecret('datev-online', ['client_id' => 'wd-client', 'client_secret' => 'wd-secret', 'sandbox' => true]);
    }

    /** @param array<string, mixed> $attributes */
    private function connection(array $attributes = []): DatevOnlineConnection {
        return DatevOnlineConnection::query()->create($attributes + [
            'organization_id' => $this->organization->id,
            'access_token' => 'at-1',
            'refresh_token' => 'rt-1',
            'token_expires_at' => now()->addHour(),
            'status' => DatevConnectionStatus::Active,
            'datev_client_number' => '29098-55003',
            'datev_client_name' => 'Musterholz',
        ]);
    }

    public function test_login_uses_sandbox_with_pkce_nonce_and_scopes(): void {
        app()->instance(DatevOnlineOAuth::class, new DatevOnlineOAuth(new GuzzleClient(['handler' => HandlerStack::create(new MockHandler([
            new Psr7Response(200, ['Content-Type' => 'application/json'], (string) json_encode(['access_token' => 'at-new', 'refresh_token' => 'rt-new', 'expires_in' => 900, 'token_type' => 'Bearer'])),
        ]))])));

        $location = (string) $this->actingAs($this->admin)->post(route('admin.datev-online.oauth.start'))->headers->get('Location');
        $this->assertStringStartsWith('https://login.datev.de/openidsandbox/authorize?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('S256', $query['code_challenge_method'] ?? null);
        $this->assertNotEmpty($query['nonce'] ?? null);
        $this->assertStringContainsString('datev:accounting:extf-files-import', (string) ($query['scope'] ?? ''));
        $this->assertStringContainsString('offline_access', (string) ($query['scope'] ?? ''));

        $this->actingAs($this->admin)
            ->get(route('admin.datev-online.oauth.callback', ['state' => (string) $query['state'], 'code' => 'code-1']))
            ->assertRedirect(route('admin.datev-online.index'));
        $connection = DatevOnlineConnection::query()->firstOrFail();
        $this->assertTrue($connection->isActive());
        $this->assertSame('at-new', $connection->access_token);
        $this->assertSame(Tz::today()->toDateString(), $connection->documents_since?->toDateString(), 'Belege erst ab dem Verbinden');
    }

    public function test_client_selection_only_accepts_released_clients(): void {
        $this->connection(['datev_client_number' => null]);
        FakePluginHttp::fake([
            self::CLIENTS . '*' => [
                ['id' => '29098-55003', 'client_number' => 55003, 'consultant_number' => 29098, 'name' => 'Musterholz', 'services' => [['name' => 'accounting:documents', 'scopes' => ['datev:accounting:documents']]]],
            ],
        ]);

        $this->actingAs($this->admin)->get(route('admin.datev-online.index'))->assertOk()->assertSee('29098-55003 · Musterholz');
        $this->actingAs($this->admin)->post(route('admin.datev-online.client'), ['datev_client' => '29098-99999'])->assertSessionHasErrors('datev_client');
        $this->actingAs($this->admin)->post(route('admin.datev-online.client'), ['datev_client' => '29098-55003'])->assertSessionHas('success');
        $this->assertSame('Musterholz', DatevOnlineConnection::query()->firstOrFail()->datev_client_name);
    }

    public function test_finalised_batch_goes_to_datev_and_job_result_is_tracked(): void {
        Storage::fake(DatevBookingService::DISK);
        Storage::disk(DatevBookingService::DISK)->put('exports/finance/datev/test.csv', "\"EXTF\";700;21\n");
        $this->connection();
        $batch = DatevBookingBatch::factory()->exported()->create(['organization_id' => $this->organization->id, 'advisor_number' => 29098, 'client_number' => 55003]);
        $foreign = DatevBookingBatch::factory()->exported()->create(['organization_id' => $this->organization->id, 'advisor_number' => 29098, 'client_number' => 1]);
        $http = FakePluginHttp::fake([
            self::EXTF . '/import' => FakePluginHttp::response(null, 202, ['Location' => '/platform-sandbox/v3/clients/29098-55003/extf-files/jobs/job-1', 'Retry-After' => '5']),
            self::EXTF . '/jobs/job-1' => ['id' => 'job-1', 'result' => 'succeeded'],
        ]);

        $this->actingAs($this->admin)->post(route('admin.datev-online.batches.transfer', $foreign))->assertSessionHas('error', __('datev-online::datev.error.client_mismatch'));
        $this->actingAs($this->admin)->post(route('admin.datev-online.batches.transfer', $batch))->assertSessionHas('success');
        $http->assertSent(static fn (RequestInterface $request): bool => str_ends_with((string) $request->getUri(), '/extf-files/import')
            && $request->getHeaderLine('Filename') === 'test.csv'
            && $request->getHeaderLine('X-DATEV-Client-Id') === 'wd-client'
            && $request->getHeaderLine('Authorization') === 'Bearer at-1');

        $transfer = DatevOnlineTransfer::query()->where('kind', DatevTransferKind::Extf->value)->firstOrFail();
        $this->assertSame(DatevTransferStatus::Pending, $transfer->status);
        $this->assertSame('job-1', $transfer->datev_reference);

        // Kein zweiter Versand, solange der Job läuft.
        $this->actingAs($this->admin)->post(route('admin.datev-online.batches.transfer', $batch));
        $this->assertSame(1, DatevOnlineTransfer::query()->count());

        $this->actingAs($this->admin)->post(route('admin.datev-online.jobs.refresh'))->assertSessionHas('success');
        $this->assertSame(DatevTransferStatus::Succeeded, $transfer->refresh()->status);
    }

    /** @param array<string, mixed> $attributes */
    private function pendingJob(string $reference, array $attributes = []): DatevOnlineTransfer {
        $batch = DatevBookingBatch::factory()->exported()->create(['organization_id' => $this->organization->id, 'advisor_number' => 29098, 'client_number' => 55003]);

        return DatevOnlineTransfer::query()->create($attributes + [
            'organization_id' => $this->organization->id,
            'kind' => DatevTransferKind::Extf,
            'source_type' => $batch->getMorphClass(),
            'source_id' => $batch->id,
            'datev_client_number' => '29098-55003',
            'datev_reference' => $reference,
            'status' => DatevTransferStatus::Pending,
            'attempts' => 1,
            'transferred_at' => now()->subHour(),
        ]);
    }

    /** Ein Ergebnis, das DATEV anders nennt als dokumentiert, darf weder ewig offen bleiben noch zur zweiten Buchung führen. */
    public function test_unreadable_job_result_is_closed_after_a_week_without_allowing_a_second_import(): void {
        $this->connection();
        $transfer = $this->pendingJob('job-1');
        $http = FakePluginHttp::fake([self::EXTF . '/jobs/job-1' => ['id' => 'job-1', 'result' => 'completed_with_remarks']]);

        $this->actingAs($this->admin)->post(route('admin.datev-online.jobs.refresh'))->assertSessionHas('success', __('datev-online::datev.flash.jobs_refreshed', ['count' => 0]));
        $this->assertSame(DatevTransferStatus::Pending, $transfer->refresh()->status);
        $this->assertNotNull($transfer->checked_at);

        $this->travel(8)->days();
        $this->actingAs($this->admin)->post(route('admin.datev-online.jobs.refresh'));
        $this->assertSame(DatevTransferStatus::Transferred, $transfer->refresh()->status);
        $this->assertSame(__('datev-online::datev.error.result_unreadable'), $transfer->error);

        $this->actingAs($this->admin)->post(route('admin.datev-online.batches.transfer', $transfer->source_id));
        $http->assertNotSent(static fn (RequestInterface $request): bool => str_ends_with((string) $request->getUri(), '/import'));
    }

    public function test_job_still_running_stays_open(): void {
        $this->connection();
        $transfer = $this->pendingJob('job-1', ['transferred_at' => now()->subDays(20)]);
        FakePluginHttp::fake([self::EXTF . '/jobs/job-1' => ['id' => 'job-1', 'result' => 'pending']]);

        $this->actingAs($this->admin)->post(route('admin.datev-online.jobs.refresh'));
        $this->assertSame(DatevTransferStatus::Pending, $transfer->refresh()->status);
    }

    /** Ein gescheiterter Abruf hält die übrigen Importe nicht auf; einen unbekannten Auftrag fragt niemand mehr ab. */
    public function test_one_failing_job_does_not_block_the_others(): void {
        $this->connection();
        $broken = $this->pendingJob('job-1');
        $gone = $this->pendingJob('job-2');
        $rejected = $this->pendingJob('job-3');
        FakePluginHttp::fake([
            self::EXTF . '/jobs/job-1' => FakePluginHttp::response(['title' => 'Bad Request'], 400),
            self::EXTF . '/jobs/job-2' => FakePluginHttp::response(['title' => 'Not Found'], 404),
            self::EXTF . '/jobs/job-3' => ['id' => 'job-3', 'result' => 'failed', 'validation_details' => ['title' => 'Stapel abgelehnt', 'detail' => 'Konto fehlt']],
        ]);

        $this->actingAs($this->admin)->post(route('admin.datev-online.jobs.refresh'))->assertSessionHas('error', __('datev-online::datev.flash.jobs_refresh_failed', ['class' => 'BadRequestException']));
        $this->assertSame(DatevTransferStatus::Pending, $broken->refresh()->status);
        $this->assertSame(DatevTransferStatus::Transferred, $gone->refresh()->status);
        $this->assertSame(__('datev-online::datev.error.job_missing'), $gone->error);
        $this->assertSame(DatevTransferStatus::Failed, $rejected->refresh()->status);
        $this->assertSame('Stapel abgelehnt Konto fehlt', $rejected->error);
    }

    public function test_accepted_batch_without_job_number_is_transferred_with_a_hint(): void {
        Storage::fake(DatevBookingService::DISK);
        Storage::disk(DatevBookingService::DISK)->put('exports/finance/datev/test.csv', "\"EXTF\";700;21\n");
        $this->connection();
        $batch = DatevBookingBatch::factory()->exported()->create(['organization_id' => $this->organization->id, 'advisor_number' => 29098, 'client_number' => 55003]);
        FakePluginHttp::fake([self::EXTF . '/import' => FakePluginHttp::response(null, 202)]);

        $this->actingAs($this->admin)->post(route('admin.datev-online.batches.transfer', $batch))->assertSessionHas('success');
        $transfer = DatevOnlineTransfer::query()->firstOrFail();
        $this->assertSame(DatevTransferStatus::Transferred, $transfer->status);
        $this->assertSame(__('datev-online::datev.error.job_missing'), $transfer->error);
    }

    /**
     * Die Stapelliste blättert; der DATEV-Stand je Stapel bleibt sichtbar, auch
     * wenn danach viele Belege übertragen wurden (früher: Fenster der letzten 200).
     */
    public function test_batch_list_pages_and_keeps_the_transfer_state_behind_many_documents(): void {
        $this->connection();
        FakePluginHttp::fake([self::CLIENTS . '*' => []]);
        $batches = DatevBookingBatch::factory()->exported()->count(21)->create(['organization_id' => $this->organization->id, 'advisor_number' => 29098, 'client_number' => 55003]);
        $oldest = $batches->sortBy('id')->first();
        $base = [
            'organization_id' => $this->organization->id, 'datev_client_number' => '29098-55003',
            'attempts' => 1, 'created_at' => now(), 'updated_at' => now(),
        ];
        DatevOnlineTransfer::query()->insert($base + [
            'kind' => DatevTransferKind::Extf->value, 'source_type' => $oldest->getMorphClass(), 'source_id' => $oldest->id,
            'status' => DatevTransferStatus::Succeeded->value,
        ]);
        DatevOnlineTransfer::query()->insert(array_map(static fn (int $i): array => $base + [
            'kind' => DatevTransferKind::OutgoingDocument->value, 'source_type' => 'invoices', 'source_id' => $i,
            'status' => DatevTransferStatus::Transferred->value,
        ], range(1, 201)));

        $first = $this->actingAs($this->admin)->get(route('admin.datev-online.index'))->assertOk();
        $this->assertSame(21, $first->viewData('batches')->total());
        $this->assertCount(20, $first->viewData('batches')->items());
        $this->assertCount(30, $first->viewData('documentTransfers'));
        $first->assertSee(route('admin.datev-online.batches.transfer', $batches->sortBy('id')->last()), false);

        $second = $this->actingAs($this->admin)->get(route('admin.datev-online.index', ['page' => 2]))->assertOk();
        $this->assertSame([$oldest->id], $second->viewData('batches')->pluck('id')->all());
        $this->assertSame(DatevTransferStatus::Succeeded, $second->viewData('batchTransfers')->get($oldest->id)?->status);
        $second->assertDontSee(route('admin.datev-online.batches.transfer', $oldest), false);
    }

    public function test_nightly_sync_uploads_issued_invoices_once(): void {
        $this->connection(['is_documents_enabled' => true, 'documents_since' => now()->subDay()->toDateString()]);
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id]);
        $issued = Invoice::query()->create([
            'organization_id' => $this->organization->id, 'customer_id' => $customer->id, 'number' => 'R-2026-0300',
            'status' => InvoiceStatus::Issued, 'type' => Invoice::TYPE_INVOICE, 'tax_rate' => '19.00', 'total' => '119.00',
            'issued_on' => now()->toDateString(), 'due_on' => now()->addDays(14)->toDateString(),
        ]);
        Invoice::query()->create([
            'organization_id' => $this->organization->id, 'customer_id' => $customer->id, 'number' => 'R-2026-0001',
            'status' => InvoiceStatus::Issued, 'type' => Invoice::TYPE_INVOICE, 'tax_rate' => '19.00', 'total' => '50.00',
            'issued_on' => now()->subMonth()->toDateString(),
        ]);
        $http = FakePluginHttp::fake([self::DOCUMENTS => FakePluginHttp::response(['id' => 'doc-1'], 201)]);

        $this->artisan('datev-online:sync')->assertSuccessful();
        $this->artisan('datev-online:sync')->assertSuccessful();

        $http->assertSentCount(1);
        $http->assertSent(static fn (RequestInterface $request): bool => str_contains((string) $request->getBody(), 'Rechnungsausgang')
            && str_contains((string) $request->getBody(), 'Rechnung-R-2026-0300.pdf'));
        $transfer = DatevOnlineTransfer::query()->firstOrFail();
        $this->assertSame(DatevTransferStatus::Transferred, $transfer->status);
        $this->assertSame((int) $issued->id, (int) $transfer->source_id);
        $this->assertSame('doc-1', $transfer->datev_reference);
    }
}
