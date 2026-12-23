<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailSendGuardTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Team;

use App\Enums\MailClient\{MailAccountStatus, MailFolderRole, MailHandlingStatus, MailRight, MailSendConflictKind};
use App\Models\MailClient\{MailAccount, MailAccountMember, MailAttachment, MailDispatch, MailDraft, MailFolder, MailMessage};
use App\Models\Platform\User;
use App\Services\MailClient\MailAccountAccess;
use App\Services\MailClient\Team\Dto\{MailHandlingSnapshot, MailSendCheck, MailSendConflict};
use App\Services\MailClient\Team\{MailAccountMembers, MailMessageHandlings, MailSendGuard};
use Carbon\Carbon;
use CommonToolkit\Helper\Data\CryptoHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Abnahme MVP-2043, Prüfung vor dem Senden: Antwort einer anderen Person,
 * Antwort aus einem externen Client, neue Nachricht, neue Zuständigkeit und
 * „erledigt“ verlangen eine ausdrückliche Bestätigung; ein entzogenes oder
 * reines Leserecht sendet nicht — auch nicht aus einem bestehenden Entwurf.
 */
final class MailSendGuardTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $anna;

    private User $ben;

    private User $lea;

    private MailAccount $shared;

    private MailFolder $inbox;

    private MailFolder $sent;

    private MailMessage $message;

    private MailSendGuard $guard;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-17 10:00:00');
        $this->setUpOrganization();
        $this->anna = $this->orgUser(['name' => 'Anna Verwalterin']);
        $this->ben = $this->orgUser(['name' => 'Ben Bearbeiter']);
        $this->lea = $this->orgUser(['name' => 'Lea Leserin']);
        $this->shared = MailAccount::factory()->sharedBy($this->anna)->status(MailAccountStatus::Active)->create([
            'name' => 'Team Service',
            'email_address' => 'service@example.test',
        ]);
        MailAccountMember::query()->create(['mail_account_id' => $this->shared->id, 'user_id' => $this->ben->id, 'can_read' => true, 'can_edit' => true, 'can_send' => true]);
        MailAccountMember::query()->create(['mail_account_id' => $this->shared->id, 'user_id' => $this->lea->id, 'can_read' => true]);
        $this->inbox = $this->folder(MailFolderRole::Inbox);
        $this->sent = $this->folder(MailFolderRole::Sent);
        $this->message = MailMessage::factory()->create(['mail_folder_id' => $this->inbox->id, 'subject' => 'Vertrauliche Reklamation']);
        $this->guard = app(MailSendGuard::class);
    }

    private function folder(MailFolderRole $role): MailFolder {
        return MailFolder::factory()->create(['mail_account_id' => $this->shared->id, 'role' => $role, 'remote_id' => $role->value . '-' . $this->shared->id]);
    }

    /** @param  array<string, mixed>  $attributes Nachricht im selben Verlauf, wie sie ein Abgleich anlegt. */
    private function inThread(MailFolder $folder, array $attributes = []): MailMessage {
        return MailMessage::factory()->create($attributes + [
            'mail_folder_id' => $folder->id,
            'thread_key' => $this->message->thread_key,
            'received_at' => now(),
        ]);
    }

    /** @return list<MailSendConflictKind> */
    private function kinds(MailSendCheck $check): array {
        return array_map(static fn (MailSendConflict $c): MailSendConflictKind => $c->kind, $check->conflicts);
    }

    public function test_two_people_replying_at_the_same_time(): void {
        $annaOpened = $this->guard->snapshot($this->message);
        $benOpened = $this->guard->snapshot($this->message);
        Carbon::setTestNow('2026-12-17 10:05:00');

        $benCheck = $this->guard->check($this->ben, $this->shared, $benOpened);
        $this->assertTrue($benCheck->mayProceed(null));
        app(MailMessageHandlings::class)->recordReply($this->message, $this->ben);

        $annaCheck = $this->guard->check($this->anna, $this->shared, $annaOpened);
        $this->assertSame([MailSendConflictKind::Replied], $this->kinds($annaCheck));
        $this->assertTrue($annaCheck->requiresConfirmation());
        $this->assertStringContainsString('Ben Bearbeiter', $annaCheck->conflicts[0]->text());
        $this->assertFalse($annaCheck->mayProceed(null));
        $this->assertFalse($annaCheck->mayProceed('irgendwas'));
        $this->assertTrue($annaCheck->mayProceed($annaCheck->fingerprint()));

        // Die eigene Antwort ist kein Konflikt.
        $this->assertSame([], $this->guard->check($this->ben, $this->shared, $benOpened)->conflicts);
    }

    public function test_reply_from_an_external_client_and_new_messages_are_reported(): void {
        $opened = $this->guard->snapshot($this->message);
        Carbon::setTestNow('2026-12-17 10:20:00');

        // Gesendet-Ordner aus Outlook und eine Kopie mit eigener Absenderadresse im Posteingang.
        $this->inThread($this->sent, ['from_address' => 'kollegin@example.test', 'sent_at' => now()->subMinutes(5)]);
        $this->inThread($this->inbox, ['from_address' => 'Service@Example.test']);
        $this->inThread($this->inbox, ['from_address' => 'kunde@example.test']);
        $this->inThread($this->inbox, ['from_address' => 'kunde@example.test', 'received_at' => now()->subMinute()]);

        $check = $this->guard->check($this->ben, $this->shared, $opened);

        $this->assertSame([MailSendConflictKind::RepliedElsewhere, MailSendConflictKind::NewMessage], $this->kinds($check));
        $this->assertSame(2, $check->conflicts[0]->count);
        $this->assertSame(2, $check->conflicts[1]->count);
        $this->assertSame('2026-12-17 10:20:00', $check->conflicts[1]->at?->format('Y-m-d H:i:s'));
        $this->assertStringContainsString('2', $check->conflicts[1]->text());
        $this->assertFalse($check->mayProceed(null));

        // Außerhalb einer Anfrage teilt keine Middleware den Fehlerbeutel.
        View::share('errors', new ViewErrorBag);
        $rendered = view('mailclient.team._send_notice', ['check' => $check])->render();
        $this->assertStringContainsString('name="' . MailSendCheck::ACK_FIELD . '"', $rendered);
        $this->assertStringContainsString('value="' . $check->fingerprint() . '"', $rendered);
        $this->assertStringNotContainsString('Reklamation', $rendered);
    }

    public function test_moves_drafts_trash_and_own_dispatches_are_not_new(): void {
        $opened = $this->guard->snapshot($this->message);
        Carbon::setTestNow('2026-12-17 10:20:00');

        // Verschoben: neue Zeile mit demselben stabilen Schlüssel.
        $archive = $this->folder(MailFolderRole::Archive);
        $this->inThread($archive, ['stable_key' => $this->message->stable_key, 'internet_message_id' => $this->message->internet_message_id]);
        $this->message->forceFill(['remote_deleted_at' => now()])->save();
        $this->inThread($this->folder(MailFolderRole::Drafts), ['from_address' => 'service@example.test']);
        $this->inThread($this->folder(MailFolderRole::Trash), ['from_address' => 'kunde@example.test']);
        $dispatch = MailDispatch::factory()->create(['mail_account_id' => $this->shared->id, 'user_id' => $this->ben->id]);
        $this->inThread($this->sent, ['internet_message_id' => $dispatch->internet_message_id, 'from_address' => 'service@example.test']);

        $this->assertSame([], $this->guard->check($this->anna, $this->shared, $opened)->conflicts);
    }

    public function test_reassignment_and_completion_by_others(): void {
        $opened = $this->guard->snapshot($this->message);
        $handlings = app(MailMessageHandlings::class);
        Carbon::setTestNow('2026-12-17 10:10:00');

        $handlings->assign($this->anna, $this->message, $this->lea);
        $handlings->setStatus($this->anna, $this->message, MailHandlingStatus::Done);

        $check = $this->guard->check($this->ben, $this->shared, $opened);
        $this->assertSame([MailSendConflictKind::Reassigned, MailSendConflictKind::Completed], $this->kinds($check));
        $this->assertStringContainsString('Lea Leserin', $check->conflicts[0]->text());
        $this->assertStringContainsString('Anna Verwalterin', $check->conflicts[1]->text());

        // Wer selbst zugewiesen und erledigt hat, sieht keinen Konflikt.
        $this->assertSame([], $this->guard->check($this->anna, $this->shared, $opened)->conflicts);
        // Auch nicht, wer jetzt selbst zuständig ist.
        $handlings->assign($this->anna, $this->message, $this->ben);
        $this->assertSame([MailSendConflictKind::Completed], $this->kinds($this->guard->check($this->ben, $this->shared, $opened)));
    }

    public function test_a_confirmation_only_covers_the_state_it_saw(): void {
        $opened = $this->guard->snapshot($this->message);
        Carbon::setTestNow('2026-12-17 10:10:00');
        $this->inThread($this->inbox, ['from_address' => 'kunde@example.test']);
        $first = $this->guard->check($this->ben, $this->shared, $opened);
        $acknowledged = $first->fingerprint();
        $this->assertTrue($first->mayProceed($acknowledged));

        app(MailMessageHandlings::class)->recordReply($this->message, $this->anna);
        $second = $this->guard->check($this->ben, $this->shared, $opened);

        $this->assertFalse($second->mayProceed($acknowledged));
        $this->assertTrue($second->mayProceed($second->fingerprint()));
    }

    public function test_snapshot_token_round_trip_and_tampering(): void {
        app(MailMessageHandlings::class)->assign($this->anna, $this->message, $this->lea);
        app(MailMessageHandlings::class)->recordReply($this->message, $this->anna);
        $snapshot = $this->guard->snapshot($this->message);

        $token = $snapshot->toToken();
        $restored = MailHandlingSnapshot::fromToken($token);

        $this->assertNotNull($restored);
        $this->assertSame($snapshot->messageId, $restored->messageId);
        $this->assertSame($snapshot->threadWatermark, $restored->threadWatermark);
        $this->assertSame((int) $this->lea->id, $restored->assigneeId);
        $this->assertSame(MailHandlingStatus::Open, $restored->status);
        $this->assertSame('2026-12-17 10:00:00', $restored->lastReplyAt?->format('Y-m-d H:i:s'));
        $this->assertStringNotContainsString('Reklamation', $token);
        $this->assertNull(MailHandlingSnapshot::fromToken(null));
        $this->assertNull(MailHandlingSnapshot::fromToken(''));
        $this->assertNull(MailHandlingSnapshot::fromToken('kein-token'));
        $this->assertNull(MailHandlingSnapshot::fromToken(substr($token, 0, -4) . 'AAAA'));
        // Höhere Marke mit alter Signatur würde Konflikte verschweigen.
        $forged = CryptoHelper::base64UrlEncode('1|' . $snapshot->messageId . '|999999999|-|-|-|' . $snapshot->openedAt->getTimestamp());
        $this->assertNull(MailHandlingSnapshot::fromToken($forged . '.' . explode('.', $token, 2)[1]));
        $this->assertSame([], $this->guard->check($this->anna, $this->shared, $restored)->conflicts);
    }

    public function test_read_only_member_cannot_send(): void {
        $opened = $this->guard->snapshot($this->message);

        foreach ([null, $opened] as $snapshot) {
            $check = $this->guard->check($this->lea, $this->shared, $snapshot);
            $this->assertFalse($check->allowed);
            $this->assertFalse($check->mayProceed(null));
            $this->assertFalse($check->mayProceed($check->fingerprint()));
        }
        $this->assertTrue($this->guard->check($this->ben, $this->shared)->mayProceed(null));
    }

    public function test_revoking_rights_between_draft_and_send(): void {
        $draft = MailDraft::factory()->create(['mail_account_id' => $this->shared->id, 'author_user_id' => $this->ben->id, 'source_message_id' => $this->message->id]);
        $dispatch = MailDispatch::factory()->create(['mail_account_id' => $this->shared->id, 'user_id' => $this->ben->id]);
        $attachment = MailAttachment::factory()->create(['mail_message_id' => $this->message->id]);
        $access = app(MailAccountAccess::class);
        $opened = $this->guard->snapshot($this->message);
        $this->assertTrue($access->allowsDraft($this->ben, $draft));
        $this->assertTrue($this->guard->check($this->ben, $this->shared, $opened)->mayProceed(null));

        // Senden und Bearbeiten entzogen: der Entwurf trägt kein Recht weiter.
        $member = MailAccountMember::query()->where('mail_account_id', $this->shared->id)->where('user_id', $this->ben->id)->firstOrFail();
        app(MailAccountMembers::class)->update($this->anna, $member, [MailRight::Read]);
        $this->assertFalse($this->guard->check($this->ben, $this->shared, $opened)->mayProceed(null));
        $this->assertFalse($access->allowsDraft($this->ben, $draft));
        $this->assertFalse($access->allowsDispatch($this->ben, $dispatch));
        $this->assertTrue($access->allowsMessage($this->ben, $this->message));

        // Ganz entfernt: Lesen, Anhänge, Suche enden sofort.
        app(MailAccountMembers::class)->remove($this->anna, $member->fresh() ?? $member);
        $this->assertFalse($access->allowsMessage($this->ben, $this->message));
        $this->assertFalse($access->allowsAttachment($this->ben, $attachment));
        $this->assertFalse($this->guard->check($this->ben, $this->shared, $opened)->allowed);
        $this->actingAs($this->ben)->get(route('mailclient.messages.show', $this->message))->assertNotFound();
        $this->actingAs($this->ben)
            ->get(route('mailclient.index', ['account' => $this->shared->sqid, 'q' => 'Reklamation', 'from' => '2026-12-01', 'to' => '2026-12-31']))
            ->assertOk()
            ->assertDontSee('Vertrauliche Reklamation');
    }

    public function test_new_mail_without_source_only_needs_the_send_right(): void {
        $this->assertTrue($this->guard->check($this->ben, $this->shared)->mayProceed(null));

        $opened = $this->guard->snapshot($this->message);
        $this->message->delete();
        $check = $this->guard->check($this->ben, $this->shared, $opened);
        $this->assertTrue($check->allowed);
        $this->assertSame([], $check->conflicts);
    }
}
