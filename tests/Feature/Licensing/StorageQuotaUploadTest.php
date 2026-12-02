<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : StorageQuotaUploadTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Licensing;

use App\Enums\Protocol\{ProtocolItemPhotoPhase, ProtocolItemType, ProtocolType};
use App\Enums\Sickness\SickLeaveKind;
use App\Models\Absence\SickLeave;
use App\Models\Asset\{Asset, AssetDefect};
use App\Models\Attachments\Attachment;
use App\Models\Chat\{Channel, Message};
use App\Models\Communication\ExternalParticipant;
use App\Models\Diary\DiaryEntry;
use App\Models\Disposal\{DisposalItem, DisposalJob};
use App\Models\Platform\User;
use App\Models\Protocol\ProtocolItem;
use App\Models\Travel\Expense;
use App\Services\Attachments\{FileAttacher, ImageMetaUploader};
use App\Services\Invoicing\InvoicePdfImportService;
use App\Services\Licensing\{LicensePayload, LicenseResult, LicenseService, LicenseStatus, ModuleCatalog};
use App\Services\Protocol\ProtocolService;
use App\Support\MorphMap;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** Das Speicherkontingent gilt auf allen Wegen, auf denen jemand eine Datei hochlädt (MVP-1920). */
final class StorageQuotaUploadTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    /** Datensatz, dessen Anhang das Kontingent bis auf 100 Byte füllt. */
    private DiaryEntry $order;

    protected function setUp(): void {
        parent::setUp();
        Storage::fake('local');
        $this->setUpOrganization();
        $this->admin = $this->orgAdmin();
        $this->actingAs($this->admin);
        $this->order = DiaryEntry::factory()->for($this->admin)->create(['organization_id' => $this->organization->id]);
        Attachment::factory()->create([
            'organization_id' => $this->organization->id,
            'attachable_type' => MorphMap::alias(DiaryEntry::class),
            'attachable_id' => $this->order->id,
            'size' => 1024 ** 3 - 100,
        ]);
        $this->bindQuota(1);
    }

    private function bindQuota(int $gigabytes): void {
        $result = LicenseResult::ok(LicenseStatus::Valid, new LicensePayload(
            licensee: 'TestCo', email: null, issuedAt: CarbonImmutable::now()->subDay(), expiresAt: CarbonImmutable::now()->addYear(),
            domain: null, maxUsers: null, maxOrgs: null, storageQuotaGb: $gigabytes,
            features: app(ModuleCatalog::class)->codes(), licenseId: 'test-quota',
        ));
        $this->app->instance(LicenseService::class, new class($result) extends LicenseService {
            public function __construct(private readonly LicenseResult $quotaResult) {}
            public function isEnforced(): bool { return true; }
            public function current(): LicenseResult { return $this->quotaResult; }
        });
    }

    private function pdf(string $name = 'datei.pdf'): UploadedFile {
        return UploadedFile::fake()->create($name, 50, 'application/pdf');
    }

    public function test_chat_message_with_files_is_refused_as_a_whole(): void {
        $channel = Channel::create(['organization_id' => $this->organization->id, 'name' => 'Dateien', 'slug' => 'dateien', 'type' => 'channel', 'visibility' => 'public', 'created_by' => $this->admin->id]);
        $channel->members()->attach($this->admin->id, ['role' => 'owner', 'joined_at' => now()]);
        $url = route('chat.messages.store', $channel);

        $this->post($url, ['body' => 'Anbei', 'files' => [$this->pdf()]], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('files');
        $this->assertSame(0, Message::query()->count(), 'Keine Nachricht ohne ihre Datei.');

        $this->postJson($url, ['body' => 'Nur Text'])->assertCreated();
        $this->bindQuota(2);
        $this->post($url, ['body' => 'Anbei', 'files' => [$this->pdf()]], ['Accept' => 'application/json'])->assertCreated();
        $this->assertSame(2, Attachment::query()->count());
    }

    public function test_sick_leave_certificate(): void {
        $payload = ['start_date' => '2026-05-04', 'end_date' => '2026-05-10', 'kind' => SickLeaveKind::Initial->value];

        $this->post(route('sick-leaves.store'), [...$payload, 'au_file' => $this->pdf('au.pdf')])->assertSessionHasErrors('au_file');
        $this->assertSame(0, SickLeave::query()->count());

        $this->bindQuota(2);
        $this->post(route('sick-leaves.store'), [...$payload, 'au_file' => $this->pdf('au.pdf')])->assertSessionHasNoErrors();
        $this->assertSame(1, SickLeave::query()->sole()->attachments()->count());

        $this->bindQuota(1);
        $leave = SickLeave::query()->sole();
        $this->put(route('sick-leaves.update', $leave), [...$payload, 'end_date' => '2026-05-12', 'au_file' => $this->pdf('neu.pdf')])->assertSessionHasErrors('au_file');
        $this->assertSame('2026-05-10', $leave->refresh()->end_date->toDateString());
    }

    public function test_defect_photos(): void {
        $asset = Asset::factory()->create(['organization_id' => $this->organization->id]);
        $payload = ['severity' => 'low', 'title' => 'Kratzer', 'photos' => [UploadedFile::fake()->image('a.jpg', 200, 200)]];

        $this->post(route('assets.defects.store', $asset), $payload)->assertSessionHasErrors('photos');
        $this->assertSame(0, AssetDefect::query()->count());

        $this->bindQuota(2);
        $this->post(route('assets.defects.store', $asset), $payload)->assertSessionHasNoErrors();
        $this->assertSame(1, AssetDefect::query()->sole()->attachments()->count());
    }

    public function test_protocol_photo(): void {
        $protocols = app(ProtocolService::class);
        $protocol = $protocols->create($this->order, $this->admin, ['type' => ProtocolType::Service->value, 'title' => 'Fotoaufnahme']);
        $item = $protocols->addItem($protocol, $this->admin, ['label' => 'Vorher', 'item_type' => ProtocolItemType::Photo->value]);

        $this->post(route('protocols.items.photos.store', $item), [
            'photo' => UploadedFile::fake()->image('vorher.jpg', 200, 200), 'phase' => ProtocolItemPhotoPhase::Before->value,
        ])->assertSessionHasErrors('photo');

        $this->assertSame(0, Attachment::query()->where('attachable_type', MorphMap::alias(ProtocolItem::class))->count());
    }

    public function test_external_participant_upload(): void {
        $token = 'plain-token-upload-1234567890';
        ExternalParticipant::factory()->withPlainToken($token)
            ->state(['subject_type' => MorphMap::alias(DiaryEntry::class), 'subject_id' => $this->order->id, 'organization_id' => $this->organization->id, 'abilities' => ['view', 'upload']])
            ->create();
        auth()->logout();

        $this->post(route('external.upload', ['token' => $token]), ['file' => $this->pdf()])->assertSessionHasErrors('file');

        $this->assertSame(1, $this->order->attachments()->count());
    }

    public function test_expense_scan(): void {
        $stub = $this->createStub(InvoicePdfImportService::class);
        $stub->method('extract')->willReturn(['gross' => '59.50', 'currency' => 'EUR', 'issued_on' => '2026-08-10']);
        $this->app->instance(InvoicePdfImportService::class, $stub);

        $this->post(route('expenses.scan'), ['receipt' => $this->pdf('beleg.pdf')])->assertSessionHasErrors('receipt');

        $this->assertSame(0, Expense::query()->count());
    }

    /** Ein Bildtausch zählt nur mit dem Mehrbedarf; ein abgelehnter Tausch lässt das alte Bild stehen. */
    public function test_profile_image(): void {
        $images = app(ImageMetaUploader::class);
        $big = UploadedFile::fake()->image('gross.png', 400, 400);

        $this->bindQuota(2);
        $images->replace($this->admin, Attachment::META_AVATAR, $big, 4096, 'avatar');
        $this->bindQuota(1);
        $old = $this->admin->attachments()->where('meta_type', Attachment::META_AVATAR)->sole();
        $old->update(['size' => 10]);

        try {
            $images->replace($this->admin, Attachment::META_AVATAR, UploadedFile::fake()->image('neu.png', 400, 400), 4096, 'avatar');
            $this->fail('Ablehnung erwartet.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('avatar', $e->errors());
        }
        $this->assertSame($old->id, $this->admin->attachments()->where('meta_type', Attachment::META_AVATAR)->sole()->id);

        // Gleich groß oder kleiner geht auch bei vollem Speicher.
        $old->update(['size' => 1024 ** 2]);
        $images->replace($this->admin, Attachment::META_AVATAR, UploadedFile::fake()->image('neu.png', 10, 10), 4096, 'avatar');
        $this->assertNotSame($old->id, $this->admin->attachments()->where('meta_type', Attachment::META_AVATAR)->sole()->id);
    }

    /** Träger ohne eigene Organisationsspalte (Geräteposition) umgingen die Prüfung im FileAttacher. */
    public function test_carrier_without_organization_column(): void {
        $job = DisposalJob::factory()->create(['organization_id' => $this->organization->id, 'created_by_user_id' => $this->admin->id]);
        $item = DisposalItem::factory()->create(['disposal_job_id' => $job->id]);

        $this->expectException(ValidationException::class);
        app(FileAttacher::class)->store($item, $this->pdf(), $this->admin->id);
    }

    /** Was das System selbst ablegt (hier eine Unterschrift), wird nie abgewiesen. */
    public function test_generated_files_are_still_stored(): void {
        $job = DisposalJob::factory()->create(['organization_id' => $this->organization->id, 'created_by_user_id' => $this->admin->id]);
        DisposalItem::factory()->create(['disposal_job_id' => $job->id]);
        $png = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

        $this->post(route('disposal.sign', $job), ['signer_name' => 'Kim Beispiel', 'signature' => $png])->assertSessionHasNoErrors();

        $this->assertTrue($job->refresh()->isSigned());
    }
}
