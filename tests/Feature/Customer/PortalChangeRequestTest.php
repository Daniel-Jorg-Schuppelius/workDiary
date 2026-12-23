<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PortalChangeRequestTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Customer;

use App\Enums\Customer\{PortalChangeKind, PortalChangeRequestStatus};
use App\Enums\Notification\NotificationEvent;
use App\Enums\User\UserRole;
use App\Mail\PortalBankChangeNoticeMail;
use App\Models\Approval\Approval;
use App\Models\Audit\AuditLog;
use App\Models\Customer\{Customer, PortalChangeRequest};
use App\Models\Mail\SenderBankFingerprint;
use App\Models\Platform\{Organization, User};
use App\Models\Supplier\Supplier;
use App\Notifications\GenericEventNotification;
use App\Services\Approval\ApprovalInbox;
use App\Services\Customer\Cockpit\PortalChangeCockpitPanel;
use App\Services\Customer\PortalChanges\{PortalChangeFields, PortalChangeInboxSubject, PortalChangeReview, PortalChangeSubmission};
use App\Services\Customer\WorkQueue\PortalChangeWorkItemSource;
use App\Services\Mail\Trust\SenderBankFingerprints;
use App\Services\Privacy\SubjectData\PortalChangeRequestsSection;
use App\Services\Stammdaten\{ContactDetailsWriter, ContactPersons};
use App\Support\MorphMap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{Mail, Notification};
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\{WithOrganization, WithPortalVisibility};
use Tests\TestCase;

/**
 * Änderungsmeldungen aus dem Portal (Feature 218, MVP-2071): Meldung statt
 * Stammänderung, Bereichsfreigabe, Mandant und Kunde, Vier-Augen bei der
 * Bankverbindung, Abweichung des Stamms, Rückrufvermerk im Absenderabgleich,
 * Auskunft und Löschung.
 */
