<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMigrationExportTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Migration;

use App\Enums\Attachments\MailFileFormat;
use App\Enums\MailClient\{MailFolderRole, MailMigrationDirection, MailMigrationItemState, MailMigrationKind, MailMigrationStatus};
use App\Models\MailClient\{MailAccount, MailAccountMember, MailFolder, MailMessage, MailMigrationItem, MailMigrationRun};
use App\Models\Platform\User;
use App\Modules\ModuleRegistry;
use App\Services\Attachments\Mail\MailFileReader;
use App\Services\Mail\Security\Contracts\HostResolver;
use App\Services\MailClient\Contracts\MailMessageImporter;
use App\Services\MailClient\Imap\ImapMailProviderAdapter;
use App\Services\MailClient\MailSyncService;
use App\Services\MailClient\Migration\Imap\ImapMailMessageImporter;
use App\Services\MailClient\Migration\MailMigrationFiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\WithOrganization;
use Tests\Support\MailClient\FakeImapSession;
use Tests\TestCase;

/**
 * Abnahme MVP-2091, Export: ein exportierter Ordner ist wieder lesbar — neu
 * übernommen ergibt er dieselben Mails. Exportieren und Herunterladen nur aus
 * eigenen oder freigegebenen Postfächern, auch nicht über die Admin-Rolle.
 */
