<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailClientPruneDraftUploadsCommandTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Compose;

use App\Models\MailClient\{MailAccount, MailDraft, MailDraftAttachment};
use App\Models\Platform\{LicenseFlagOverride, Organization, User};
use App\Services\MailClient\Compose\MailDraftFiles;
use Illuminate\Console\Command;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Artisan, Storage};
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * `mailclient:prune-draft-uploads` (MVP-2040): löscht Entwurfsdateien ohne
 * Anhangszeile nach 24 Stunden; getragene und junge Dateien bleiben. Auch bei
 * abgeschaltetem Modul wird gelöscht (Datensparsamkeit).
 */
final class MailClientPruneDraftUploadsCommandTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        Storage::fake(MailDraftFiles::DISK);
    }

    private function file(int $organizationId, string $name, int $ageHours): string {
        $disk = Storage::disk(MailDraftFiles::DISK);
        $path = 'mailclient/drafts/' . $organizationId . '/' . $name;
        $disk->put($path, 'inhalt');
        touch($disk->path($path), now()->subHours($ageHours)->getTimestamp());

        return $path;
    }

    public function test_deletes_only_old_files_without_an_attachment_row(): void {
        $anna = $this->orgUser();
        $account = MailAccount::factory()->personalOf($anna)->create();
        $draft = MailDraft::factory()->create(['mail_account_id' => $account->id, 'author_user_id' => $anna->id]);
        $orgId = (int) $draft->organization_id;

        $carried = $this->file($orgId, 'getragen', 48);
        MailDraftAttachment::factory()->create(['mail_draft_id' => $draft->id, 'storage_path' => $carried]);
        $orphan = $this->file($orgId, 'verwaist', 30);
        $young = $this->file($orgId, 'jung', 2);

        $off = Organization::factory()->create();
        LicenseFlagOverride::query()->create(['organization_id' => $off->id, 'flag' => 'module.mailclient', 'disabled_at' => now()]);
        $offFile = $this->file((int) $off->id, 'modul-aus', 30);

        $this->assertSame(Command::SUCCESS, Artisan::call('mailclient:prune-draft-uploads'));

        $disk = Storage::disk(MailDraftFiles::DISK);
        $disk->assertMissing($orphan);
        $disk->assertExists($carried);
        $disk->assertExists($young);
        $disk->assertMissing($offFile);
        $this->assertStringContainsString('2 verwaiste', Artisan::output());
    }

    public function test_organization_option_limits_the_run(): void {
        $other = Organization::factory()->create();
        User::factory()->user()->create(['organization_id' => $other->id]);
        $otherFile = $this->file((int) $other->id, 'verwaist', 30);
        $ownFile = $this->file((int) $this->organization->id, 'verwaist', 30);

        $this->assertSame(Command::SUCCESS, Artisan::call('mailclient:prune-draft-uploads', ['--organization' => (string) $this->organization->id]));

        Storage::disk(MailDraftFiles::DISK)->assertMissing($ownFile);
        Storage::disk(MailDraftFiles::DISK)->assertExists($otherFile);
    }
}