final class PortalChangeRequestTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;
    use WithPortalVisibility;

    private const string IBAN = 'DE89370400440532013000';

    private const string BIC = 'COBADEFFXXX';

    private Customer $customer;

    private User $portalUser;

    private User $accountant;

    private User $secondAccountant;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);

        $this->customer = Customer::factory()->create([
            'organization_id' => $this->organization->id,
            'name' => 'Muster Werkstatt GmbH',
            'email' => 'buero@muster-werkstatt.example.test',
        ]);
        app(ContactDetailsWriter::class)->writeInline($this->customer, [
            'address_street' => 'Alte Gasse 1',
            'address_zip' => '10115',
            'address_city' => 'Berlin',
            'country' => 'DE',
        ]);
        $this->allowPortal($this->customer, ['change_requests']);
        $this->portalUser = User::factory()->kunde((int) $this->customer->id, (int) $this->organization->id)
            ->create(['organization_id' => $this->organization->id, 'email' => 'inhaberin@muster-werkstatt.example.test']);
        $this->accountant = $this->userWithRole(UserRole::Buchhaltung->value, null, ['name' => 'Erika Prüfer']);
        $this->secondAccountant = $this->userWithRole(UserRole::Buchhaltung->value, null, ['name' => 'Otto Zweitblick']);
    }

    protected function tearDown(): void {
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        parent::tearDown();
    }

    /** @param array<string, mixed> $values */
    private function report(PortalChangeKind $kind, array $values): PortalChangeRequest {
        return app(PortalChangeSubmission::class)->submit($this->portalUser, $this->customer->fresh() ?? $this->customer, $kind, $values);
    }

    private function bankReport(): PortalChangeRequest {
        return $this->report(PortalChangeKind::BankAccount, [
            'bank_account_holder' => 'Muster Werkstatt GmbH',
            'bank_iban' => self::IBAN,
            'bank_bic' => self::BIC,
            'bank_name' => 'Beispielbank',
        ]);
    }

    private function addressReport(): PortalChangeRequest {
        return $this->report(PortalChangeKind::Address, [
            'address_street' => 'Neuer Weg 7',
            'address_zip' => '20095',
            'address_city' => 'Hamburg',
            'country' => 'DE',
        ]);
    }

    public function test_portal_page_requires_the_capability(): void {
        $this->allowPortal($this->customer, ['tickets']);

        // Die Bereichsfreigabe verbirgt fehlende Bereiche (404), statt sie zu verraten.
        $this->actingAs($this->portalUser, 'customer')->get(route('customer.changes.index'))->assertNotFound();
        $this->actingAs($this->portalUser, 'customer')->withRecentAuthentication()->post(route('customer.changes.store', 'address'), [
            'address_street' => 'Neuer Weg 7', 'address_zip' => '20095', 'address_city' => 'Hamburg', 'country' => 'DE',
        ])->assertNotFound();

        $this->assertSame(0, PortalChangeRequest::query()->withoutGlobalScopes()->count());
    }

    public function test_address_report_creates_a_case_and_leaves_the_master_untouched_until_adopted(): void {
        $this->actingAs($this->portalUser, 'customer')->get(route('customer.changes.index'))
            ->assertOk()->assertSee('Alte Gasse 1');

        $this->actingAs($this->portalUser, 'customer')->withRecentAuthentication()->post(route('customer.changes.store', 'address'), [
            'address_street' => 'Neuer Weg 7',
            'address_zip' => '20095',
            'address_city' => 'Hamburg',
            'country' => 'DE',
            'note' => 'Gilt ab Monatsbeginn.',
        ])->assertRedirect(route('customer.changes.index'));

        $request = PortalChangeRequest::query()->withoutGlobalScopes()->sole();
        $this->assertSame(PortalChangeRequestStatus::Submitted, $request->status);
        $this->assertSame('Alte Gasse 1', $request->previous_values['address_street']);
        $this->assertSame('Neuer Weg 7', $request->proposed_values['address_street']);
        $this->assertSame('Alte Gasse 1', $this->customer->fresh()?->postalAddress()['street'] ?? null);

        $this->actingAs($this->accountant, 'web')->post(route('customer-change-requests.decide', $request), ['decision' => 'approved'])
            ->assertRedirect(route('customer-change-requests.show', $request));

        $request->refresh();
        $this->assertSame(PortalChangeRequestStatus::Adopted, $request->status);
        $this->assertSame($this->accountant->id, $request->decided_user_id);
        $customer = $this->customer->refresh();
        $this->assertSame('Neuer Weg 7', $customer->address_street);
        $this->assertSame('Hamburg', $customer->addresses()->where('is_primary', true)->value('city'));
    }

    public function test_bank_change_needs_two_different_people(): void {
        $request = $this->bankReport();
        $this->assertSame('3000', $request->iban_last4);
        $this->assertSame(2, Approval::query()->where('approvable_id', $request->id)->where('approvable_type', MorphMap::alias(PortalChangeRequest::class))->count());

        $this->actingAs($this->accountant, 'web')->post(route('customer-change-requests.decide', $request), ['decision' => 'approved'])
            ->assertSessionHasNoErrors();
        $request->refresh();
        $this->assertSame(PortalChangeRequestStatus::Confirmed, $request->status);
        $this->assertSame($this->accountant->id, $request->confirmed_user_id);
        $this->assertNull($this->customer->fresh()?->bank_iban);

        // Die eigene Bestätigung zählt nie als zweite — weder auf der Prüfseite noch im Genehmigungs-Eingang.
        $this->actingAs($this->accountant, 'web')->post(route('customer-change-requests.decide', $request), ['decision' => 'approved'])
            ->assertSessionHasErrors('decision');
        $step = app(PortalChangeReview::class)->openStep($request);
        $this->assertNotNull($step);
        $this->assertFalse(app(PortalChangeReview::class)->canDecide($request, $this->accountant));
        $this->assertFalse(app(ApprovalInbox::class)->openStepsFor($this->accountant)->contains('id', $step->id));
        $this->assertTrue(app(ApprovalInbox::class)->openStepsFor($this->secondAccountant)->contains('id', $step->id));
        try {
            app(PortalChangeInboxSubject::class)->decide($step, $this->accountant, 'approved', null, null);
            $this->fail('Dieselbe Person darf die zweite Bestätigung nicht geben.');
        } catch (RuntimeException) {
        }
        $this->assertSame(PortalChangeRequestStatus::Confirmed, $request->fresh()?->status);
        $this->assertNull($this->customer->fresh()?->bank_iban);

        app(PortalChangeInboxSubject::class)->decide($step->fresh() ?? $step, $this->secondAccountant, 'approved', null, null);

        $request->refresh();
        $this->assertSame(PortalChangeRequestStatus::Adopted, $request->status);
        $this->assertSame($this->secondAccountant->id, $request->decided_user_id);
        $this->assertSame(self::IBAN, $this->customer->fresh()?->bank_iban);
    }

    public function test_bank_report_requires_fresh_login_and_valid_iban(): void {
        $payload = ['bank_account_holder' => 'Muster Werkstatt GmbH', 'bank_iban' => self::IBAN, 'bank_bic' => self::BIC];

        $this->actingAs($this->portalUser, 'customer')->post(route('customer.changes.store-bank'), $payload)
            ->assertRedirect(route('customer.password.confirm'));
        $this->assertSame(0, PortalChangeRequest::query()->withoutGlobalScopes()->count());

        $this->actingAs($this->portalUser, 'customer')->withRecentAuthentication()
            ->post(route('customer.changes.store-bank'), [...$payload, 'bank_iban' => 'DE00370400440532013001'])
            ->assertSessionHasErrors('bank_iban');
        $this->actingAs($this->portalUser, 'customer')->withRecentAuthentication()
            ->post(route('customer.changes.store-bank'), [...$payload, 'bank_bic' => 'XX'])
            ->assertSessionHasErrors('bank_bic');
        $this->assertSame(0, PortalChangeRequest::query()->withoutGlobalScopes()->count());

        $this->actingAs($this->portalUser, 'customer')->withRecentAuthentication()
            ->post(route('customer.changes.store-bank'), $payload)
            ->assertRedirect(route('customer.changes.index'));
        $this->assertSame(PortalChangeKind::BankAccount, PortalChangeRequest::query()->withoutGlobalScopes()->sole()->kind);
    }

    public function test_one_open_report_per_kind_and_unchanged_values_are_refused(): void {
        $this->actingAs($this->portalUser, 'customer')->withRecentAuthentication()->post(route('customer.changes.store', 'address'), [
            'address_street' => 'Alte Gasse 1', 'address_zip' => '10115', 'address_city' => 'Berlin', 'country' => 'DE',
        ])->assertSessionHasErrors('kind');

        $this->addressReport();
        $this->actingAs($this->portalUser, 'customer')->withRecentAuthentication()->post(route('customer.changes.store', 'address'), [
            'address_street' => 'Dritter Platz 3', 'address_zip' => '50667', 'address_city' => 'Köln', 'country' => 'DE',
        ])->assertSessionHasErrors('kind');

        $this->assertSame(1, PortalChangeRequest::query()->withoutGlobalScopes()->count());
    }

    public function test_portal_shows_only_own_reports_and_withdraws_only_own_open_ones(): void {
        $own = $this->bankReport();
        $other = Customer::factory()->create(['organization_id' => $this->organization->id]);
        $this->allowPortal($other, ['change_requests']);
        $otherUser = User::factory()->kunde((int) $other->id, (int) $this->organization->id)->create(['organization_id' => $this->organization->id]);
        $foreign = PortalChangeRequest::factory()->forCustomer($other)->create(['iban_last4' => '7777', 'kind' => PortalChangeKind::BankAccount]);

        $this->actingAs($this->portalUser, 'customer')->get(route('customer.changes.index'))
            ->assertOk()->assertSee('•••• 3000')->assertDontSee('7777')->assertDontSee(self::IBAN);

        $this->actingAs($this->portalUser, 'customer')->post(route('customer.changes.withdraw', $foreign))->assertNotFound();
        $this->assertSame(PortalChangeRequestStatus::Submitted, $foreign->fresh()?->status);
        $this->actingAs($otherUser, 'customer')->post(route('customer.changes.withdraw', $own))->assertNotFound();

        $this->actingAs($this->portalUser, 'customer')->post(route('customer.changes.withdraw', $own))
            ->assertRedirect(route('customer.changes.index'));
        $own->refresh();
        $this->assertSame(PortalChangeRequestStatus::Withdrawn, $own->status);
        $this->assertNotNull($own->closed_at);
        $this->assertTrue(app(ApprovalInbox::class)->openStepsFor($this->accountant)->where('approvable_id', $own->id)->isEmpty());
    }

    public function test_rejection_reason_reaches_the_portal(): void {
        $request = $this->addressReport();

        $this->actingAs($this->accountant, 'web')->post(route('customer-change-requests.decide', $request), ['decision' => 'rejected'])
            ->assertSessionHasErrors('reason');
        $this->actingAs($this->accountant, 'web')->post(route('customer-change-requests.decide', $request), [
            'decision' => 'rejected',
            'reason' => 'Bitte senden Sie die neue Anschrift mit Firmenstempel.',
        ])->assertSessionHasNoErrors();

        $this->assertSame(PortalChangeRequestStatus::Rejected, $request->fresh()?->status);
        $this->assertSame('Alte Gasse 1', $this->customer->fresh()?->address_street);
        $this->actingAs($this->portalUser, 'customer')->get(route('customer.changes.index'))
            ->assertOk()->assertSee('Bitte senden Sie die neue Anschrift mit Firmenstempel.');
    }

    public function test_internal_pages_need_the_right_and_the_own_organization(): void {
        $request = $this->addressReport();
        $plain = $this->orgUser();

        $this->actingAs($plain, 'web')->get(route('customer-change-requests.index'))->assertForbidden();
        $this->actingAs($plain, 'web')->get(route('customer-change-requests.show', $request))->assertForbidden();
        $this->actingAs($plain, 'web')->post(route('customer-change-requests.decide', $request), ['decision' => 'approved'])->assertForbidden();
        $this->assertSame(PortalChangeRequestStatus::Submitted, $request->fresh()?->status);

        $this->actingAs($this->accountant, 'web')->get(route('customer-change-requests.index'))
            ->assertOk()->assertSee('Muster Werkstatt GmbH');
        $this->actingAs($this->accountant, 'web')->get(route('customer-change-requests.show', $request))
            ->assertOk()->assertSee('Neuer Weg 7');

        $foreignOrg = Organization::factory()->create();
        $foreignAccountant = $this->userWithRole(UserRole::Buchhaltung->value, $foreignOrg);
        app()->instance('currentOrganization', $foreignOrg);
        $this->actingAs($foreignAccountant, 'web')->get(route('customer-change-requests.show', $request))->assertNotFound();
        $this->actingAs($foreignAccountant, 'web')->post(route('customer-change-requests.decide', $request), ['decision' => 'approved'])->assertNotFound();
        $this->assertSame(PortalChangeRequestStatus::Submitted, $request->refresh()->status);
    }

    public function test_changed_master_requires_explicit_acknowledgement(): void {
        $request = $this->addressReport();
        app(ContactDetailsWriter::class)->writeInline($this->customer->fresh() ?? $this->customer, ['address_street' => 'Zwischenstand 5']);

        $this->actingAs($this->accountant, 'web')->get(route('customer-change-requests.show', $request))
            ->assertOk()->assertSee('Zwischenstand 5');
        $this->actingAs($this->accountant, 'web')->post(route('customer-change-requests.decide', $request), ['decision' => 'approved'])
            ->assertSessionHasErrors('decision');
        $this->assertSame('Zwischenstand 5', $this->customer->fresh()?->address_street);

        $step = app(PortalChangeReview::class)->openStep($request);
        $this->assertNotNull($step);
        $this->expectExceptionObject(new RuntimeException((string) __('portal_changes.review.drift_requires_ack')));
        try {
            app(PortalChangeInboxSubject::class)->decide($step, $this->accountant, 'approved', null, null);
        } finally {
            $this->actingAs($this->accountant, 'web')->post(route('customer-change-requests.decide', $request), ['decision' => 'approved', 'acknowledge_drift' => '1'])
                ->assertSessionHasNoErrors();
            $request->refresh();
            $this->assertSame(PortalChangeRequestStatus::Adopted, $request->status);
            $this->assertTrue($request->is_drift_acknowledged);
            $this->assertSame('Neuer Weg 7', $this->customer->fresh()?->address_street);
        }
    }

    public function test_phone_verification_trusts_the_iban_for_customer_addresses_only_after_adoption(): void {
        $this->customer->forceFill(['contact_persons' => [
            ['first_name' => 'Petra', 'last_name' => 'Gemeinsam', 'email' => 'petra@gemeinsam.example.test'],
        ]])->save();
        // Dieselbe Adresse führt auch ein Lieferant: dort darf der Vermerk keinen Zahlungsweg freischalten.
        Supplier::factory()->create(['organization_id' => $this->organization->id, 'email' => 'petra@gemeinsam.example.test']);
        $fingerprint = SenderBankFingerprints::fingerprint(self::IBAN);

        $withdrawn = $this->bankReport();
        $this->actingAs($this->accountant, 'web')->post(route('customer-change-requests.verify-phone', $withdrawn))->assertSessionHasNoErrors();
        $this->assertNotNull($withdrawn->fresh()?->phone_verified_at);
        app(PortalChangeSubmission::class)->withdraw($withdrawn, $this->portalUser);
        $this->assertSame(0, SenderBankFingerprint::query()->withoutGlobalScopes()->where('fingerprint', $fingerprint)->count());

        $request = $this->bankReport();
        $this->actingAs($this->accountant, 'web')->post(route('customer-change-requests.verify-phone', $request))->assertSessionHasNoErrors();
        $this->actingAs($this->accountant, 'web')->post(route('customer-change-requests.decide', $request), ['decision' => 'approved'])->assertSessionHasNoErrors();
        $this->assertSame(0, SenderBankFingerprint::query()->withoutGlobalScopes()->where('fingerprint', $fingerprint)->count());
        $this->actingAs($this->secondAccountant, 'web')->post(route('customer-change-requests.decide', $request), ['decision' => 'approved'])->assertSessionHasNoErrors();
        $request->refresh();
        $this->assertSame(PortalChangeRequestStatus::Adopted, $request->status);
        $this->assertSame($this->accountant->id, $request->phone_verified_user_id);

        $trust = app(SenderBankFingerprints::class);
        $known = static fn (string $email): bool => $trust->forSender((int) $request->organization_id, $email)
            ->contains(static fn (SenderBankFingerprint $row): bool => $row->fingerprint === $fingerprint && $row->verified_at !== null && (int) $row->verified_user_id === $request->phone_verified_user_id);
        $this->assertTrue($known('buero@muster-werkstatt.example.test'));
        $this->assertTrue($known('inhaberin@muster-werkstatt.example.test'));
        $this->assertFalse($known('petra@gemeinsam.example.test'));
    }

    private function adoptBank(PortalChangeRequest $request): void {
        $this->actingAs($this->accountant, 'web')->post(route('customer-change-requests.decide', $request), ['decision' => 'approved'])->assertSessionHasNoErrors();
        $step = app(PortalChangeReview::class)->openStep($request);
        $this->assertNotNull($step);
        app(PortalChangeInboxSubject::class)->decide($step, $this->secondAccountant, 'approved', null, null);
        $this->assertSame(PortalChangeRequestStatus::Adopted, $request->fresh()?->status);
    }

    public function test_adopted_bank_change_notifies_the_address_on_file(): void {
        Mail::fake();
        $this->organization->forceFill(['name' => 'Kanzlei Beispiel'])->save();
        $request = $this->bankReport();

        $this->actingAs($this->accountant, 'web')->post(route('customer-change-requests.decide', $request), ['decision' => 'approved'])->assertSessionHasNoErrors();
        Mail::assertNothingQueued();

        $step = app(PortalChangeReview::class)->openStep($request);
        $this->assertNotNull($step);
        app(PortalChangeInboxSubject::class)->decide($step, $this->secondAccountant, 'approved', null, null);

        Mail::assertQueuedCount(1);
        Mail::assertQueued(PortalBankChangeNoticeMail::class, function (PortalBankChangeNoticeMail $mail): bool {
            $html = $mail->render();

            return $mail->hasTo('buero@muster-werkstatt.example.test')
                && $mail->ibanLast4 === '3000'
                && $mail->organizationName === 'Kanzlei Beispiel'
                && str_contains($html, '3000')
                && ! str_contains($html, self::IBAN);
        });
        $this->assertSame(1, AuditLog::query()->where('event', 'portal.changes.bank_notice_sent')->where('auditable_id', $request->id)->count());
    }

    public function test_only_an_adopted_bank_change_sends_the_notice(): void {
        Mail::fake();
        $address = $this->addressReport();
        $this->actingAs($this->accountant, 'web')->post(route('customer-change-requests.decide', $address), ['decision' => 'approved'])->assertSessionHasNoErrors();
        $this->assertSame(PortalChangeRequestStatus::Adopted, $address->fresh()?->status);

        $bank = $this->bankReport();
        $this->actingAs($this->accountant, 'web')->post(route('customer-change-requests.decide', $bank), ['decision' => 'rejected', 'reason' => 'Bitte rufen Sie uns an.'])->assertSessionHasNoErrors();
        $this->assertSame(PortalChangeRequestStatus::Rejected, $bank->fresh()?->status);

        Mail::assertNothingQueued();
    }

    public function test_bank_notice_also_reaches_the_address_the_portal_replaced(): void {
        Mail::fake();
        $contact = $this->report(PortalChangeKind::Contact, ['email' => 'zahlung@fremd.example.test', 'phone' => '030 5555555']);
        $this->actingAs($this->accountant, 'web')->post(route('customer-change-requests.decide', $contact), ['decision' => 'approved'])->assertSessionHasNoErrors();
        $this->assertSame('zahlung@fremd.example.test', $this->customer->fresh()?->email);

        // Länger warten, als der Hinweis auf eine frische Kontaktänderung reicht.
        Carbon::setTestNow(Carbon::now()->addDays(PortalChangeReview::RECENT_CONTACT_DAYS + 10));
        try {
            $this->adoptBank($this->bankReport());
        } finally {
            Carbon::setTestNow();
        }

        Mail::assertQueuedCount(2);
        Mail::assertQueued(PortalBankChangeNoticeMail::class, fn (PortalBankChangeNoticeMail $mail): bool => $mail->hasTo('buero@muster-werkstatt.example.test'));
        Mail::assertQueued(PortalBankChangeNoticeMail::class, fn (PortalBankChangeNoticeMail $mail): bool => $mail->hasTo('zahlung@fremd.example.test'));
    }

    public function test_an_address_changed_internally_ends_the_portal_chain(): void {
        Mail::fake();
        $contact = $this->report(PortalChangeKind::Contact, ['email' => 'zahlung@fremd.example.test', 'phone' => '030 5555555']);
        $this->actingAs($this->accountant, 'web')->post(route('customer-change-requests.decide', $contact), ['decision' => 'approved'])->assertSessionHasNoErrors();
        // Danach trägt die Kanzlei selbst eine neue Adresse ein: die frühere aus dem Portal zählt nicht mehr.
        $this->customer->forceFill(['email' => 'rechnung@muster-werkstatt.example.test'])->save();

        $this->adoptBank($this->bankReport());

        Mail::assertQueuedCount(1);
        Mail::assertQueued(PortalBankChangeNoticeMail::class, fn (PortalBankChangeNoticeMail $mail): bool => $mail->hasTo('rechnung@muster-werkstatt.example.test'));
    }

    public function test_callback_never_offers_numbers_that_came_through_the_portal(): void {
        $this->customer->forceFill([
            'phone' => '030 1111111',
            'contact_persons' => [['first_name' => 'Paul', 'last_name' => 'Altbekannt', 'phone' => '040 2222222']],
        ])->save();
        $contact = $this->report(PortalChangeKind::Contact, ['email' => 'buero@muster-werkstatt.example.test', 'phone' => '+49 170 6666666']);
        $this->actingAs($this->accountant, 'web')->post(route('customer-change-requests.decide', $contact), ['decision' => 'approved'])->assertSessionHasNoErrors();
        $this->assertSame('+49 170 6666666', $this->customer->fresh()?->phone);

        // Länger warten, als der Hinweis auf eine frische Kontaktänderung reicht.
        Carbon::setTestNow(Carbon::now()->addDays(PortalChangeReview::RECENT_CONTACT_DAYS + 1));
        try {
            $bank = $this->bankReport();
            $callback = app(PortalChangeReview::class)->callbackPhones($this->customer->fresh() ?? $this->customer);
            $this->assertSame(['040 2222222'], array_column($callback['phones'], 'number'));
            $this->assertSame(1, $callback['withheld']);
            // Gleiche Nummer in anderer Schreibweise bleibt zurückgehalten.
            $this->customer->forceFill(['mobile' => '0170 6666666'])->save();
            $this->assertSame(2, app(PortalChangeReview::class)->callbackPhones($this->customer->fresh() ?? $this->customer)['withheld']);

            $this->actingAs($this->accountant, 'web')->get(route('customer-change-requests.show', $bank))->assertOk()
                ->assertSee('tel:040 2222222', false)
                ->assertDontSee('tel:+49 170 6666666', false)
                ->assertSee(__('portal_changes.review.phones_withheld', ['count' => 2]));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_recent_contact_warning_counts_from_the_report_not_from_the_review(): void {
        $contact = $this->report(PortalChangeKind::Contact, ['email' => 'buero@muster-werkstatt.example.test', 'phone' => '0341 987654']);
        $this->actingAs($this->accountant, 'web')->post(route('customer-change-requests.decide', $contact), ['decision' => 'approved'])->assertSessionHasNoErrors();
        Carbon::setTestNow(Carbon::now()->addDays(10));
        try {
            $bank = $this->bankReport();
            Carbon::setTestNow(Carbon::now()->addDays(40));
            $this->assertSame($contact->id, app(PortalChangeReview::class)->recentContactAdoption($bank)?->id);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_contact_reports_need_a_fresh_login(): void {
        $this->actingAs($this->portalUser, 'customer')->post(route('customer.changes.store', 'contact'), [
            'email' => 'buero@muster-werkstatt.example.test',
            'phone' => '+49 170 6666666',
        ])->assertRedirect(route('customer.password.confirm'));
        $this->assertSame(0, PortalChangeRequest::query()->withoutGlobalScopes()->count());
    }

    public function test_review_warns_when_a_person_with_areas_gets_a_new_mail_address(): void {
        // Gespeichert wie aus dem Formular: normalisiert, mit zusammengesetztem Namen.
        $this->customer->forceFill(['contact_persons' => ContactPersons::normalizeAll([
            ['first_name' => 'Erika', 'last_name' => 'Muster', 'email' => 'erika@muster-werkstatt.example.test', 'areas' => ['invoices']],
            ['first_name' => 'Tom', 'last_name' => 'Lager', 'email' => 'tom@muster-werkstatt.example.test'],
        ])])->save();
        $request = $this->report(PortalChangeKind::ContactPersons, [
            'contact_last_name' => 'Muster',
            'contact_persons' => [
                ['first_name' => 'Erika', 'last_name' => 'Muster', 'email' => 'erika@fremd.example.test'],
                ['first_name' => 'Tom', 'last_name' => 'Lager', 'email' => 'tom@neu.example.test'],
            ],
        ]);

        $changes = app(PortalChangeFields::class)->areaRecipientChanges($this->customer->fresh() ?? $this->customer, $request->proposed_values);
        $this->assertSame([['name' => 'Erika Muster', 'email' => 'erika@fremd.example.test', 'areas' => ['invoices']]], $changes);
        $this->actingAs($this->accountant, 'web')->get(route('customer-change-requests.show', $request))->assertOk()
            ->assertSee('erika@fremd.example.test')
            ->assertSee(__('portal_changes.review.area_recipients', ['areas' => 'invoices', 'name' => 'Erika Muster', 'email' => 'erika@fremd.example.test']));

        $same = app(PortalChangeFields::class)->areaRecipientChanges($this->customer->fresh() ?? $this->customer, ['contact_persons' => [
            ['first_name' => 'Erika', 'last_name' => 'Muster', 'email' => 'erika@muster-werkstatt.example.test', 'phone' => '030 5'],
        ]]);
        $this->assertSame([], $same, 'Gleiche Adresse: kein Hinweis.');
    }

    public function test_phone_verification_needs_the_right_and_an_open_bank_report(): void {
        $address = $this->addressReport();
        $this->actingAs($this->accountant, 'web')->post(route('customer-change-requests.verify-phone', $address))->assertSessionHasErrors('decision');
        $this->assertNull($address->fresh()?->phone_verified_at);

        $bank = $this->bankReport();
        $this->actingAs($this->orgUser(), 'web')->post(route('customer-change-requests.verify-phone', $bank))->assertForbidden();
        $this->assertNull($bank->fresh()?->phone_verified_at);
    }

    public function test_notification_names_kind_and_customer_but_never_the_iban(): void {
        Notification::fake();

        $this->bankReport();

        Notification::assertSentTo($this->accountant, GenericEventNotification::class, function (GenericEventNotification $notification): bool {
            $flat = json_encode($notification->payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

            return $notification->event === NotificationEvent::CustomerPortalChangeSubmitted
                && str_contains($flat, 'Muster Werkstatt GmbH')
                && ! str_contains($flat, '3000')
                && ! str_contains($flat, '0532013000');
        });
        Notification::assertNotSentTo($this->portalUser, GenericEventNotification::class);
    }

    public function test_work_queue_and_cockpit_list_open_reports_for_deciders_only(): void {
        $request = $this->bankReport();
        $source = app(PortalChangeWorkItemSource::class);

        $this->assertTrue($source->available($this->accountant));
        $this->assertFalse($source->available($this->orgUser()));
        $this->assertCount(1, collect($source->items($this->accountant, $this->organization)));
        $html = (string) app(PortalChangeCockpitPanel::class)->render($this->customer, $this->accountant)?->render();
        $this->assertStringContainsString('•••• 3000', $html);
        $this->assertStringNotContainsString(self::IBAN, $html);
        $this->assertNull(app(PortalChangeCockpitPanel::class)->render($this->customer, $this->orgUser()));

        app(PortalChangeReview::class)->decide(app(PortalChangeReview::class)->openStep($request) ?? throw new RuntimeException, $this->accountant, 'approved', null);
        $this->assertCount(0, collect($source->items($this->accountant, $this->organization)));
        $this->assertCount(1, collect($source->items($this->secondAccountant, $this->organization)));
    }

    public function test_contact_persons_are_adopted_as_reported(): void {
        $this->actingAs($this->portalUser, 'customer')->withRecentAuthentication()->post(route('customer.changes.store', 'contact_persons'), [
            'contact_salutation' => 'mrs',
            'contact_last_name' => 'Beispiel',
        ])->assertSessionHasErrors('contact_salutation');

        $this->actingAs($this->portalUser, 'customer')->withRecentAuthentication()->post(route('customer.changes.store', 'contact_persons'), [
            'contact_salutation' => 'ms',
            'contact_first_name' => 'Ina',
            'contact_last_name' => 'Beispiel',
            'contact_persons' => [
                ['first_name' => 'Jonas', 'last_name' => 'Probe', 'email' => 'jonas.probe@example.test', 'phone' => '030 123456'],
                ['first_name' => '', 'last_name' => '', 'email' => ''],
            ],
        ])->assertSessionHasNoErrors();
        $request = PortalChangeRequest::query()->withoutGlobalScopes()->sole();
        $this->assertCount(1, $request->proposed_values['contact_persons']);

        $this->actingAs($this->accountant, 'web')->post(route('customer-change-requests.decide', $request), ['decision' => 'approved'])
            ->assertSessionHasNoErrors();

        $customer = $this->customer->fresh();
        $this->assertSame('Beispiel', $customer?->contact_last_name);
        $this->assertSame('jonas.probe@example.test', $customer?->contact_persons[0]['email'] ?? null);
    }

    public function test_shipping_address_and_contact_details_are_adopted(): void {
        $shipping = $this->report(PortalChangeKind::ShippingAddress, [
            'shipping_street' => 'Lagerstraße 9',
            'shipping_zip' => '04109',
            'shipping_city' => 'Leipzig',
            'shipping_country' => 'de',
        ]);
        $contact = $this->report(PortalChangeKind::Contact, [
            'email' => 'neu@muster-werkstatt.example.test',
            'phone' => '0341 987654',
        ]);
        $this->assertSame('DE', $shipping->proposed_values['shipping_country']);

        foreach ([$shipping, $contact] as $request) {
            $this->actingAs($this->accountant, 'web')->post(route('customer-change-requests.decide', $request), ['decision' => 'approved'])
                ->assertSessionHasNoErrors();
            $this->assertSame(PortalChangeRequestStatus::Adopted, $request->fresh()?->status);
        }

        $customer = $this->customer->refresh();
        $this->assertSame('Lagerstraße 9', $customer->shippingAddressFields()['shipping_street']);
        $this->assertSame('Alte Gasse 1', $customer->address_street);
        $this->assertSame('neu@muster-werkstatt.example.test', $customer->email);
        $this->assertSame('0341 987654', $customer->phone);
    }

    public function test_internal_list_shows_open_reports_always_and_closed_ones_only_in_the_period(): void {
        $old = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Altfall Offen KG']);
        $closed = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Altfall Erledigt KG']);
        $recent = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Neufall Erledigt KG']);
        PortalChangeRequest::factory()->forCustomer($old)->create(['created_at' => now()->subYears(2)]);
        PortalChangeRequest::factory()->forCustomer($closed)->create([
            'status' => PortalChangeRequestStatus::Withdrawn, 'created_at' => now()->subYears(2), 'closed_at' => now()->subYears(2),
        ]);
        PortalChangeRequest::factory()->forCustomer($recent)->create([
            'status' => PortalChangeRequestStatus::Rejected, 'decision_reason' => 'Unvollständig', 'closed_at' => now(),
        ]);

        $this->actingAs($this->accountant, 'web')->get(route('customer-change-requests.index'))
            ->assertOk()
            ->assertSee('Altfall Offen KG')
            ->assertSee('Neufall Erledigt KG')
            ->assertDontSee('Altfall Erledigt KG');
        $this->actingAs($this->accountant, 'web')->get(route('customer-change-requests.index', ['show' => 'open']))
            ->assertOk()
            ->assertSee('Altfall Offen KG')
            ->assertDontSee('Neufall Erledigt KG');
    }

    public function test_subject_access_lists_reports_and_decisions(): void {
        $request = $this->bankReport();
        app(PortalChangeReview::class)->decide(app(PortalChangeReview::class)->openStep($request) ?? throw new RuntimeException, $this->accountant, 'approved', null);

        $customerFamily = $this->privacyFamily($this->customer);
        $this->assertSame(1, $customerFamily['count']);
        $this->assertStringContainsString('DE89', (string) $customerFamily['rows'][0][3]);

        $this->assertSame(1, $this->privacyFamily($this->portalUser)['count']);

        $decisions = $this->privacyFamily($this->accountant);
        $this->assertSame('portal_change_decisions', $decisions['table']);
        $this->assertSame(1, $decisions['count']);
        $this->assertSame('Muster Werkstatt GmbH (' . __('entity-types.Customer') . ')', $decisions['rows'][0][1]);
        $this->assertStringNotContainsString('DE89', (string) json_encode($decisions));

        $this->assertSame(0, $this->privacyFamily($this->secondAccountant)['count']);
    }

    public function test_portal_person_gets_the_previous_iban_only_masked(): void {
        app(ContactDetailsWriter::class)->writeInline($this->customer, [
            'bank_account_holder' => 'Muster Werkstatt GmbH',
            'bank_iban' => 'DE02120300000000202051',
            'bank_bic' => 'BYLADEM1001',
        ]);
        $this->bankReport();

        $person = (string) $this->privacyFamily($this->portalUser)['rows'][0][3];
        $this->assertStringNotContainsString('DE02 1203', $person);
        $this->assertStringContainsString('2051', $person);
        $this->assertStringContainsString('DE89 3704 0044 0532 0130 00', $person);

        $this->assertStringContainsString('DE02 1203 0000 0000 2020 51', (string) $this->privacyFamily($this->customer)['rows'][0][3]);
    }

    /** @return array{table: string, count: int, rows: list<list<string|null>>} */
    private function privacyFamily(Customer|User $subject): array {
        $families = (new PortalChangeRequestsSection)->build($subject)['families'];
        $this->assertCount(1, $families);

        return ['table' => $families[0]['table'], 'count' => $families[0]['count'], 'rows' => $families[0]['rows']];
    }

    public function test_deleting_the_customer_removes_reports_and_their_approvals(): void {
        $request = $this->bankReport();
        $alias = MorphMap::alias(PortalChangeRequest::class);
        $this->assertSame(2, Approval::query()->withoutGlobalScopes()->where('approvable_type', $alias)->where('approvable_id', $request->id)->count());

        $this->customer->delete();

        $this->assertSame(0, PortalChangeRequest::query()->withoutGlobalScopes()->count());
        $this->assertSame(0, Approval::query()->withoutGlobalScopes()->where('approvable_type', $alias)->count());
    }
}