final class MailMigrationExportTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const array DECEMBER = ['from' => '2026-12-01', 'to' => '2026-12-31'];

    private FakeImapSession $imap;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 10:00:00');
        $this->setUpOrganization();
        Storage::fake(MailMigrationFiles::DISK);
        $this->app->instance(HostResolver::class, new class implements HostResolver {
            public function resolve(string $host): array {
                return [];
            }
        });
        $this->imap = FakeImapSession::register()->mailbox('INBOX')->mailbox('Archiv', '/', ['\\Archive']);
        app(ModuleRegistry::class)->contribute(MailMessageImporter::class, ImapMailMessageImporter::class);
    }

    private function imapAccount(User $owner, string $address): MailAccount {
        return MailAccount::factory()->personalOf($owner)->create([
            'provider' => ImapMailProviderAdapter::KEY,
            'email_address' => $address,
            'imap_host' => 'imap.example.test',
            'imap_port' => 993,
            'imap_encryption' => 'ssl',
            'username' => $address,
            'password' => 'geheim',
        ]);
    }

    private static function inbox(MailAccount $account): MailFolder {
        return MailFolder::query()->where('mail_account_id', $account->id)->where('remote_id', 'INBOX')->sole();
    }

    private function exportRun(User $user, MailFolder $folder): MailMigrationRun {
        $this->actingAs($user)->post(route('mailclient.migration.export.store', self::DECEMBER), ['mail_folder_id' => $folder->sqid])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        return MailMigrationRun::query()->withoutGlobalScopes()->where('direction', MailMigrationDirection::Export->value)->latest('id')->firstOrFail();
    }

    /**
     * Inhalt der Mails eines Ordners beim Anbieter, gelesen wie eine hochgeladene `.eml`.
     *
     * @return array<string, array{subject: string, from: string|null, to: list<string>, date: int|null, text: string}> Message-ID → Inhalt
     */
    private function contents(string $mailbox): array {
        $reader = app(MailFileReader::class);
        $out = [];
        foreach ($this->imap->mailboxes[$mailbox]['messages'] as $message) {
            $mail = $reader->read($message['mime'], MailFileFormat::Eml);
            $out[(string) $mail->messageId] = [
                'subject' => $mail->subject,
                'from' => $mail->from['address'] ?? null,
                'to' => array_map(static fn (array $r): string => $r['address'], $mail->to),
                'date' => $mail->timestamp,
                'text' => trim($mail->text),
            ];
        }
        ksort($out);

        return $out;
    }

    public function test_exported_folder_reimports_to_the_same_messages(): void {
        $anna = $this->orgUser();
        $this->imap->deliver('INBOX', FakeImapSession::mime('runde-1@example.test', 'Angebot Gartenpflege', 'Guten Tag, anbei das Angebot.'));
        $this->imap->deliver('INBOX', FakeImapSession::mime('runde-2@example.test', 'Rueckfrage Termin', 'Passt Ihnen Dienstag um 10 Uhr?'));
        $this->imap->deliver('INBOX', FakeImapSession::mime('runde-3@example.test', 'Rechnung Dezember', 'Grüße aus dem Büro'));
        $source = $this->imapAccount($anna, 'erika@example.test');
        app(MailSyncService::class)->syncAccount($source);
        $inbox = self::inbox($source);

        $run = $this->exportRun($anna, $inbox);
        $this->assertSame(MailMigrationStatus::Completed, $run->refresh()->status);
        $this->assertSame(3, $run->counts()['done'] ?? 0);

        $download = $this->actingAs($anna)->get(route('mailclient.migration.download', $run))->assertOk();
        $download->assertHeader('Content-Type', 'application/zip');
        $this->assertStringContainsString('no-store', (string) $download->headers->get('Cache-Control'));
        $zip = (string) $download->getContent();

        // Ein zweites Postfach übernimmt das Archiv.
        $target = $this->imapAccount($anna, 'archiv@example.test');
        $archive = MailFolder::factory()->create(['mail_account_id' => $target->id, 'remote_id' => 'Archiv', 'name' => 'Archiv', 'path' => 'Archiv', 'role' => MailFolderRole::Archive]);
        $this->actingAs($anna)->post(route('mailclient.migration.store', 'mail'), [
            'file' => UploadedFile::fake()->createWithContent('export.zip', $zip),
            'mail_folder_id' => $archive->sqid,
        ])->assertSessionHasNoErrors();
        $import = MailMigrationRun::query()->withoutGlobalScopes()->where('direction', MailMigrationDirection::Import->value)->sole();
        $this->assertSame(3, $import->counts()['pending'] ?? 0);
        $this->actingAs($anna)->post(route('mailclient.migration.start', $import))->assertRedirect();
        $this->assertSame(MailMigrationStatus::Completed, $import->refresh()->status);

        $original = $this->contents('INBOX');
        $restored = $this->contents('Archiv');
        $this->assertCount(3, $original);
        $this->assertSame($original, $restored);
        $this->assertContains('Grüße aus dem Büro', array_column($restored, 'text'));
        // Nach dem Abgleich stehen die Mails im Zielordner.
        $this->assertSame(3, MailMessage::query()->where('mail_folder_id', $archive->id)->count());
    }

    public function test_foreign_mailbox_cannot_be_exported_even_by_an_admin(): void {
        $admin = $this->orgAdmin();
        $ben = $this->orgUser();
        $foreign = MailAccount::factory()->personalOf($ben)->create(['name' => 'Bens Postfach']);
        $folder = MailFolder::factory()->create(['mail_account_id' => $foreign->id, 'remote_id' => 'INBOX', 'name' => 'Posteingang Ben']);
        MailMessage::factory()->create(['mail_folder_id' => $folder->id, 'received_at' => now()->subDay()]);

        $this->actingAs($admin)->get(route('mailclient.migration.export.create', self::DECEMBER))
            ->assertOk()
            ->assertDontSee('Posteingang Ben');
        $this->actingAs($admin)->post(route('mailclient.migration.export.store', self::DECEMBER), ['mail_folder_id' => $folder->sqid])
            ->assertSessionHasErrors('mail_folder_id');
        $this->assertSame(0, MailMigrationRun::query()->withoutGlobalScopes()->count());
    }

    public function test_runs_of_others_are_unknown_to_admins_and_colleagues(): void {
        $admin = $this->orgAdmin();
        $clara = $this->orgUser();
        $ben = $this->orgUser();
        $account = MailAccount::factory()->personalOf($ben)->create();
        $folder = MailFolder::factory()->create(['mail_account_id' => $account->id]);
        $run = MailMigrationRun::factory()->ownedBy($ben)->create([
            'kind' => MailMigrationKind::Mail,
            'direction' => MailMigrationDirection::Export,
            'status' => MailMigrationStatus::Completed,
            'mail_account_id' => $account->id,
            'mail_folder_id' => $folder->id,
        ]);
        MailMigrationItem::factory()->create([
            'mail_migration_run_id' => $run->id,
            'position' => 1,
            'state' => MailMigrationItemState::Done,
            'payload' => ['subject' => 'Vertrauliches Angebot'],
            'file_path' => app(MailMigrationFiles::class)->put((int) $run->organization_id, FakeImapSession::mime('geheim@example.test', 'Vertrauliches Angebot')),
        ]);

        $this->actingAs($ben)->get(route('mailclient.migration.download', $run))->assertOk();
        foreach ([$admin, $clara] as $other) {
            $this->actingAs($other)->get(route('mailclient.migration.show', $run))->assertNotFound();
            $this->actingAs($other)->get(route('mailclient.migration.download', $run))->assertNotFound();
            $this->actingAs($other)->post(route('mailclient.migration.retry', $run))->assertNotFound();
            $this->actingAs($other)->delete(route('mailclient.migration.destroy', $run))->assertNotFound();
            $this->actingAs($other)->get(route('mailclient.migration.index', self::DECEMBER))->assertOk()->assertDontSee($run->sqid);
        }
        $this->assertNotNull(MailMigrationRun::query()->withoutGlobalScopes()->find($run->id));
    }

    public function test_revoked_membership_ends_the_download(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        $shared = MailAccount::factory()->sharedBy($anna)->create(['provider' => ImapMailProviderAdapter::KEY, 'imap_host' => 'imap.example.test', 'imap_port' => 993, 'imap_encryption' => 'ssl', 'username' => 'team@example.test', 'password' => 'geheim', 'email_address' => 'team@example.test']);
        $member = MailAccountMember::query()->create(['mail_account_id' => $shared->id, 'user_id' => $ben->id, 'can_read' => true]);
        $this->imap->deliver('INBOX', FakeImapSession::mime('team-1@example.test', 'Teamsache'));
        app(MailSyncService::class)->syncAccount($shared);

        $run = $this->exportRun($ben, self::inbox($shared));
        $this->assertSame(MailMigrationStatus::Completed, $run->refresh()->status);
        $this->actingAs($ben)->get(route('mailclient.migration.download', $run))->assertOk();

        $member->delete();
        $this->actingAs($ben)->get(route('mailclient.migration.download', $run))->assertNotFound();
    }
}
