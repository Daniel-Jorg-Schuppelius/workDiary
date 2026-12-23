<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WebInquiryFormTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Sales\WebInquiry;

use App\Enums\Notification\NotificationEvent;
use App\Enums\Privacy\RetentionProposalStatus;
use App\Enums\Sales\{LeadSource, LeadStatus};
use App\Enums\User\Permission;
use App\Http\Middleware\ThrottleRequestsPerRoute;
use App\Mail\CommunicationNoteReplyMail;
use App\Models\Communication\CommunicationNote;
use App\Models\Platform\{Organization, Team, User};
use App\Models\Privacy\RetentionProposal;
use App\Models\Sales\{Lead, LeadIntake, WebInquiryForm};
use App\Services\Privacy\SubjectData\WebInquirySection;
use App\Services\Retention\RetentionScanService;
use App\Services\Sales\WebInquiry\{WebInquiryFormState, WebInquiryMailer};
use Carbon\Carbon;
use CommonToolkit\Enums\HashAlgorithm;
use CommonToolkit\Helper\Data\CryptoHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Mail, RateLimiter};
use Illuminate\Testing\TestResponse;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Anfrageformular der Website → Lead (Feature 219, MVP-2074): Verwaltung mit
 * Recht und Datenschutzpflicht, Schutz ohne Dritte, Einbettung nur für
 * eingetragene Domains, Eingangsbestätigung ohne Absendertext, Annehmen und
 * Absagen samt Löschfrist, Mandantentrennung und Auskunft. Alle Namen erfunden.
 */
