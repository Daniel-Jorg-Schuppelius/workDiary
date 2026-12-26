<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailToneTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Mail;

use App\Enums\Integration\IntegrationInboxStatus;
use App\Enums\Mail\MailToneLevel;
use App\Enums\Notification\NotificationEvent;
use App\Models\Ai\{AiCapabilitySetting, AiProviderConnection};
use App\Models\Customer\Customer;
use App\Models\Integration\IntegrationInboxItem;
use App\Models\Mail\EmailConnection;
use App\Models\Platform\User;
use App\Notifications\GenericEventNotification;
use App\Services\Communication\Mail\MailToCommunicationNote;
use App\Services\Mail\Dto\MailToneVerdict;
use App\Services\Mail\{MailIntakeService, ParsedMessage};
use App\Services\Mail\Tone\{MailToneAnnotator, MailToneDigestSection};
use App\Settings\{SettingScope, SettingsRegistry};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{Notification, Storage};
use Tests\Concerns\WithOrganization;
use Tests\Support\FakeAiProviderFactory;
use Tests\TestCase;

/**
 * Ton-Ampel eingehender Mails (Feature 216, MVP-2065): ein KI-Aufruf je Mail,
 * Stichwort-Rückfall ohne KI, Rot sofort gemeldet, Gelb in der
 * Tageskurzfassung. Erfundene Namen, Adressen unter `example.test`.
 */
