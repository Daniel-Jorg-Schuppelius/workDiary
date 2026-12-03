<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : LocalTimeDisplayTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Enums\Calendar\AppointmentRequestStatus;
use App\Enums\Claims\{ClaimSource, ClaimStatus};
use App\Enums\Notification\NotificationEvent;
use App\Enums\Rental\RentalRequestStatus;
use App\Mail\{AppointmentDecisionMail, RentalRequestDecisionMail};
use App\Models\Calendar\AppointmentRequest;
use App\Models\Claims\ClaimCase;
use App\Models\Customer\Customer;
use App\Models\Notification\NotificationRule;
use App\Models\Platform\User;
use App\Models\Rental\RentalRequest;
use App\Models\ServiceTicket\Change;
use App\Notifications\GenericEventNotification;
use App\Services\Claims\ClaimCaseService;
use App\Services\Notification\NotificationDispatcher;
use App\Services\Notification\Sms\SmsText;
use App\Support\Tz;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Uhrzeiten für Menschen stehen in Ortszeit, in Nachrichten in der Zeit des Empfängers (MVP-1958). Sommer: 22:30 Uhr UTC
 * am 10.07.2027 ist in Berlin 00:30 Uhr am 11.07.; Winter: 23:30 Uhr UTC am 31.12.2027 ist 00:30 Uhr am 01.01.2028.
 */