final class WebInquiryFormTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-03-02 09:00:00');
        $this->withoutMiddleware(ThrottleRequestsPerRoute::class);
        $this->setUpOrganization();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $this->admin = $this->orgAdmin();
        Mail::fake();
    }

    protected function tearDown(): void {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_form_cannot_be_activated_without_privacy_notice(): void {
        $payload = [
            'name' => 'Kontakt Website (Test)',
            'is_active' => '1',
            'fields' => [['key' => 'budget', 'label' => 'Budget', 'type' => 'choice', 'options' => "klein\ngroß"]],
        ];
        $this->actingAs($this->admin)->post(route('leads.web-forms.store'), $payload)->assertSessionHasErrors('is_active');
        $this->assertSame(0, WebInquiryForm::query()->count());

        $this->actingAs($this->admin)->post(route('leads.web-forms.store'), $payload + ['privacy_notice' => 'Wir nutzen Ihre Angaben nur für die Anfrage.'])
            ->assertSessionHasNoErrors();
        $form = WebInquiryForm::query()->sole();
        $this->assertTrue($form->is_active);
        $this->assertMatchesRegularExpression('/^[a-z0-9]{32}$/', $form->public_key);
        $this->assertSame(['budget'], array_map(static fn ($f): string => $f->key, $form->fields->all()));

        // Upload- und Unterschriftsfelder sowie reservierte Schlüssel sind ausgeschlossen.
        $this->actingAs($this->admin)->put(route('leads.web-forms.update', $form), [
            'name' => 'Kontakt Website (Test)',
            'privacy_notice' => 'Hinweis (Test)',
            'fields' => [['key' => 'scan', 'label' => 'Scan', 'type' => 'file']],
        ])->assertSessionHasErrors('fields');
        $this->actingAs($this->admin)->put(route('leads.web-forms.update', $form), [
            'name' => 'Kontakt Website (Test)',
            'privacy_notice' => 'Hinweis (Test)',
            'fields' => [['key' => 'email', 'label' => 'E-Mail', 'type' => 'text']],
        ])->assertSessionHasErrors('fields');
        $this->actingAs($this->admin)->put(route('leads.web-forms.update', $form), [
            'name' => 'Kontakt Website (Test)',
            'privacy_notice' => 'Hinweis (Test)',
            'embed_origins' => "https://www.example.test\nhttp://unsicher.example.test",
        ])->assertSessionHasErrors('embed_origins');
    }

    public function test_administration_needs_the_permission_and_stays_in_the_organization(): void {
        $member = $this->orgUser();
        $this->assertFalse($member->can(Permission::LeadsWebformManage->value));
        $this->actingAs($member)->get(route('leads.web-forms.index'))->assertForbidden();
        $this->actingAs($member)->post(route('leads.web-forms.store'), ['name' => 'X'])->assertForbidden();

        $this->actingAs($this->admin)->get(route('leads.web-forms.index'))->assertOk()->assertSee(__('web_inquiry.admin.title'));
        $this->actingAs($this->admin)->get(route('leads.web-forms.create'))->assertOk()->assertSee('name="privacy_notice"', false);

        $other = Organization::factory()->create();
        $foreign = WebInquiryForm::factory()->create(['organization_id' => $other->id]);
        $this->actingAs($this->admin)->get(route('leads.web-forms.edit', $foreign))->assertNotFound();
        $this->actingAs($this->admin)->delete(route('leads.web-forms.destroy', $foreign))->assertNotFound();
        $this->assertTrue(WebInquiryForm::query()->withoutGlobalScopes()->whereKey($foreign->id)->exists());
    }

    public function test_submission_creates_a_website_lead_with_frozen_details_team_and_confirmation(): void {
        $member = $this->userWithRole('geschaeftsfuehrung');
        $plain = $this->orgUser();
        $this->assertFalse($plain->can(Permission::CustomerView->value));
        $team = Team::factory()->create(['organization_id' => $this->organization->id, 'lead_user_id' => $this->admin->id]);
        $member->teams()->attach($team->id);
        $plain->teams()->attach($team->id);
        $form = $this->form(['team_id' => $team->id]);
        $existing = Lead::query()->create(['organization_id' => $this->organization->id, 'contact_name' => 'Frühere Anfrage', 'email' => 'max.muster@example.test', 'source' => 'web', 'status' => 'new']);

        $this->submit($form, ['message' => 'Bitte rufen Sie mich zurück (Test).', 'values' => ['budget' => 'large']])
            ->assertOk()->assertSee(__('web_inquiry.public.thanks'));

        $lead = Lead::query()->whereKeyNot($existing->id)->sole();
        $this->assertSame(LeadSource::Web, $lead->source);
        $this->assertSame(LeadStatus::New, $lead->status);
        $this->assertSame('Max', $lead->contact_first_name);
        $this->assertSame('Muster', $lead->contact_last_name);
        $this->assertSame('max.muster@example.test', $lead->email);
        $this->assertSame((int) $team->id, (int) $lead->team_id);
        $this->assertSame((int) $form->id, (int) $lead->web_inquiry_form_id);
        $this->assertSame('large', $lead->inquiry?->values->get('budget'));
        $this->assertTrue($lead->inquiry->values->get('privacy_consent'));
        $this->assertSame($form->privacy_notice, $lead->inquiry->schema->get('privacy_consent')?->help, 'Der bestätigte Hinweis bleibt eingefroren.');

        // Benachrichtigung an Team und Teamleitung; Eingangsbestätigung ohne die Nachricht des Absenders.
        foreach ([$member, $this->admin] as $recipient) {
            $notification = $recipient->notifications()->sole();
            $this->assertSame(NotificationEvent::LeadIntakeWebInquiryReceived->value, $notification->data['event'] ?? null);
            $this->assertStringNotContainsString('Muster', (string) json_encode($notification->data), 'Ohne Angaben des Absenders.');
        }
        $this->assertSame(0, $plain->notifications()->count(), 'Nur wer Leads sehen darf.');
        Mail::assertQueued(CommunicationNoteReplyMail::class, static fn (CommunicationNoteReplyMail $mail): bool => $mail->hasTo('max.muster@example.test')
            && ! str_contains($mail->messageText, 'zurück (Test)') && str_contains($mail->messageText, 'Kontaktformular (Test)'));

        // Dublettenhinweis am Lead.
        $this->actingAs($this->admin)->get(route('leads.show', $lead))->assertOk()
            ->assertSee(__('web_inquiry.lead.duplicates'))->assertSee('Frühere Anfrage')
            ->assertSee(__('web_inquiry.lead.accept'));
    }

    public function test_bots_get_the_same_thanks_page_without_a_lead(): void {
        $form = $this->form();
        $thanks = __('web_inquiry.public.thanks');

        $this->submit($form, ['website' => 'https://spam.example.test'])->assertOk()->assertSee($thanks);
        $this->submit($form, [], WebInquiryFormState::issue((int) $form->id, now()->getTimestamp()))->assertOk()->assertSee($thanks);
        $this->submit($form, [], 'kaputt')->assertOk()->assertSee($thanks);
        $this->submit($form, [], WebInquiryFormState::issue((int) $form->id + 1, now()->subMinute()->getTimestamp()))->assertOk()->assertSee($thanks);
        $this->assertSame(0, Lead::query()->count(), 'Falle, zu schnell, kaputt oder fremd: kein Lead.');
        $this->clearAddressLimit();

        $state = WebInquiryFormState::issue((int) $form->id, now()->subSeconds(10)->getTimestamp());
        $this->submit($form, [], $state)->assertOk();
        $this->submit($form, [], $state)->assertOk()->assertSee($thanks);
        $this->assertSame(1, Lead::query()->count(), 'Ein Zustand zählt nur einmal.');
        Mail::assertQueuedCount(1);
    }

    public function test_invalid_input_shows_the_form_again_without_a_lead(): void {
        $form = $this->form();
        $this->submit($form, ['email' => 'keine-adresse', 'privacy_consent' => '0'])
            ->assertStatus(422)->assertSee('class="alert alert-error text-sm" role="alert"', false)->assertSee('name="form_state"', false);
        $this->assertSame(0, Lead::query()->count());
    }

    public function test_submissions_are_throttled_per_address(): void {
        $form = $this->form();
        for ($i = 0; $i < 5; $i++) {
            $this->submit($form, ['website' => 'falle'])->assertOk();
        }
        $this->submit($form)->assertStatus(429)->assertSee(__('web_inquiry.public.limited'));
        $this->assertSame(0, Lead::query()->count());
    }

    public function test_embedding_only_for_listed_domains_and_strict_headers(): void {
        $closed = $this->form();
        $response = $this->get(route('web-inquiry.show', ['key' => $closed->public_key]))->assertOk();
        $this->assertStringContainsString("frame-ancestors 'none'", (string) $response->headers->get('Content-Security-Policy'));
        $this->assertSame('DENY', $response->headers->get('X-Frame-Options'));
        $this->assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
        $this->assertStringContainsString('noindex', (string) $response->headers->get('X-Robots-Tag'));
        $this->assertStringNotContainsString('Set-Cookie', (string) $response->headers->__toString(), 'Ohne Sitzung, auch eingebettet.');

        $open = $this->form(['embed_origins' => "https://www.example.test\nhttps://shop.example.test"]);
        $response = $this->get(route('web-inquiry.show', ['key' => $open->public_key]))->assertOk();
        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString('frame-ancestors https://www.example.test https://shop.example.test', $csp);
        $this->assertStringNotContainsString("frame-ancestors 'self'", $csp);
        $this->assertFalse($response->headers->has('X-Frame-Options'));
    }

    public function test_inactive_unknown_or_unannounced_forms_are_not_found(): void {
        $inactive = $this->form(['is_active' => false]);
        $this->get(route('web-inquiry.show', ['key' => $inactive->public_key]))->assertNotFound();
        $this->get(route('web-inquiry.show', ['key' => str_repeat('a', 32)]))->assertNotFound();

        $noNotice = $this->form();
        $noNotice->forceFill(['privacy_notice' => ' '])->saveQuietly();
        $this->get(route('web-inquiry.show', ['key' => $noNotice->public_key]))->assertNotFound();
        $this->submit($noNotice)->assertNotFound();
        $this->assertSame(0, Lead::query()->count());
    }

    public function test_confirmation_is_limited_per_recipient(): void {
        $form = $this->form();
        for ($i = 0; $i < 3; $i++) {
            $this->clearAddressLimit();
            $this->submit($form)->assertOk();
        }
        $this->assertSame(3, Lead::query()->count());
        Mail::assertQueuedCount(2);
    }

    public function test_accept_opens_the_intake_and_needs_rights_in_the_same_organization(): void {
        $lead = $this->leadFromForm();
        $member = $this->orgUser();
        $this->assertFalse($member->can(Permission::CustomerUpdate->value));
        $this->actingAs($member)->post(route('leads.web-inquiry.accept', $lead))->assertForbidden();

        $other = Organization::factory()->create();
        $foreign = Lead::query()->create(['organization_id' => $other->id, 'contact_name' => 'Fremd (Test)', 'source' => 'web', 'status' => 'new', 'web_inquiry_form_id' => null]);
        $this->actingAs($this->admin)->post(route('leads.web-inquiry.accept', $foreign))->assertNotFound();

        $response = $this->actingAs($this->admin)->post(route('leads.web-inquiry.accept', $lead));
        $intake = LeadIntake::query()->where('lead_id', $lead->id)->sole();
        $response->assertRedirect(route('leads.intakes.show', [$lead, $intake]));
        $this->assertSame(LeadStatus::Qualified, $lead->refresh()->status);
    }

    public function test_decline_sends_the_previewed_mail_closes_the_lead_and_retention_removes_the_inquiry(): void {
        $lead = $this->leadFromForm();
        $this->actingAs($this->admin)->get(route('leads.web-inquiry.decline-form', $lead))->assertOk()
            ->assertSee('max.muster@example.test')->assertSee(__('web_inquiry.decline.submit'));

        $this->actingAs($this->admin)->post(route('leads.web-inquiry.decline', $lead), [
            'subject' => 'Ihre Anfrage (Test)',
            'body' => "Guten Tag,\nleider passt es nicht (Test).",
        ])->assertRedirect(route('leads.show', $lead));
        Mail::assertSent(CommunicationNoteReplyMail::class, static fn (CommunicationNoteReplyMail $mail): bool => $mail->hasTo('max.muster@example.test') && str_contains($mail->messageText, 'passt es nicht'));
        $lead->refresh();
        $this->assertSame(LeadStatus::Discarded, $lead->status);
        $this->assertTrue(CommunicationNote::query()->where('notable_id', $lead->id)->where('subject', 'Ihre Anfrage (Test)')->exists());

        // Zweites Absenden: abgeschlossen, keine zweite Mail.
        $this->actingAs($this->admin)->post(route('leads.web-inquiry.decline', $lead), ['subject' => 'Nochmal', 'body' => 'Nochmal'])->assertSessionHas('error');
        Mail::assertSentCount(1);
        $this->actingAs($this->admin)->get(route('leads.web-inquiry.decline-form', $lead))->assertNotFound();

        // Nach Ablauf der Löschfrist (sechs Monate ab letztem Kontakt) gehen Angaben und Anfrage.
        Carbon::setTestNow('2026-09-10 09:00:00');
        $scan = app(RetentionScanService::class);
        $scan->scan($this->organization->refresh());
        $proposal = RetentionProposal::query()->where('area', 'leads')->where('subject_id', $lead->id)->sole();
        $scan->approve($proposal, $this->admin);
        $scan->purge($proposal->refresh(), $this->admin);
        $this->assertSame(RetentionProposalStatus::Purged, $proposal->refresh()->status);
        $lead->refresh();
        $this->assertNotNull($lead->anonymized_at);
        $this->assertNull($lead->inquiry);
        $this->assertNull($lead->email);
        $this->assertNull($lead->contact_first_name);
        $this->assertNull($lead->contact_last_name);
        $this->assertNull($lead->interest);
    }

    public function test_subject_access_contains_the_frozen_inquiry(): void {
        $lead = $this->leadFromForm();
        $data = (new WebInquirySection)->build($lead);
        $rows = array_merge(...array_values($data['lists'] ?? []));
        $values = array_column($rows, (string) __('web_inquiry.dsar.column.value'));
        $this->assertContains('Kontaktformular (Test)', $values);
        $this->assertContains('max.muster@example.test', $values);
        $this->assertContains('Wir verarbeiten Ihre Angaben nur zur Beantwortung der Anfrage.', $values);
    }

    public function test_bots_from_many_addresses_do_not_close_the_form_for_people(): void {
        $form = $this->form();
        // Mehr Fallen-Treffer als das Formularbudget einer Stunde, verteilt auf viele Adressen.
        for ($address = 1; $address <= 13; $address++) {
            $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.' . $address]);
            for ($i = 0; $i < 5; $i++) {
                $this->submit($form, ['website' => 'falle'])->assertOk();
            }
        }
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7']);
        $this->submit($form)->assertOk()->assertSee(__('web_inquiry.public.thanks'));
        $this->assertSame(1, Lead::query()->count(), 'Nur angelegte Leads zählen gegen das Formular.');
    }

    public function test_ipv6_addresses_of_one_network_share_the_address_budget(): void {
        $form = $this->form();
        for ($i = 1; $i <= 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:2::' . $i]);
            $this->submit($form, ['website' => 'falle'])->assertOk();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:2:ffff::1']);
        $this->submit($form)->assertStatus(429);
        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:3::1']);
        $this->submit($form)->assertOk();
        $this->assertSame(1, Lead::query()->count());
    }

    public function test_confirmation_limit_counts_the_mailbox_not_the_address_variant(): void {
        $form = $this->form();
        foreach (['opfer+1@example.test', 'Opfer+zwei@example.test', 'opfer@example.test'] as $email) {
            $this->clearAddressLimit();
            $this->submit($form, ['email' => $email])->assertOk();
        }
        $this->assertSame(3, Lead::query()->count());
        Mail::assertQueuedCount(2);
    }

    public function test_confirmations_per_form_and_day_are_limited(): void {
        $form = $this->form();
        RateLimiter::increment('web-inquiry-confirm:form:' . $form->id, 86400, WebInquiryMailer::CONFIRMATIONS_PER_FORM_DAY);
        $this->submit($form, ['email' => 'neu@example.test'])->assertOk();
        $this->assertSame(1, Lead::query()->count());
        Mail::assertNothingQueued();
    }

    /** Je Adresse höchstens fünf Versuche in der Minute — längere Abläufe setzen den Zähler zurück. */
    private function clearAddressLimit(): void {
        RateLimiter::clear('web-inquiry:ip:' . CryptoHelper::hash('127.0.0.1', HashAlgorithm::SHA1) . ':m');
    }

    /** @param  array<string, mixed>  $attributes */
    private function form(array $attributes = []): WebInquiryForm {
        return WebInquiryForm::factory()->create(['organization_id' => $this->organization->id, 'created_by' => $this->admin->id, ...$attributes]);
    }

    private function leadFromForm(): Lead {
        $this->submit($this->form())->assertOk();

        return Lead::query()->latest('id')->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $input
     *
     * @return TestResponse<\Illuminate\Http\Response>
     */
    private function submit(WebInquiryForm $form, array $input = [], ?string $state = null): TestResponse {
        return $this->post(route('web-inquiry.submit', ['key' => $form->public_key]), [
            'first_name' => 'Max',
            'last_name' => 'Muster',
            'company' => 'Muster Beispiel GmbH (Test)',
            'email' => 'max.muster@example.test',
            'phone' => '+49 30 1234567',
            'privacy_consent' => '1',
            'form_state' => $state ?? WebInquiryFormState::issue((int) $form->id, now()->subSeconds(10)->getTimestamp()),
            'website' => '',
            ...$input,
        ]);
    }
}
