<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMigrationMailImportTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Migration;

use App\Enums\MailClient\{MailMigrationItemState, MailMigrationStatus};
use App\Jobs\MailClient\RunMailMigrationJob;
use App\Models\MailClient\{MailAccount, MailFolder, MailMessage, MailMigrationItem, MailMigrationRun};
use App\Models\Platform\User;
use App\Modules\ModuleRegistry;
use App\Services\Mail\Security\Contracts\HostResolver;
use App\Services\MailClient\Contracts\MailMessageImporter;
use App\Services\MailClient\Imap\Exceptions\ImapFailure;
use App\Services\MailClient\Imap\ImapMailProviderAdapter;
use App\Services\MailClient\MailSyncService;
use App\Services\MailClient\Migration\Imap\ImapMailMessageImporter;
use App\Services\MailClient\Migration\{MailMigrationFiles, MailMigrationService, MailMigrationUpload};
use CommonToolkit\Helper\FileSystem\FileTypes\ZipFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{Bus, Event, Storage};
use Tests\Concerns\WithOrganization;
use Tests\Support\MailClient\FakeImapSession;
use Tests\TestCase;

/**
 * Abnahme MVP-2091, Mail-Übernahme über IMAP: Beispielbestand mit Vorschau und
 * Auswahl, Dubletten aus Datei und Postfach übersprungen, Abbruch mitten im
 * Lauf und Fortsetzen ohne doppelte Mail, unvollständige Übernahme sichtbar.
 */
