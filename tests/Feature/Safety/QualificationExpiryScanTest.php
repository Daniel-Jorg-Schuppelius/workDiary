<?php
/*
 * Created on   : Sat Jun 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : QualificationExpiryScanTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Safety;

use App\Enums\Notification\{NotificationChannel, NotificationEvent};
use App\Models\Hr\Qualification;
use App\Models\Notification\{NotificationDispatchLog, NotificationRule};
use App\Models\Platform\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

class QualificationExpiryScanTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $employee;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();

        $this->employee = User::factory()->user()->create(['organization_id' => $this->organization->id]);

        NotificationRule::factory()->forEvent(NotificationEvent::QualificationExpiring)->create([
            'organization_id' => $this->organization->id,
            'channels' => [NotificationChannel::InApp->value],
        ]);
    }

    private function attach(Qualification $qualification, ?string $validUntil): void {
        $this->employee->qualifications()->attach($qualification->id, [
            'valid_from' => now()->subYear()->toDateString(),
            'valid_until' => $validUntil,
        ]);
    }

    public function test_expiring_qualification_notifies_employee_once(): void {
        $qualification = Qualification::factory()->create(['organization_id' => $this->organization->id]);
        $this->attach($qualification, now()->addDays(10)->toDateString());

        $this->artisan('notifications:scan-deadlines')->assertExitCode(0);
        $this->artisan('notifications:scan-deadlines')->assertExitCode(0);

        $this->assertSame(1, $this->employee->notifications()->count());
        $data = (array) $this->employee->notifications()->first()?->data;
        $this->assertSame(NotificationEvent::QualificationExpiring->value, $data['event'] ?? null);
        $this->assertSame(1, NotificationDispatchLog::query()->withoutGlobalScopes()
            ->where('event', NotificationEvent::QualificationExpiring->value)->count());
    }

    /**
     * MVP-1952: Es zählt der Tag der Organisation der Person. Am 10.12.2027 um 11:30 Uhr UTC ist in Auckland schon der
     * 11., in Berlin noch der 10. Bei 30 Tagen Vorlauf liegt der 10.01. für Auckland drin, für Berlin erst der 09.01.
     */
    public function test_the_day_of_the_persons_organization_counts(): void {
        $this->travelTo('2027-12-10 11:30:00');
        $this->organization->update(['timezone' => 'Europe/Berlin']);
        $auckland = \App\Models\Platform\Organization::factory()->create(['timezone' => 'Pacific/Auckland']);
        $colleague = User::factory()->user()->create(['organization_id' => $auckland->id]);
        NotificationRule::factory()->forEvent(NotificationEvent::QualificationExpiring)->create(['organization_id' => $auckland->id, 'channels' => [NotificationChannel::InApp->value]]);

        $this->attach(Qualification::factory()->create(['organization_id' => $this->organization->id]), '2028-01-10');
        $colleague->qualifications()->attach(Qualification::factory()->create(['organization_id' => $auckland->id])->id, ['valid_from' => '2027-01-01', 'valid_until' => '2028-01-10']);
        // Am 10.12. abgelaufen: in Auckland vorbei, in Berlin der letzte Tag.
        $this->attach(Qualification::factory()->create(['organization_id' => $this->organization->id]), '2027-12-10');
        $colleague->qualifications()->attach(Qualification::factory()->create(['organization_id' => $auckland->id])->id, ['valid_from' => '2027-01-01', 'valid_until' => '2027-12-10']);

        $this->artisan('notifications:scan-deadlines')->assertExitCode(0);

        $dates = fn (User $user): array => $user->notifications()->get()->map(fn ($n): string => preg_match('/\d{2}\.\d{2}\.\d{4}/', (string) (((array) $n->data)['message'] ?? ''), $m) === 1 ? $m[0] : '')->sort()->values()->all();
        $this->assertSame(['10.12.2027'], $dates($this->employee));
        $this->assertSame(['10.01.2028'], $dates($colleague));
    }

    public function test_far_future_qualification_does_not_notify(): void {
        $qualification = Qualification::factory()->create(['organization_id' => $this->organization->id]);
        $this->attach($qualification, now()->addDays(120)->toDateString());

        $this->artisan('notifications:scan-deadlines')->assertExitCode(0);

        $this->assertSame(0, $this->employee->notifications()->count());
    }

    public function test_unlimited_qualification_does_not_notify(): void {
        $qualification = Qualification::factory()->create(['organization_id' => $this->organization->id]);
        $this->attach($qualification, null);

        $this->artisan('notifications:scan-deadlines')->assertExitCode(0);

        $this->assertSame(0, $this->employee->notifications()->count());
    }
}