final class LocalTimeDisplayTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string SUMMER = '2027-07-10 22:30:00';

    private const string WINTER = '2027-12-31 23:30:00';

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        $this->travelTo('2027-07-01 10:00:00');
        $this->setUpOrganization(['timezone' => 'Europe/Berlin']);
        $this->admin = $this->orgAdmin();
    }

    protected function tearDown(): void {
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        parent::tearDown();
    }

    /** Die Warteschlange hat keinen angemeldeten Nutzer; es zählt die Zone des Empfängers, sonst die seiner Organisation. */
    public function test_messages_use_the_zone_of_the_recipient(): void {
        $payload = [
            'title' => 'x', 'title_key' => 'Reklamation überfällig: :number', 'title_params' => ['number' => self::iso(self::SUMMER)],
            'message' => 'x', 'message_key' => 'Frist :due überschritten — bitte Fall :title weiterbearbeiten.', 'message_params' => ['due' => self::iso(self::WINTER), 'title' => 'Mangel'],
        ];
        $berlin = User::factory()->create(['organization_id' => $this->organization->id]);
        $newYork = User::factory()->create(['organization_id' => $this->organization->id]);
        $newYork->setPreference('timezone', 'America/New_York');
        $mail = static fn (User $to): string => (new GenericEventNotification(NotificationEvent::ClaimEscalation, $payload, ['mail']))->toMail($to)->render()->toHtml();

        // Auslöser in einer dritten Zone: Er darf nichts ändern.
        Tz::within('Asia/Tokyo', function () use ($mail, $berlin, $newYork, $payload): void {
            $this->assertStringContainsString('00:30', $mail($berlin));
            $this->assertStringContainsString('01.01.2028', $mail($berlin));
            $this->assertStringContainsString('18:30', $mail($newYork));
            $this->assertStringContainsString('31.12.2027', $mail($newYork));

            $sms = static fn (User $to): string => SmsText::forEvent(NotificationEvent::ClaimEscalation, $payload, 500, Tz::ofUser($to));
            $this->assertStringContainsString('00:30', $sms($berlin));
            $this->assertStringContainsString('18:30', $sms($newYork));
        });
    }

    /** Die Ruhezeit gilt ohne eigene Zeitzone in der Zeit der Organisation, nicht in UTC. */
    public function test_quiet_hours_run_in_the_zone_of_the_organization(): void {
        NotificationRule::factory()->forEvent(NotificationEvent::ClaimEscalation)->create(['organization_id' => $this->organization->id, 'notify_affected' => true, 'channels' => ['inApp', 'mail']]);
        $user = User::factory()->create(['organization_id' => $this->organization->id]);
        $user->setPreference('notifications', ['mail_enabled' => true, 'quiet_from' => '00:00', 'quiet_to' => '01:00']);

        foreach ([self::SUMMER, self::WINTER] as $at) {
            $this->travelTo($at);
            Notification::fake();
            app(NotificationDispatcher::class)->notify(NotificationEvent::ClaimEscalation, $this->claim(['reported_at' => $at]), $user->refresh(), ['title' => 'Probe']);
            Notification::assertSentTo($user, GenericEventNotification::class, fn (GenericEventNotification $n): bool => $n->channels === ['database']);
        }
    }

    /** Die Eskalation trägt den Zeitpunkt und keinen fertigen Text; jeder liest seine Zeit. */
    public function test_the_claim_escalation_names_the_local_deadline(): void {
        Notification::fake();
        $responsible = User::factory()->create(['organization_id' => $this->organization->id]);
        $this->travelTo('2028-01-02 10:00:00');
        $this->claim(['due_at' => self::WINTER, 'responsible_user_id' => $responsible->id]);

        $this->assertSame(1, app(ClaimCaseService::class)->escalateOverdue($this->organization));
        Notification::assertSentTo($responsible, GenericEventNotification::class, function (GenericEventNotification $n): bool {
            return str_contains($n->message('Europe/Berlin'), '01.01.2028') && str_contains($n->message('Europe/Berlin'), '00:30')
                && str_contains($n->message('America/New_York'), '18:30') && ! str_contains((string) $n->payload['message'], '23:30');
        });
    }

    /** Das Änderungsfenster wird in Ortszeit eingegeben, in UTC gespeichert und in Ortszeit gezeigt. */
    public function test_the_change_window_keeps_the_entered_time(): void {
        foreach (['2027-07-11T00:30' => [self::SUMMER, '11.07.2027'], '2028-01-01T00:30' => [self::WINTER, '01.01.2028']] as $input => [$stored, $day]) {
            $this->actingAs($this->admin)->post(route('servicedesk.changes.store'), [
                'title' => 'Wartung ' . $input, 'change_type' => 'normal', 'rollback_plan' => 'Zurückspielen', 'window_from' => $input, 'window_to' => $input,
            ])->assertSessionHasNoErrors();
            $change = Change::query()->where('title', 'Wartung ' . $input)->firstOrFail();
            $this->assertSame($stored, $change->window_from?->format('Y-m-d H:i:s'));
            $this->get(route('servicedesk.changes.show', $change))->assertOk()->assertSee($day)->assertSee('00:30')->assertDontSee('22:30')->assertDontSee('23:30');
        }
    }

    /** Der Kunde liest in der Mail die Zeit der Organisation — auch wenn der Bearbeiter in einer anderen Zone arbeitet. */
    public function test_customer_mails_use_the_zone_of_the_organization(): void {
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id]);
        $appointment = AppointmentRequest::query()->create([
            'organization_id' => $this->organization->id, 'source' => AppointmentRequest::SOURCE_CALENDLY, 'source_uri' => 'https://example.test/termin', 'status' => AppointmentRequestStatus::Confirmed,
            'invitee_name' => 'Erika Muster', 'service_label' => 'Beratung', 'start_at' => self::SUMMER, 'end_at' => '2027-07-10 23:00:00',
        ]);
        $rental = RentalRequest::query()->create(['organization_id' => $this->organization->id, 'customer_id' => $customer->id, 'status' => RentalRequestStatus::Accepted, 'starts_at' => self::SUMMER, 'ends_at' => self::WINTER]);
        $this->admin->setPreference('timezone', 'America/New_York');
        $this->actingAs($this->admin);

        $mail = new AppointmentDecisionMail($appointment->fresh() ?? $appointment);
        $this->assertStringContainsString('11.07.2027 00:30', (string) $mail->envelope()->subject);
        $this->assertStringContainsString('11.07.2027 00:30', $mail->render());

        $html = (new RentalRequestDecisionMail($rental->fresh() ?? $rental))->render();
        $this->assertStringContainsString('11.07.2027 00:30', $html);
        $this->assertStringContainsString('01.01.2028 00:30', $html);
    }

    private static function iso(string $at): string {
        return CarbonImmutable::parse($at, 'UTC')->toIso8601String();
    }

    /** @param array<string, mixed> $attributes */
    private function claim(array $attributes): ClaimCase {
        return ClaimCase::create($attributes + [
            'organization_id' => $this->organization->id, 'number' => 'RK-' . fake()->unique()->numerify('####'), 'status' => ClaimStatus::Received->value, 'source' => ClaimSource::Internal->value,
            'priority' => 'normal', 'severity' => 'minor', 'title' => 'Mangel', 'reported_at' => '2027-07-01 10:00:00',
        ]);
    }
}
