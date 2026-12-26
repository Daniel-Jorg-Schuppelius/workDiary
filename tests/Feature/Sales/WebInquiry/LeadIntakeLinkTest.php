<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : LeadIntakeLinkTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Sales\WebInquiry;

use App\Enums\Notification\NotificationEvent;
use App\Enums\Sales\LeadStatus;
use App\Enums\User\Permission;
use App\Mail\CommunicationNoteReplyMail;
use App\Models\Attachments\Attachment;
use App\Models\Platform\{LicenseFlagOverride, Organization, User};
use App\Models\Sales\{Lead, LeadIntake, LeadIntakeLink};
use App\Services\Licensing\FeatureFlagResolver;
use App\Services\Privacy\SubjectData\LeadIntakeSection;
use App\Services\Sales\Intake\{ExternalIntakeForm, IntakeKeys, IntakePackages, LeadIntakeLinkService};
use App\Services\Sales\Intake\Packages\GwgIntakeCheckPackage;
use App\Services\Sales\LeadService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Mail, Storage};
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\Feature\Sales\Concerns\BuildsLeadIntakes;
use Tests\TestCase;

/**
 * Aufnahmebogen über befristeten Link (Feature 219, MVP-2075): nur
 * freigegebene Felder, Bindung an die Sitzung, Widerruf und Ablauf ohne Daten,
 * Unterlagen mit Typ- und Größengrenze, Ausweiskopie nur im GwG-Paket und nur
 * mit eigenem Recht sichtbar, Meldung ohne Inhalt, Rechte, Mandanten,
 * Auskunft und Anonymisierung. Alle Angaben erfunden.
 */
