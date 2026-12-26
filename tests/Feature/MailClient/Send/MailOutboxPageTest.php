<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailOutboxPageTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Send;

use App\Enums\MailClient\{MailDispatchStatus, MailSendOutcome};
use App\Models\MailClient\{MailAccount, MailDispatch, MailDraft};
use App\Models\Platform\User;
use App\Services\MailClient\Dto\SendResult;
use App\Services\MailClient\Send\MailDispatchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\{Carbon, Str};
use Illuminate\Support\Facades\{Queue, Storage};
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Postausgang und Hinweis im Postfach (MVP-2041): Offenes steht immer da,
 * Erledigtes im Zeitraum; fremde Aufträge erscheinen nicht; die Oberfläche
 * spricht von „angenommen“, nie von „zugestellt“.
 */
final class MailOutboxPageTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private SendTestMailProvider $provider;

    private User $anna;

    private MailAccount $account;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 09:00:00');
        $this->setUpOrganization();
        Storage::fake('local');
        $this->provider = SendTestMailProvider::register();
        $this->anna = $this->orgUser();
        $this->account = MailAccount::factory()->personalOf($this->anna)->create(['provider' => SendTestMailProvider::KEY, 'name' => 'Annas Postfach']);
    }

    private function send(string $subject): MailDispatch {
        $draft = MailDraft::factory()->create(['mail_account_id' => $this->account->id, 'author_user_id' => $this->anna->id, 'subject' => $subject]);

        return app(MailDispatchService::class)->send($this->anna, $draft, 1, (string) Str::uuid());
    }

    public function test_outbox_lists_open_and_recent_dispatches_of_the_person(): void {
        $this->provider->sendResults = [new SendResult(MailSendOutcome::Unknown, errorCode: 'transport')];
        $unknown = $this->send('Ungeklärte Anfrage');
        $accepted = $this->send('Angenommene Antwort');
        $old = $this->send('Alte Nachricht');
        MailDispatch::query()->withoutGlobalScopes()->whereKey($old->id)->update(['updated_at' => '2026-06-01 10:00:00']);
        // Ein fremder Auftrag erscheint nicht.
        $ben = $this->orgUser();
        $foreign = MailAccount::factory()->personalOf($ben)->create(['provider' => SendTestMailProvider::KEY]);
        MailDispatch::factory()->create(['mail_account_id' => $foreign->id, 'user_id' => $ben->id, 'status' => MailDispatchStatus::Unknown]);

        $page = $this->actingAs($this->anna)->get(route('mailclient.outbox.index'))->assertOk();

        $page->assertSee('Ungeklärte Anfrage')
            ->assertSee('Angenommene Antwort')
            ->assertDontSee('Alte Nachricht')
            ->assertSee(__('mailclient_send.status.accepted'))
            ->assertSee(__('mailclient_send.status.unknown'))
            ->assertSee(__('mailclient_send.hint.unknown'))
            ->assertSee(route('mailclient.outbox.confirm', $unknown), false)
            ->assertSee(route('mailclient.outbox.resend', $unknown), false)
            ->assertDontSee(route('mailclient.outbox.confirm', $accepted), false)
            ->assertSee('Annas Postfach')
            ->assertDontSee('zugestellt');
        $this->assertSame(2, substr_count((string) $page->getContent(), 'data-mail-dispatch="'));
    }

    public function test_mailbox_notice_counts_open_dispatches(): void {
        Queue::fake();
        $this->send('Wartet noch');
        $unknown = $this->send('Unklar');
        $unknown->forceFill(['status' => MailDispatchStatus::Unknown])->save();

        // Ohne angemeldete Person kein Hinweis.
        $this->assertStringNotContainsString('data-mail-outbox-notice', view('mailclient.outbox._notice', ['account' => $this->account])->render());

        $this->actingAs($this->anna);
        $html = view('mailclient.outbox._notice', ['account' => $this->account])->render();
        $this->assertStringContainsString(trans_choice('mailclient_send.notice.attention', 1, ['count' => 1]), $html);
        $this->assertStringContainsString(trans_choice('mailclient_send.notice.pending', 1, ['count' => 1]), $html);
        $this->assertStringContainsString(route('mailclient.outbox.index'), $html);
        $this->assertStringNotContainsString('Unklar', $html);

        // Erledigt: kein Hinweis mehr.
        app(MailDispatchService::class)->dismiss($unknown);
        MailDispatch::query()->withoutGlobalScopes()->where('status', MailDispatchStatus::Queued->value)->update(['status' => MailDispatchStatus::Cancelled->value]);
        $this->assertStringNotContainsString('data-mail-outbox-notice', view('mailclient.outbox._notice', ['account' => $this->account])->render());
    }

    public function test_compose_dialog_offers_send_only_with_send_right(): void {
        $this->actingAs($this->anna)->get(route('mailclient.drafts.create', ['account' => $this->account->sqid, 'dialog' => 1]))
            ->assertOk()
            ->assertSee('data-mail-compose-send', false)
            ->assertSee('name="idempotency_key"', false)
            ->assertSee(__('mailclient_send.dialog.send'));
    }
}
