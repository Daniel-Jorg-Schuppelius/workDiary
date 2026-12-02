<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DateOnlyDeadlineTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Enums\Invoicing\InvoiceStatus;
use App\Enums\Metering\MeterBillingAgreementStatus;
use App\Enums\Permit\PermitStatus;
use App\Enums\Sales\QuoteStatus;
use App\Enums\Warranty\WarrantyStatus;
use App\Models\Asset\Permit;
use App\Models\Invoicing\{Invoice, InvoiceRetention};
use App\Models\Learning\LearningEnrollment;
use App\Models\Metering\MeterBillingAgreement;
use App\Models\Privacy\{JointControllerAgreement, Measure, ProcessingActivity, ProcessingAgreement, TechnicalMeasure};
use App\Models\Sales\Quote;
use App\Models\Supplier\SupplierCredential;
use App\Models\Warranty\WarrantyPeriod;
use App\Support\Tz;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/** Fristen auf reinen Datumsspalten: am Tag selbst noch nicht vorbei (MVP-1924). */
final class DateOnlyDeadlineTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization(['timezone' => 'Europe/Berlin']);
    }

    public function test_day_is_over_only_after_the_local_day(): void {
        $date = Carbon::parse('2027-07-10');

        $this->travelTo('2027-07-10 00:30:00');
        $this->assertTrue($date->isPast(), 'Genau das ist die Falle: ein Datum ohne Uhrzeit liegt ab Mitternacht zurück.');
        $this->assertFalse(Tz::isDayOver($date));
        // 22:30 Uhr UTC ist in Berlin (Sommer) schon der nächste Tag, in New York noch der 10.
        $this->travelTo('2027-07-10 22:30:00');
        $this->assertTrue(Tz::isDayOver($date));
        $this->assertTrue(Tz::isDayOver($date, $this->organization));
        $this->organization->timezone = 'America/New_York';
        $this->assertFalse(Tz::isDayOver($date, $this->organization));
        $this->assertFalse(Tz::isDayOver(null));
    }

    public function test_models_do_not_expire_on_their_last_day(): void {
        $day = '2027-07-10';
        $checks = [
            'Rechnung' => fn (): bool => (new Invoice)->forceFill(['status' => InvoiceStatus::Issued, 'due_on' => $day])->isOverdue(),
            'Einbehalt' => fn (): bool => (new InvoiceRetention)->forceFill(['status' => 'open', 'due_on' => $day])->isOverdue(),
            'Datenschutzmaßnahme' => fn (): bool => (new Measure)->forceFill(['status' => 'open', 'due_at' => $day])->isOverdue(),
            'Verarbeitungstätigkeit' => fn (): bool => (new ProcessingActivity)->forceFill(['review_due_at' => $day])->isReviewOverdue(),
            'TOM' => fn (): bool => (new TechnicalMeasure)->forceFill(['next_review_at' => $day])->isReviewOverdue(),
            'AV-Vertrag' => fn (): bool => (new ProcessingAgreement)->forceFill(['review_due_at' => $day])->isReviewOverdue(),
            'GVV' => fn (): bool => (new JointControllerAgreement)->forceFill(['review_due_at' => $day])->isReviewOverdue(),
            'Angebot' => fn (): bool => (new Quote)->forceFill(['status' => QuoteStatus::Sent, 'valid_until' => $day])->isExpired(),
            'Gewährleistung' => fn (): bool => ! (new WarrantyPeriod)->forceFill(['status' => WarrantyStatus::Open, 'ends_on' => $day])->isRunning(),
            'Zählervereinbarung' => fn (): bool => ! (new MeterBillingAgreement)->forceFill(['status' => MeterBillingAgreementStatus::Active, 'end_on' => $day])->isRunnable(),
            'Lieferantennachweis' => fn (): bool => (new SupplierCredential)->forceFill(['valid_until' => $day])->isExpired(),
            'Genehmigung' => fn (): bool => (new Permit)->forceFill(['status' => PermitStatus::Required, 'valid_until' => $day])->isOverdue(),
            'Kurszugang' => fn (): bool => (new LearningEnrollment)->forceFill(['access_until' => $day])->isAccessExpired(),
        ];
        foreach ($checks as $name => $isOver) {
            $this->travelTo('2027-07-10 12:00:00');
            $this->assertFalse($isOver(), $name . ': am letzten Tag noch nicht abgelaufen');
            $this->travelTo('2027-07-11 12:00:00');
            $this->assertTrue($isOver(), $name . ': am Tag danach abgelaufen');
        }
    }
}