final class MailMigrationMailImportTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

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

    /** @return array{0: MailAccount, 1: MailFolder} Konto nach dem ersten Abgleich und sein Archivordner */
    private function mailbox(User $owner): array {
        $account = MailAccount::factory()->personalOf($owner)->create([
            'provider' => ImapMailProviderAdapter::KEY,
            'email_address' => 'erika@example.test',
            'imap_host' => 'imap.example.test',
            'imap_port' => 993,
            'imap_encryption' => 'ssl',
            'username' => 'erika@example.test',
            'password' => 'geheim',
        ]);
        app(MailSyncService::class)->syncAccount($account);

        return [$account, MailFolder::query()->where('mail_account_id', $account->id)->where('remote_id', 'Archiv')->sole()];
    }

    /** @param  array<string, string>  $entries */
    private static function zip(array $entries): UploadedFile {
        return UploadedFile::fake()->createWithContent('umstieg.zip', ZipFile::createFromStrings($entries));
    }

    private function prepare(User $user, MailFolder $folder, UploadedFile $file): MailMigrationRun {
        $this->actingAs($user)->post(route('mailclient.migration.store', 'mail'), [
            'file' => $file,
            'mail_folder_id' => $folder->sqid,
            'mark_read' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect();

        return MailMigrationRun::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
    }

    /** @return array<string, MailMigrationItem> Dateiname → Eintrag */
    private static function items(MailMigrationRun $run): array {
        $out = [];
        foreach (MailMigrationItem::query()->withoutGlobalScopes()->where('mail_migration_run_id', $run->id)->orderBy('position')->get() as $item) {
            $out[(string) $item->detail('name')] = $item;
        }

        return $out;
    }

    /** @return list<string> Message-IDs eines Ordners beim Anbieter */
    private function messageIds(string $mailbox): array {
        $ids = [];
        foreach ($this->imap->mailboxes[$mailbox]['messages'] as $message) {
            if (preg_match('/^Message-ID:\s*<([^>]+)>/mi', $message['mime'], $m) === 1) {
                $ids[] = $m[1];
            }
        }
        sort($ids);

        return $ids;
    }

    public function test_sample_set_shows_a_preview_skips_duplicates_and_imports_the_selection(): void {
        $anna = $this->orgUser();
        $this->imap->deliver('INBOX', FakeImapSession::mime('bekannt-3@example.test', 'Bekannte Rückfrage'));
        [$account, $archive] = $this->mailbox($anna);
        $withoutId = "Date: Tue, 15 Dec 2026 08:00:00 +0100\r\nFrom: Max Muster <max@example.test>\r\nTo: erika@example.test\r\nSubject: Ohne Kennung\r\n\r\nNotiz ohne Message-ID\r\n";

        $run = $this->prepare($anna, $archive, self::zip([
            '01-angebot.eml' => FakeImapSession::mime('angebot-1@example.test', 'Angebot Gartenpflege'),
            '02-rueckfrage.eml' => FakeImapSession::mime('rueckfrage-2@example.test', 'Rückfrage Termin'),
            '03-angebot-kopie.eml' => FakeImapSession::mime('angebot-1@example.test', 'Angebot Gartenpflege'),
            '04-bekannt.eml' => FakeImapSession::mime('bekannt-3@example.test', 'Bekannte Rückfrage'),
            '05-ohne-id.eml' => $withoutId,
            '06-rundbrief.eml' => FakeImapSession::mime('rundbrief-4@example.test', 'Rundbrief Dezember'),
        ]));

        $this->assertSame(MailMigrationStatus::Prepared, $run->status);
        $items = self::items($run);
        $this->assertSame(MailMigrationItemState::Pending, $items['01-angebot.eml']->state);
        $this->assertSame(MailMigrationItemState::Duplicate, $items['03-angebot-kopie.eml']->state);
        $this->assertSame('file', $items['03-angebot-kopie.eml']->detail('duplicate_of'));
        $this->assertSame(MailMigrationItemState::Duplicate, $items['04-bekannt.eml']->state);
        $this->assertSame('mailbox', $items['04-bekannt.eml']->detail('duplicate_of'));
        $this->assertSame(['message_id_added'], $items['05-ohne-id.eml']->detail('notices'));
        // Was nicht übernommen wird, liegt nicht mehr zwischengespeichert.
        $this->assertNull($items['03-angebot-kopie.eml']->file_path);
        $this->assertNull($items['04-bekannt.eml']->file_path);

        $this->actingAs($anna)->get(route('mailclient.migration.show', $run))
            ->assertOk()
            ->assertSee('Angebot Gartenpflege')
            ->assertSee(__('mailclient_migration.duplicate_of.mailbox'))
            ->assertSee(__('mailclient_migration.notice.message_id_added'));

        $pending = array_map(static fn (MailMigrationItem $i): int => (int) $i->position, array_filter($items, static fn (MailMigrationItem $i): bool => $i->state === MailMigrationItemState::Pending));
        $this->actingAs($anna)->post(route('mailclient.migration.select', $run), [
            'shown' => array_values($pending),
            'selected' => array_values(array_diff($pending, [$items['06-rundbrief.eml']->position])),
        ])->assertRedirect();
        $this->actingAs($anna)->post(route('mailclient.migration.start', $run))->assertRedirect(route('mailclient.migration.show', $run));

        $run->refresh();
        $this->assertSame(MailMigrationStatus::Completed, $run->status);
        $items = self::items($run);
        $this->assertSame(MailMigrationItemState::Done, $items['01-angebot.eml']->state);
        $this->assertSame(MailMigrationItemState::Done, $items['05-ohne-id.eml']->state);
        $this->assertSame(MailMigrationItemState::Skipped, $items['06-rundbrief.eml']->state);
        $generated = (string) $items['05-ohne-id.eml']->detail('message_id');
        $this->assertStringEndsWith('@migration.workdiary.invalid', $generated);
        $expected = ['angebot-1@example.test', $generated, 'rueckfrage-2@example.test'];
        sort($expected);
        $this->assertSame($expected, $this->messageIds('Archiv'));
        $this->assertSame(['bekannt-3@example.test'], $this->messageIds('INBOX'));
        foreach (array_keys($this->imap->mailboxes['Archiv']['messages']) as $uid) {
            $this->assertSame(['\\Seen'], $this->imap->flagsOf('Archiv', $uid));
        }
        // Nach dem Lauf gleicht das Postfach ab; die Mails stehen im Archivordner.
        $this->assertTrue(MailMessage::query()->where('mail_folder_id', $archive->id)->where('internet_message_id', '<angebot-1@example.test>')->exists());
        $this->assertNull($items['01-angebot.eml']->file_path);

        $this->actingAs($anna)->delete(route('mailclient.migration.destroy', $run))->assertRedirect();
        $this->assertNull(MailMigrationRun::query()->withoutGlobalScopes()->find($run->id));
        $this->assertSame([], Storage::disk(MailMigrationFiles::DISK)->allFiles(MailMigrationFiles::ROOT));
    }

    public function test_connection_loss_pauses_the_run_and_resume_finishes_without_duplicates(): void {
        $anna = $this->orgUser();
        [, $archive] = $this->mailbox($anna);
        $run = $this->prepare($anna, $archive, self::zip([
            '1.eml' => FakeImapSession::mime('erste@example.test', 'Erste'),
            '2.eml' => FakeImapSession::mime('zweite@example.test', 'Zweite'),
            '3.eml' => FakeImapSession::mime('dritte@example.test', 'Dritte'),
        ]));
        $appends = 0;
        $this->imap->beforeCommand = static function (string $command) use (&$appends): void {
            if (str_starts_with($command, 'APPEND') && ++$appends === 2) {
                throw new ImapFailure(ImapFailure::CLOSED);
            }
        };

        $this->actingAs($anna)->post(route('mailclient.migration.start', $run))->assertRedirect();

        $run->refresh();
        $this->assertSame(MailMigrationStatus::Paused, $run->status);
        $this->assertSame('unavailable', $run->error_code);
        $items = self::items($run);
        $this->assertSame(MailMigrationItemState::Done, $items['1.eml']->state);
        $this->assertSame(MailMigrationItemState::Pending, $items['2.eml']->state);
        $this->assertSame(MailMigrationItemState::Pending, $items['3.eml']->state);
        $this->actingAs($anna)->get(route('mailclient.migration.show', $run))
            ->assertOk()
            ->assertSee(__('mailclient_migration.show.paused_because', ['reason' => __('mailclient_migration.error.unavailable')]));

        // Die zweite Mail kam trotz Abbruch beim Anbieter an.
        $this->imap->deliver('Archiv', FakeImapSession::mime('zweite@example.test', 'Zweite'));
        $this->imap->beforeCommand = null;
        $this->actingAs($anna)->post(route('mailclient.migration.resume', $run))->assertRedirect();

        $run->refresh();
        $this->assertSame(MailMigrationStatus::Completed, $run->status);
        $this->assertNull($run->error_code);
        $items = self::items($run);
        $this->assertSame(MailMigrationItemState::Duplicate, $items['2.eml']->state);
        $this->assertSame(MailMigrationItemState::Done, $items['3.eml']->state);
        $this->assertSame(['dritte@example.test', 'erste@example.test', 'zweite@example.test'], $this->messageIds('Archiv'));
    }

    public function test_user_pauses_a_running_run_and_a_stalled_run_can_be_resumed(): void {
        Bus::fake([RunMailMigrationJob::class]);
        $anna = $this->orgUser();
        [, $archive] = $this->mailbox($anna);
        $run = $this->prepare($anna, $archive, self::zip([
            'a.eml' => FakeImapSession::mime('a@example.test', 'A'),
            'b.eml' => FakeImapSession::mime('b@example.test', 'B'),
        ]));

        $this->actingAs($anna)->post(route('mailclient.migration.start', $run))->assertRedirect();
        $this->assertSame(MailMigrationStatus::Running, $run->refresh()->status);
        $this->actingAs($anna)->post(route('mailclient.migration.pause', $run))->assertSessionHas('success', __('mailclient_migration.flash.paused'));
        $this->assertSame(MailMigrationStatus::Paused, $run->refresh()->status);
        // Ein angehaltener Lauf arbeitet nichts mehr ab, auch wenn sein Auftrag noch kommt.
        $this->assertFalse(app(MailMigrationService::class)->process($run->id));
        $this->assertSame([], $this->messageIds('Archiv'));

        $this->actingAs($anna)->post(route('mailclient.migration.resume', $run))->assertSessionHas('success', __('mailclient_migration.flash.resumed'));
        $this->assertSame(MailMigrationStatus::Running, $run->refresh()->status);

        // Der Auftrag bricht ab, ohne den Stand zu ändern: nach einer Weile lässt sich der Lauf fortsetzen.
        $this->travel(MailMigrationService::STALE_MINUTES + 1)->minutes();
        $this->actingAs($anna)->get(route('mailclient.migration.show', $run))->assertOk()->assertSee(__('mailclient_migration.show.stale'));
        $this->actingAs($anna)->post(route('mailclient.migration.resume', $run))->assertSessionHas('success', __('mailclient_migration.flash.resumed'));
        // Der Auftrag ist eindeutig je Lauf: solange einer wartet, reiht „Fortsetzen“ keinen zweiten ein.
        Bus::assertDispatchedTimes(RunMailMigrationJob::class, 2);

        $this->assertFalse(app(MailMigrationService::class)->process($run->id));
        $this->assertSame(MailMigrationStatus::Completed, $run->refresh()->status);
        $this->assertSame(['a@example.test', 'b@example.test'], $this->messageIds('Archiv'));
    }

    public function test_incomplete_transfer_is_shown_on_the_run_and_in_the_list(): void {
        $anna = $this->orgUser();
        [, $archive] = $this->mailbox($anna);
        $run = $this->prepare($anna, $archive, self::zip([
            'gut.eml' => FakeImapSession::mime('gut@example.test', 'Gut'),
            'defekt.msg' => 'Dies ist keine Outlook-Datei.',
        ]));
        $items = self::items($run);
        $this->assertSame(MailMigrationItemState::Failed, $items['defekt.msg']->state);
        $this->assertSame('file_malformed', $items['defekt.msg']->error_code);

        $this->actingAs($anna)->post(route('mailclient.migration.start', $run))->assertRedirect();

        $run->refresh();
        $this->assertSame(MailMigrationStatus::Incomplete, $run->status);
        $this->actingAs($anna)->get(route('mailclient.migration.show', $run))
            ->assertOk()
            ->assertSee(trans_choice('mailclient_migration.show.incomplete', 1, ['count' => 1]))
            ->assertSee(__('mailclient_migration.error.file_malformed'));
        $this->actingAs($anna)->get(route('mailclient.migration.index'))
            ->assertOk()
            ->assertSee(__('mailclient_migration.enum.status.incomplete'))
            ->assertSee(trans_choice('mailclient_migration.show.failed_count', 1, ['count' => 1]));

        // Unlesbares bleibt unlesbar: erneut versucht wird nur, was schon einmal lief.
        $this->actingAs($anna)->post(route('mailclient.migration.retry', $run))
            ->assertSessionHas('success', trans_choice('mailclient_migration.flash.retried', 0, ['count' => 0]));
        $this->assertSame(MailMigrationStatus::Incomplete, $run->refresh()->status);
        $this->assertSame(['gut@example.test'], $this->messageIds('Archiv'));
    }

    public function test_provider_without_import_is_named_and_cannot_be_chosen(): void {
        $anna = $this->orgUser();
        $other = MailAccount::factory()->personalOf($anna)->create(['name' => 'Anbieter ohne Import']);
        $folder = MailFolder::factory()->create(['mail_account_id' => $other->id, 'path' => 'Archiv']);

        $this->actingAs($anna)->get(route('mailclient.migration.create', 'mail'))
            ->assertOk()
            ->assertSee(__('mailclient_migration.capability.import_unavailable', ['provider' => $other->provider]));
        $this->actingAs($anna)->post(route('mailclient.migration.store', 'mail'), [
            'file' => self::zip(['a.eml' => FakeImapSession::mime('a@example.test')]),
            'mail_folder_id' => $folder->sqid,
        ])->assertSessionHasErrors('mail_folder_id');
        $this->assertSame(0, MailMigrationRun::query()->withoutGlobalScopes()->count());
        $this->assertSame([], Storage::disk(MailMigrationFiles::DISK)->allFiles(MailMigrationFiles::ROOT));
    }

    /** @param  list<string>  $messages */
    private static function mbox(array $messages): string {
        $out = '';
        foreach ($messages as $index => $message) {
            $out .= ($index === 0 ? '' : "\n") . "From erika@example.test Wed Dec 16 10:00:00 2026\n" . $message;
        }

        return $out;
    }

    public function test_mbox_becomes_one_entry_per_message_without_content_in_the_log(): void {
        // 1 KiB je Mail: die zweite Nachricht liegt darüber.
        config(['mail_files.max_kb' => 1]);
        $anna = $this->orgUser();
        [, $archive] = $this->mailbox($anna);
        $logged = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$logged): void {
            $logged[] = $event->message;
        });
        $first = FakeImapSession::mime('mbox-1@example.test', 'Vertraulicher Betreff Eins', "Hallo\r\n>From the garden");

        $run = $this->prepare($anna, $archive, UploadedFile::fake()->createWithContent('Posteingang.mbox', self::mbox([
            $first,
            FakeImapSession::mime('mbox-2@example.test', 'Vertraulicher Betreff Zwei', str_repeat('x', 2000)),
            "Kein Kopf\r\nnur Text\r\n",
            $first,
            FakeImapSession::mime('mbox-3@example.test', 'Vertraulicher Betreff Drei'),
        ])));

        $this->assertSame('mbox', $run->source_format);
        $items = self::items($run);
        $this->assertSame(['Posteingang.mbox #1', 'Posteingang.mbox #2', 'Posteingang.mbox #3', 'Posteingang.mbox #4', 'Posteingang.mbox #5'], array_keys($items));
        $this->assertSame(
            [MailMigrationItemState::Pending, MailMigrationItemState::Failed, MailMigrationItemState::Failed, MailMigrationItemState::Duplicate, MailMigrationItemState::Pending],
            array_values(array_map(static fn (MailMigrationItem $i): MailMigrationItemState => $i->state, $items)),
        );
        $this->assertSame('too_large', $items['Posteingang.mbox #2']->error_code);
        $this->assertNull($items['Posteingang.mbox #2']->detail('subject'));
        $this->assertSame('file_malformed', $items['Posteingang.mbox #3']->error_code);
        $this->assertSame('file', $items['Posteingang.mbox #4']->detail('duplicate_of'));
        $this->assertSame('Vertraulicher Betreff Eins', $items['Posteingang.mbox #1']->detail('subject'));

        $this->actingAs($anna)->post(route('mailclient.migration.start', $run))->assertRedirect();

        // Gescheiterte Einträge aus dem Lesen machen den Lauf unvollständig.
        $this->assertSame(MailMigrationStatus::Incomplete, $run->refresh()->status);
        $this->assertSame(['mbox-1@example.test', 'mbox-3@example.test'], $this->messageIds('Archiv'));
        $imported = collect($this->imap->mailboxes['Archiv']['messages'])->first(static fn (array $m): bool => str_contains($m['mime'], 'mbox-1@example.test'));
        // mboxrd: ">From " im Text wird beim Zerlegen wieder zu "From ".
        $this->assertStringContainsString("\r\nFrom the garden", (string) ($imported['mime'] ?? ''));
        // Das Toolkit meldet die übersprungene Nachricht mit Nummer und Position, nie mit Inhalt.
        $this->assertNotSame([], array_filter($logged, static fn (string $message): bool => str_contains($message, 'Nachricht 2 ab Byte')));
        foreach ($logged as $message) {
            $this->assertStringNotContainsString('Vertraulicher Betreff', $message);
            $this->assertStringNotContainsString('Posteingang', $message);
        }
    }

    public function test_mbox_message_without_date_takes_the_date_of_its_separator_line(): void {
        $anna = $this->orgUser();
        [, $archive] = $this->mailbox($anna);
        $undated = "From: Erika Beispiel <erika@example.test>\r\nSubject: Ohne Datum\r\nMessage-ID: <ohne-datum@example.test>\r\n\r\nText\r\n";

        $run = $this->prepare($anna, $archive, UploadedFile::fake()->createWithContent('Ablage.mbox', self::mbox([
            $undated,
            FakeImapSession::mime('mit-datum@example.test', 'Mit Datum'),
        ])));

        $items = self::items($run);
        $this->assertSame(['date_from_envelope'], $items['Ablage.mbox #1']->detail('notices'));
        $this->assertSame('2026-12-16T10:00:00+00:00', $items['Ablage.mbox #1']->detail('date'));
        $this->assertSame([], $items['Ablage.mbox #2']->detail('notices'));
        $this->assertSame('2026-12-16T09:00:00+00:00', $items['Ablage.mbox #2']->detail('date'));

        $this->actingAs($anna)->post(route('mailclient.migration.start', $run))->assertRedirect();

        $imported = collect($this->imap->mailboxes['Archiv']['messages'])->first(static fn (array $m): bool => str_contains($m['mime'], 'ohne-datum@example.test'));
        $this->assertStringStartsWith('Date: Wed, 16 Dec 2026 10:00:00 +0000', (string) ($imported['mime'] ?? ''));
    }

    public function test_mbox_over_the_entry_limit_is_rejected_without_leftovers(): void {
        $anna = $this->orgUser();
        [, $archive] = $this->mailbox($anna);
        $messages = [];
        for ($i = 1; $i <= MailMigrationUpload::MAX_ENTRIES + 1; $i++) {
            $messages[] = "Message-ID: <grenze-{$i}@example.test>\r\n\r\nx\r\n";
        }

        $this->actingAs($anna)->post(route('mailclient.migration.store', 'mail'), [
            'file' => UploadedFile::fake()->createWithContent('gross.mbox', self::mbox($messages)),
            'mail_folder_id' => $archive->sqid,
        ])->assertSessionHasErrors(['file' => __('mailclient_migration.upload.too_many', ['max' => MailMigrationUpload::MAX_ENTRIES])]);

        $this->assertSame(0, MailMigrationRun::query()->withoutGlobalScopes()->count());
        $this->assertSame([], Storage::disk(MailMigrationFiles::DISK)->allFiles(MailMigrationFiles::ROOT));
    }

    public function test_mbox_inside_a_zip_counts_each_message_and_a_file_without_separator_is_unreadable(): void {
        $anna = $this->orgUser();
        [, $archive] = $this->mailbox($anna);

        $run = $this->prepare($anna, $archive, self::zip([
            'thunderbird/Archiv.mbox' => self::mbox([FakeImapSession::mime('zip-1@example.test', 'Eins'), FakeImapSession::mime('zip-2@example.test', 'Zwei')]),
            'einzeln.eml' => FakeImapSession::mime('zip-3@example.test', 'Drei'),
        ]));

        $items = self::items($run);
        $this->assertSame(['Archiv.mbox #1', 'Archiv.mbox #2', 'einzeln.eml'], array_keys($items));
        $this->assertTrue(collect($items)->every(static fn (MailMigrationItem $i): bool => $i->state === MailMigrationItemState::Pending));

        $this->actingAs($anna)->post(route('mailclient.migration.store', 'mail'), [
            'file' => UploadedFile::fake()->createWithContent('kaputt.mbox', "Hallo\nWelt\n"),
            'mail_folder_id' => $archive->sqid,
        ])->assertSessionHasErrors(['file' => __('mailclient_migration.upload.unreadable')]);
        $this->assertSame(1, MailMigrationRun::query()->withoutGlobalScopes()->count());
    }
}