final class MailToneTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    private int $sequence = 0;

    protected function setUp(): void {
        parent::setUp();
        Storage::fake('local');
        $this->setUpOrganization(['locale' => 'de']);
        $this->admin = $this->orgAdmin();
    }

    private function switchOn(bool $on = true): void {
        app(SettingsRegistry::class)->set(MailToneAnnotator::SETTING, $on, SettingScope::Organization, $this->organization);
    }

    private function connection(): EmailConnection {
        return EmailConnection::query()->create([
            'organization_id' => $this->organization->id,
            'name' => 'Service',
            'host' => 'imap.firma.example.test',
            'port' => 993,
            'encryption' => 'ssl',
            'username' => 'service@firma.example.test',
            'password' => 'geheim',
            'folder' => 'INBOX',
            'active' => true,
        ]);
    }

    private function mail(string $body, string $subject = 'Unser Vertrag', bool $autoSubmitted = false): ParsedMessage {
        return new ParsedMessage(
            messageId: '<tone-' . (++$this->sequence) . '@example.test>',
            uid: $this->sequence,
            fromEmail: 'einkauf@kranich.example.test',
            fromName: 'Hedda Kranich',
            subject: $subject,
            body: $body,
            receivedAt: Carbon::now(),
            isAutoSubmitted: $autoSubmitted,
        );
    }

    private function intake(ParsedMessage $message, ?EmailConnection $connection = null): IntegrationInboxItem {
        app(MailIntakeService::class)->intake($this->organization, $connection ?? $this->connection(), $message);

        return IntegrationInboxItem::query()->withoutGlobalScopes()->where('external_id', $message->messageId)->firstOrFail();
    }

    private function enableAi(): AiProviderConnection {
        $connection = AiProviderConnection::factory()->create(['organization_id' => $this->organization->id]);
        AiCapabilitySetting::factory()->create([
            'organization_id' => $this->organization->id,
            'capability' => MailToneAnnotator::CAPABILITY,
            'enabled' => true,
            'allowed_connection_ids' => [(int) $connection->id],
            'default_connection_id' => (int) $connection->id,
        ]);

        return $connection;
    }

    public function test_cancellation_without_ai_is_red_by_keywords_and_alerts_without_mail_details(): void {
        $this->switchOn();
        Notification::fake();

        $item = $this->intake($this->mail('Hiermit teile ich mit: Ich kündige den Wartungsvertrag zum Monatsende.'));

        $verdict = MailToneVerdict::fromSnapshot($item->remote_snapshot);
        $this->assertNotNull($verdict);
        $this->assertSame('red', $verdict->level->value);
        $this->assertSame(MailToneVerdict::SOURCE_KEYWORDS, $verdict->source);
        $this->assertSame(__('mail_tone.reason.cancellation'), $verdict->reason);

        Notification::assertSentTo($this->admin, GenericEventNotification::class, function (GenericEventNotification $notification): bool {
            $text = json_encode($notification->payload, JSON_THROW_ON_ERROR);

            return $notification->event === NotificationEvent::CommunicationMailToneRed
                && str_contains($text, 'Service')
                && ! str_contains($text, 'Kranich')
                && ! str_contains($text, 'Wartungsvertrag')
                && ! str_contains($text, 'Unser Vertrag');
        });
    }

    public function test_ai_verdict_is_used_with_one_call_per_mail(): void {
        $this->switchOn();
        $fake = FakeAiProviderFactory::install();
        $fake->extractionResponse = ['level' => 'Yellow', 'reason' => 'Der Absender wartet ungeduldig auf eine Antwort. Er nennt ein Datum.'];
        $this->enableAi();

        $item = $this->intake($this->mail('Wann bekomme ich endlich die Abrechnung?'));

        $verdict = MailToneVerdict::fromSnapshot($item->remote_snapshot);
        $this->assertSame('yellow', $verdict?->level->value);
        $this->assertSame(MailToneVerdict::SOURCE_AI, $verdict->source);
        $this->assertSame('Der Absender wartet ungeduldig auf eine Antwort.', $verdict->reason, 'Nur der erste Satz bleibt.');
        $this->assertSame(1, $fake->callCount());
    }

    public function test_ai_failure_falls_back_to_keywords_and_pauses_the_ai(): void {
        $this->switchOn();
        $fake = FakeAiProviderFactory::install();
        FakeAiProviderFactory::current()->failFor($this->enableAi());

        $first = $this->intake($this->mail('Wir werden rechtliche Schritte einleiten.'));
        $this->assertSame('red', MailToneVerdict::fromSnapshot($first->remote_snapshot)?->level->value);

        // Die Verbindung antwortet wieder, die Pause gilt trotzdem: kein Aufruf, Stichwörter entscheiden.
        $healthy = FakeAiProviderFactory::install();
        $second = $this->intake($this->mail('Ich warte seit zwei Wochen auf Ihre Rückmeldung.'));

        $verdict = MailToneVerdict::fromSnapshot($second->remote_snapshot);
        $this->assertSame('yellow', $verdict?->level->value);
        $this->assertSame(MailToneVerdict::SOURCE_KEYWORDS, $verdict->source);
        $this->assertSame(0, $healthy->callCount());
        $this->assertSame(0, $fake->callCount());
    }

    public function test_no_ampel_when_switched_off_auto_submitted_quoted_or_without_keyword(): void {
        Notification::fake();
        $connection = $this->connection();
        $this->assertNull(MailToneVerdict::fromSnapshot($this->intake($this->mail('Ich kündige.'), $connection)->remote_snapshot), 'Vorgabe ist aus.');

        $this->switchOn();
        $this->assertNull(MailToneVerdict::fromSnapshot($this->intake($this->mail('Ich kündige.', autoSubmitted: true), $connection)->remote_snapshot));
        $this->assertNull(MailToneVerdict::fromSnapshot($this->intake($this->mail('Danke für die Unterlagen, passt so.'), $connection)->remote_snapshot), 'Ohne Treffer nie grün.');
        $quoted = "Danke, das ist erledigt.\n\nAm 3. Dezember 2026 schrieb Hedda Kranich:\n> Ich kündige, wenn das nicht klappt.";
        $this->assertNull(MailToneVerdict::fromSnapshot($this->intake($this->mail($quoted, 'Re: Termin'), $connection)->remote_snapshot), 'Zitierter Verlauf zählt nicht.');

        Notification::assertNothingSent();
    }

    public function test_yellow_mails_of_the_last_day_are_listed_in_the_digest_for_inbox_users(): void {
        $this->switchOn();
        $item = fn (string $title, string $level, int $hoursAgo, IntegrationInboxStatus $status = IntegrationInboxStatus::Open): IntegrationInboxItem => IntegrationInboxItem::query()->forceCreate([
            'organization_id' => $this->organization->id,
            'plugin_id' => MailIntakeService::PLUGIN_ID,
            'source' => 'imap',
            'target_type' => (new Customer())->getMorphClass(),
            'external_type' => MailIntakeService::EXTERNAL_TYPE,
            'external_id' => '<digest-' . (++$this->sequence) . '@example.test>',
            'dedupe_key' => 'message:<digest-' . $this->sequence . '@example.test>',
            'case_type' => IntegrationInboxItem::CASE_UNMATCHED,
            'status' => $status,
            'remote_snapshot' => (new MailToneVerdict(MailToneLevel::from($level), 'Nachfrage zum Stand.', MailToneVerdict::SOURCE_AI))->toSnapshot(),
            'display_title' => $title,
            'created_at' => now()->subHours($hoursAgo),
        ]);
        $item('Frage zur Rechnung', 'yellow', 2);
        $item('Kündigung', 'red', 2);
        $item('Alte Nachfrage', 'yellow', 30);
        $item('Erledigte Nachfrage', 'yellow', 2, IntegrationInboxStatus::Dismissed);

        $block = app(MailToneDigestSection::class)->section($this->admin, $this->organization);

        $this->assertNotNull($block);
        $this->assertSame(['Frage zur Rechnung — Nachfrage zum Stand.'], $block->lines);
        $this->assertNull(app(MailToneDigestSection::class)->section($this->orgUser(), $this->organization), 'Ohne Zugang zum Eingang kein Abschnitt.');

        $this->switchOn(false);
        $this->assertNull(app(MailToneDigestSection::class)->section($this->admin, $this->organization));
    }

    public function test_inbox_and_note_show_the_ampel(): void {
        $this->switchOn();
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'email' => 'einkauf@kranich.example.test']);
        $item = $this->intake($this->mail('Das ist eine Frechheit, ich erwarte eine Erklärung.'));

        $this->actingAs($this->admin)->get(route('admin.integration.inbox', ['plugin' => MailIntakeService::PLUGIN_ID]))
            ->assertOk()
            ->assertSee('data-mail-tone="red"', false)
            ->assertSee(__('mail_tone.reason.complaint'));

        $note = app(MailToCommunicationNote::class)->bookAsCommunicationNote($item, $customer, $this->admin);
        $this->assertSame('red', $note->mailOrigin()?->tone?->level->value);
        $this->actingAs($this->admin)->get(route('communication-notes.show', $note))
            ->assertOk()
            ->assertSee('data-mail-tone="red"', false);
    }

    public function test_settings_dialog_switches_the_check_for_admins_only(): void {
        $this->actingAs($this->admin)->get(route('admin.mail.tone.edit'))->assertOk()->assertSee(__('mail_tone.settings.enabled'));
        $this->actingAs($this->admin)->put(route('admin.mail.tone.update'), ['enabled' => '1'])->assertRedirect()->assertSessionHas('success');
        $this->assertTrue((bool) app(SettingsRegistry::class)->effective(MailToneAnnotator::SETTING, $this->organization->refresh())->value);

        $this->actingAs($this->orgUser())->put(route('admin.mail.tone.update'), ['enabled' => '0'])->assertForbidden();
        $this->assertTrue((bool) app(SettingsRegistry::class)->effective(MailToneAnnotator::SETTING, $this->organization->refresh())->value);
    }
}