final class LeadIntakeLinkTest extends TestCase {
    use BuildsLeadIntakes;
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    private User $clerk;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-03-02 09:00:00');
        Storage::fake('local');
        Mail::fake();
        $this->setUpOrganization();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $this->admin = $this->orgAdmin();
        $this->clerk = $this->userWithRole('buchhaltung');
        $this->enableGwg();
    }

    protected function tearDown(): void {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_link_shows_only_released_fields_and_saves_them(): void {
        [$lead, $intake, $url, $token] = $this->linkFor();
        $link = LeadIntakeLink::query()->sole();
        $this->assertNotSame($token, $link->token_hash);
        $this->assertSame(64, strlen($link->token_hash));
        Mail::assertSent(CommunicationNoteReplyMail::class, static fn (CommunicationNoteReplyMail $mail): bool => $mail->hasTo('erika.beispiel@example.com') && str_contains($mail->messageText, $url));

        $this->get($url)->assertRedirect(route('lead-intake-form.page', ['token' => $token]));
        $page = $this->get(route('lead-intake-form.page', ['token' => $token]))->assertOk();
        $page->assertSee('name="values[' . $this->gwg('first_name') . ']"', false)
            ->assertSee('name="values[' . $this->gwg('home_address') . ']"', false)
            ->assertDontSee($this->gwg('risk_level'))
            ->assertDontSee($this->gwg('verification_method'))
            ->assertDontSee($this->gwg('suspicion_checked'))
            ->assertDontSee('Laufende Buchhaltung', false)
            ->assertSee('name="document" value="' . $this->gwg(IntakeKeys::DOCUMENT_PREFIX . 'id_copy') . '"', false);
        $this->assertSame('no-referrer', $page->headers->get('Referrer-Policy'));
        $this->assertStringContainsString('noindex', (string) $page->headers->get('X-Robots-Tag'));
        $this->assertSame('DENY', $page->headers->get('X-Frame-Options'));
        $this->assertStringContainsString("frame-ancestors 'none'", (string) $page->headers->get('Content-Security-Policy'));

        // Speichern je Feld über den öffentlichen Weg.
        $version = (int) $intake->refresh()->version;
        $this->patchJson($this->autosaveUrl($token, $this->gwg('first_name')), ['version' => $version, 'value' => 'Erika'])
            ->assertOk()->assertJsonPath('version', $version + 1);
        $this->assertSame('Erika', $intake->refresh()->fieldDocumentValues()->get($this->gwg('first_name')));
        // Interne Felder und Ergänzungen bleiben zu.
        $this->patchJson($this->autosaveUrl($token, $this->gwg('risk_level')), ['version' => $version + 1, 'value' => 'low'])->assertStatus(422);
        $this->patchJson($this->autosaveUrl($token, $this->gwg('first_name')), ['version' => $version + 1, 'note' => 'x'])->assertStatus(422);
        $this->assertNull($intake->refresh()->fieldDocumentValues()->get($this->gwg('risk_level')));

        // Ganzer Bogen ohne Skript; enge Angaben werden danach nicht wieder angezeigt.
        $this->post(route('lead-intake-form.save', ['token' => $token]), ['values' => [
            $this->gwg('last_name') => 'Beispiel',
            $this->gwg('birth_date') => '1980-01-01',
            $this->gwg('risk_level') => 'high',
        ]])->assertRedirect(route('lead-intake-form.page', ['token' => $token]));
        $values = $intake->refresh()->fieldDocumentValues();
        $this->assertSame('Beispiel', $values->get($this->gwg('last_name')));
        $this->assertSame('1980-01-01', $values->get($this->gwg('birth_date')));
        $this->assertNull($values->get($this->gwg('risk_level')), 'Interne Felder bleiben unberührt.');
        $this->get(route('lead-intake-form.page', ['token' => $token]))->assertOk()
            ->assertDontSee('1980-01-01')->assertSee(__('web_inquiry.link.page.sensitive_answered', ['fields' => '']), false);
    }

    public function test_page_needs_the_signed_entry_in_the_same_session(): void {
        [, , $url, $token] = $this->linkFor();
        $closed = __('web_inquiry.link.closed.title');

        $this->get(route('lead-intake-form.page', ['token' => $token]))->assertNotFound()->assertSee($closed);
        $this->get(route('lead-intake-form.show', ['token' => $token]))->assertNotFound()->assertSee($closed);
        $this->get($url . 'x')->assertNotFound();
        $this->patchJson($this->autosaveUrl($token, $this->gwg('first_name')), ['version' => 1, 'value' => 'X'])->assertStatus(409);

        $this->get($url)->assertRedirect();
        $this->get(route('lead-intake-form.page', ['token' => $token]))->assertOk();
        $this->flushSession();
        $this->get(route('lead-intake-form.page', ['token' => $token]))->assertNotFound();
    }

    public function test_revoked_expired_and_completed_links_show_nothing(): void {
        [$lead, $intake, $url, $token] = $this->linkFor();
        $this->get($url);
        $link = LeadIntakeLink::query()->sole();
        $this->actingAs($this->admin)->post(route('leads.intakes.links.revoke', [$lead, $intake, $link]))->assertRedirect();
        $this->assertNotNull($link->refresh()->revoked_at);
        $this->get(route('lead-intake-form.page', ['token' => $token]))->assertNotFound()->assertDontSee('Erika');
        $this->get($url)->assertNotFound();

        [, , $url2, $token2] = $this->linkFor($lead, $intake);
        $this->get($url2);
        Carbon::setTestNow('2026-03-20 09:00:00');
        $this->get(route('lead-intake-form.page', ['token' => $token2]))->assertNotFound();
        $this->get($url2)->assertNotFound();
    }

    public function test_link_closes_when_the_lead_is_discarded(): void {
        [$lead, , $url, $token] = $this->linkFor();
        $this->get($url)->assertRedirect();
        $this->get(route('lead-intake-form.page', ['token' => $token]))->assertOk();

        app(LeadService::class)->transition($lead->refresh(), LeadStatus::Discarded, 'Kein Bedarf');

        $this->assertNotNull(LeadIntakeLink::query()->sole()->revoked_at);
        $this->assertNull(app(LeadIntakeLinkService::class)->resolve($token));
        $this->get(route('lead-intake-form.page', ['token' => $token]))->assertNotFound();
    }

    public function test_link_closes_for_a_finished_lead_even_without_revocation(): void {
        [$lead, , , $token] = $this->linkFor();
        $lead->refresh()->forceFill(['status' => LeadStatus::Discarded])->saveQuietly();

        $this->assertNull(LeadIntakeLink::query()->sole()->revoked_at);
        $this->assertNull(app(LeadIntakeLinkService::class)->resolve($token));
    }

    public function test_link_closes_when_sales_is_switched_off(): void {
        [, , , $token] = $this->linkFor();
        $this->assertNotNull(app(LeadIntakeLinkService::class)->resolve($token));

        LicenseFlagOverride::query()->create(['organization_id' => $this->organization->id, 'flag' => 'module.vertrieb', 'disabled_at' => now()]);
        app(FeatureFlagResolver::class)->flush();

        $this->assertNull(app(LeadIntakeLinkService::class)->resolve($token));
    }

    public function test_new_link_revokes_the_open_one(): void {
        [$lead, $intake] = $this->linkFor();
        $this->linkFor($lead, $intake);
        $this->assertSame(1, LeadIntakeLink::query()->whereNull('revoked_at')->count());
        $this->assertSame(2, LeadIntakeLink::query()->count());
    }

    public function test_id_copy_upload_is_limited_and_visible_only_with_the_identity_right(): void {
        [$lead, $intake, $url, $token] = $this->linkFor();
        $this->get($url);
        $docKey = $this->gwg(IntakeKeys::DOCUMENT_PREFIX . 'id_copy');

        $this->post(route('lead-intake-form.upload', ['token' => $token]), ['document' => $docKey, 'file' => UploadedFile::fake()->create('programm.exe', 10, 'application/octet-stream')])
            ->assertSessionHasErrors('file');
        $this->post(route('lead-intake-form.upload', ['token' => $token]), ['document' => $docKey, 'file' => UploadedFile::fake()->create('gross.pdf', 20000, 'application/pdf')])
            ->assertSessionHasErrors('file');
        $this->post(route('lead-intake-form.upload', ['token' => $token]), ['document' => $this->gwg('risk_level'), 'file' => UploadedFile::fake()->create('ausweis.pdf', 50, 'application/pdf')])
            ->assertSessionHasErrors('document');
        $this->assertSame(0, Attachment::query()->count());

        $this->post(route('lead-intake-form.upload', ['token' => $token]), ['document' => $docKey, 'file' => UploadedFile::fake()->create('ausweis-test.pdf', 50, 'application/pdf')])
            ->assertRedirect(route('lead-intake-form.page', ['token' => $token]));
        $attachment = Attachment::query()->sole();
        $this->assertSame(IntakeKeys::ATTACHMENT_META . $docKey, $attachment->meta_type);
        $this->assertTrue((bool) $intake->refresh()->fieldDocumentValues()->get($docKey));
        // Der Interessent sieht nur die Anzahl, nie die Datei.
        $this->get(route('lead-intake-form.page', ['token' => $token]))->assertOk()->assertDontSee('ausweis-test.pdf');

        $this->assertTrue($this->clerk->can(Permission::CustomerView->value));
        $this->assertFalse($this->clerk->can(Permission::LeadIntakeIdentity->value));
        $this->actingAs($this->clerk)->get(route('leads.intakes.show', [$lead, $intake]))->assertOk()->assertDontSee('ausweis-test.pdf');
        $this->actingAs($this->admin)->get(route('leads.intakes.show', [$lead, $intake]))->assertOk()->assertSee('ausweis-test.pdf');
    }

    public function test_without_gwg_there_is_no_id_copy(): void {
        $lead = $this->makeLead();
        app(IntakePackages::class)->setEnabled($this->organization->refresh(), []);
        $intake = $this->openIntake($lead, $this->admin);
        $this->assertSame([], app(ExternalIntakeForm::class)->keys($intake));
        $this->actingAs($this->admin)->post(route('leads.intakes.links.store', [$lead, $intake]), ['days' => 14])->assertSessionHas('error');
        $this->assertSame(0, LeadIntakeLink::query()->count());
    }

    public function test_complete_requires_the_released_mandatory_fields_and_notifies_without_content(): void {
        $responsible = $this->userWithRole('geschaeftsfuehrung');
        [$lead, $intake, $url, $token] = $this->linkFor($this->makeLead(['responsible_user_id' => $responsible->id]));
        $this->get($url);

        $this->post(route('lead-intake-form.complete', ['token' => $token]))->assertSessionHasErrors('values.' . $this->gwg('party_kind'));
        $this->assertNull(LeadIntakeLink::query()->sole()->completed_at);

        $released = [];
        foreach ($this->gwgValues() as $key => $value) {
            if (in_array(substr($key, strlen(GwgIntakeCheckPackage::KEY . IntakeKeys::SEPARATOR)), app(GwgIntakeCheckPackage::class)->externalFields(), true)) {
                $released[$key] = $value;
            }
        }
        $this->post(route('lead-intake-form.save', ['token' => $token]), ['values' => $released])->assertSessionHasNoErrors();
        $this->post(route('lead-intake-form.complete', ['token' => $token]))->assertOk()->assertSee(__('web_inquiry.link.done.title'));
        $this->assertNotNull(LeadIntakeLink::query()->sole()->completed_at);
        $this->get(route('lead-intake-form.page', ['token' => $token]))->assertNotFound();

        $notification = $responsible->notifications()->sole();
        $this->assertSame(NotificationEvent::LeadIntakeFormCompleted->value, $notification->data['event'] ?? null);
        $this->assertStringNotContainsString('Erika', (string) json_encode($notification->data));
        $this->assertStringNotContainsString('Musterstadt', (string) json_encode($notification->data));
    }

    public function test_links_need_rights_and_stay_in_the_organization(): void {
        $lead = $this->makeLead();
        $intake = $this->openIntake($lead, $this->admin);
        $member = $this->orgUser();
        $this->actingAs($member)->post(route('leads.intakes.links.store', [$lead, $intake]), ['days' => 14])->assertForbidden();

        $other = Organization::factory()->create();
        $foreignLead = Lead::query()->create(['organization_id' => $other->id, 'contact_name' => 'Fremd (Test)', 'source' => 'web', 'status' => 'new']);
        $this->actingAs($this->admin)->post(route('leads.intakes.links.store', [$foreignLead, $intake]), ['days' => 14])->assertNotFound();
        $this->assertSame(0, LeadIntakeLink::query()->withoutGlobalScopes()->count());

        // Der interne Speicher-Endpunkt nimmt keinen Link als Träger an.
        [, , , $token] = $this->linkFor($lead, $intake);
        $link = LeadIntakeLink::query()->sole();
        $status = $this->actingAs($this->admin)->patchJson(route('field-documents.autosave', ['type' => $link->getMorphClass(), 'document' => $link->sqid, 'field' => $this->gwg('first_name')]), ['version' => 0, 'value' => 'X'])->status();
        $this->assertContains($status, [403, 404]);
        $this->assertNotSame('X', $intake->refresh()->fieldDocumentValues()->get($this->gwg('first_name')));
    }

    public function test_subject_access_and_anonymisation_cover_the_links(): void {
        [$lead, $intake] = $this->linkFor();
        $rows = array_merge(...array_values((new LeadIntakeSection)->build($lead)['lists'] ?? []));
        $this->assertContains((string) __('web_inquiry.dsar.link'), array_column($rows, (string) __('lead_intake.dsar.column.topic')));

        app(LeadService::class)->anonymize($lead->refresh());
        $this->assertSame(0, LeadIntakeLink::query()->withoutGlobalScopes()->count());
    }

    /**
     * Akte (falls nötig) und Link über die Oberfläche anlegen.
     *
     * @return array{0: Lead, 1: LeadIntake, 2: string, 3: string}
     */
    private function linkFor(?Lead $lead = null, ?LeadIntake $intake = null): array {
        $lead ??= $this->makeLead();
        $intake ??= $this->openIntake($lead, $this->admin);
        $this->actingAs($this->admin)->post(route('leads.intakes.links.store', [$lead, $intake]), ['days' => 14, 'send_mail' => '1'])
            ->assertRedirect(route('leads.intakes.show', [$lead, $intake]))->assertSessionHas('intake_link_url');
        $url = (string) session('intake_link_url');
        $token = preg_match('#/aufnahmebogen/([A-Za-z0-9]{48})\?#', $url, $match) === 1 ? $match[1] : '';
        $this->assertSame(48, strlen($token));
        // Wie ein fremder Browser: ohne Anmeldung der Mitarbeitenden.
        auth()->guard('web')->logout();
        $this->flushSession();

        return [$lead, $intake, $url, $token];
    }

    private function gwg(string $field): string {
        return IntakeKeys::package(GwgIntakeCheckPackage::KEY, $field);
    }

    private function autosaveUrl(string $token, string $field): string {
        return route('lead-intake-form.autosave', ['token' => $token, 'field' => $field]);
    }
}
