<?php
/*
 * Created on   : Fri Jan 01 2027
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DatevFiscalYear.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Finance\Datev;

use App\Models\Accounting\AccountingFiscalYear;
use App\Models\Platform\Organization;
use App\Services\Accounting\FiscalCalendar;
use App\Services\Finance\DatevBookingException;
use App\Support\Formats;
use App\Support\Query\DateRange;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Wirtschaftsjahr eines EXTF-Stapels: Der Kopf nennt den WJ-Beginn, das
 * Belegdatum der Zeilen trägt nur Tag und Monat. Ein Stapel über die
 * Jahresgrenze ordnete DATEV deshalb dem falschen Jahr zu.
 */
final class DatevFiscalYear {
    private function __construct(
        public readonly CarbonImmutable $startsOn,
        public readonly CarbonImmutable $endsOn,
    ) {}

    /**
     * Angelegtes Geschäftsjahr der Buchhaltung (auch Rumpfjahr), sonst der
     * Startmonat des Buchhaltungsprofils, ohne Organisation das Kalenderjahr.
     */
    public static function covering(?Organization $organization, DateTimeInterface $day): self {
        $day = new CarbonImmutable($day->format('Y-m-d'));

        if ($organization instanceof Organization) {
            $year = AccountingFiscalYear::query()
                ->where('organization_id', $organization->id)
                ->where('starts_on', '<', DateRange::dayAfter($day))
                ->where('ends_on', '>=', DateRange::day($day))
                ->first();
            if ($year instanceof AccountingFiscalYear) {
                return new self(new CarbonImmutable($year->starts_on->toDateString()), new CarbonImmutable($year->ends_on->toDateString()));
            }
        }

        $calendar = app(FiscalCalendar::class);
        $startMonth = $organization instanceof Organization ? $calendar->startMonth($organization) : 1;
        $startsOn = $calendar->startOf($calendar->fiscalYearOf($day, $startMonth), $startMonth);

        return new self($startsOn, $startsOn->addYear()->subDay());
    }

    public function contains(DateTimeInterface $day): bool {
        $value = $day->format('Y-m-d');

        return $value >= $this->startsOn->format('Y-m-d') && $value <= $this->endsOn->format('Y-m-d');
    }

    /** @throws DatevBookingException */
    public function assertCovers(DateTimeInterface $from, DateTimeInterface $to): void {
        if ($this->contains($from) && $this->contains($to)) {
            return;
        }

        $format = Formats::date();

        throw new DatevBookingException('fiscalYearCrossed', (string) __('finance.datev.error.fiscal_year_crossed', [
            'from' => $from->format($format),
            'to' => $to->format($format),
            'start' => $this->startsOn->format($format),
            'end' => $this->endsOn->format($format),
        ]), ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')]);
    }
}
