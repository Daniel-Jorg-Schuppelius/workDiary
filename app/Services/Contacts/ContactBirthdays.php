<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ContactBirthdays.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Contacts;

use App\Enums\User\Permission;
use App\Models\Customer\Customer;
use App\Models\Platform\{Organization, User};
use App\Models\Supplier\Supplier;
use App\Services\Stammdaten\ContactPersons;
use App\Support\Tz;
use Carbon\{CarbonImmutable, CarbonInterface};
use CommonToolkit\Helper\Data\DateHelper;
use Illuminate\Database\Eloquent\{Builder, Model};

/**
 * Geburtstage der Kunden als Person und der Ansprechpartner (Feature 217,
 * MVP-2067) für Kachel und Kalender: nur mit Schalter, nur Parteien, die die
 * Person lesen darf, und ohne Jahr. Am 29. Februar Geborene stehen in anderen
 * Jahren am 28. Februar.
 */
final class ContactBirthdays {
    public function __construct(private readonly ContactAreas $areas) {}

    /**
     * Montag bis Sonntag der Woche, in der der Ortstag liegt.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function thisWeek(?Organization $organization = null): array {
        $monday = Tz::today($organization)->startOfWeek(CarbonInterface::MONDAY);

        return [$monday, $monday->addDays(6)];
    }

    /** Ob die Person überhaupt Geburtstage sehen kann. */
    public function visibleFor(?Organization $organization, User $viewer): bool {
        return $this->areas->birthdaysEnabled($organization)
            && ($viewer->can(Permission::CustomerViewAny->value) || $viewer->can(Permission::SupplierViewAny->value));
    }

    /**
     * Geburtstage im Zeitraum (beide Tage einschließlich), nach Tag und Name.
     *
     * @return list<array{date: string, name: string, party: string, url: string, key: string}>
     */
    public function between(Organization $organization, User $viewer, CarbonInterface $from, CarbonInterface $to): array {
        if (! $this->visibleFor($organization, $viewer)) {
            return [];
        }
        $from = CarbonImmutable::parse($from->toDateString(), 'UTC');
        $to = CarbonImmutable::parse($to->toDateString(), 'UTC');
        if ($to->lt($from)) {
            return [];
        }

        $rows = [];
        if ($viewer->can(Permission::CustomerViewAny->value)) {
            foreach ($this->parties(Customer::class, $organization, true) as $customer) {
                /** @var Customer $customer */
                $url = route('customers.show', $customer);
                if ($customer->birth_date !== null) {
                    $this->collect($rows, $customer->birth_date->format('Y-m-d'), (string) $customer->name, (string) $customer->name, $url, 'c' . $customer->id, $from, $to);
                }
                $this->collectPersons($rows, $customer, $url, 'c' . $customer->id, $from, $to);
            }
        }
        if ($viewer->can(Permission::SupplierViewAny->value)) {
            foreach ($this->parties(Supplier::class, $organization, false) as $supplier) {
                /** @var Supplier $supplier */
                $this->collectPersons($rows, $supplier, route('suppliers.show', $supplier), 's' . $supplier->id, $from, $to);
            }
        }

        usort($rows, static fn (array $a, array $b): int => [$a['date'], $a['name']] <=> [$b['date'], $b['name']]);

        return $rows;
    }

    /**
     * Tage, auf die ein Geburtstag im Zeitraum fällt.
     *
     * @return list<CarbonImmutable>
     */
    public static function occurrences(string $birthDate, CarbonImmutable $from, CarbonImmutable $to): array {
        $parts = explode('-', $birthDate);
        if (count($parts) !== 3) {
            return [];
        }
        $days = [];
        for ($year = $from->year; $year <= $to->year; $year++) {
            $day = CarbonImmutable::parse(DateHelper::clampDayToMonth(sprintf('%04d-%s-%s', $year, $parts[1], $parts[2])), 'UTC');
            if ($day->betweenIncluded($from, $to)) {
                $days[] = $day;
            }
        }

        return $days;
    }

    /**
     * @param  class-string<Customer|Supplier>  $class
     * @return iterable<Customer|Supplier>
     */
    private function parties(string $class, Organization $organization, bool $withOwnDate): iterable {
        return $class::query()->withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->whereNull('archived_at')
            ->where(static function (Builder $query) use ($withOwnDate): void {
                $query->whereLikeEscaped('contact_persons', '"birth_date":"', 'both');
                if ($withOwnDate) {
                    $query->orWhereNotNull('birth_date');
                }
            })
            ->orderBy('id')
            ->lazy(200);
    }

    /** @param list<array{date: string, name: string, party: string, url: string, key: string}> $rows */
    private function collectPersons(array &$rows, Model $party, string $url, string $prefix, CarbonImmutable $from, CarbonImmutable $to): void {
        foreach (ContactPersons::normalizeAll((array) $party->getAttribute('contact_persons')) as $index => $entry) {
            $birthDate = $entry['birth_date'] ?? null;
            if ($birthDate !== null) {
                $name = ContactPersons::displayName($entry);
                $this->collect($rows, $birthDate, $name !== '' ? $name : (string) $entry['email'], (string) $party->getAttribute('name'), $url, $prefix . '-' . $index, $from, $to);
            }
        }
    }

    /** @param list<array{date: string, name: string, party: string, url: string, key: string}> $rows */
    private function collect(array &$rows, string $birthDate, string $name, string $party, string $url, string $key, CarbonImmutable $from, CarbonImmutable $to): void {
        foreach (self::occurrences($birthDate, $from, $to) as $day) {
            $rows[] = ['date' => $day->toDateString(), 'name' => $name, 'party' => $party, 'url' => $url, 'key' => $key . '-' . $day->format('md')];
        }
    }
}
