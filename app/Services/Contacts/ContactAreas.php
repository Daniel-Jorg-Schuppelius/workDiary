<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ContactAreas.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Contacts;

use App\Models\Contacts\ContactArea;
use App\Models\Customer\Customer;
use App\Models\Platform\Organization;
use App\Models\Supplier\Supplier;
use App\Services\Stammdaten\ContactPersons;
use App\Settings\SettingsRegistry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Katalog der Bereiche je Organisation und der Schalter für Geburtstage
 * (Feature 217, MVP-2066/2067). Die Empfängerwahl selbst steht in
 * {@see \App\Services\Stammdaten\ContactPersons::recipientFor()}.
 */
final class ContactAreas {
    public const string BIRTHDAYS_SETTING = 'contacts.birthdays';

    public function __construct(private readonly SettingsRegistry $settings) {}

    /** @return Collection<int, ContactArea> aktive Bereiche in Anzeigereihenfolge */
    public function active(int $organizationId): Collection {
        return $this->query($organizationId)->active()->ordered()->get();
    }

    /** @return array<string, string> Schlüssel → Bezeichnung aller Bereiche, auch abgeschalteter */
    public function labels(int $organizationId): array {
        return $this->query($organizationId)->ordered()->pluck('label', 'key')->map(static fn (mixed $label): string => (string) $label)->all();
    }

    public function birthdaysEnabled(?Organization $organization): bool {
        return $organization !== null && (bool) $this->settings->effective(self::BIRTHDAYS_SETTING, $organization)->value;
    }

    /**
     * Schalter setzen. Abschalten löscht alle gespeicherten Geburtsdaten der
     * Organisation: Ohne Zweck dürfen sie nicht liegen bleiben.
     *
     * @return int Zahl der bereinigten Kunden und Lieferanten
     */
    public function setBirthdays(Organization $organization, bool $enabled): int {
        $this->settings->setServiceManaged(self::BIRTHDAYS_SETTING, $enabled, $organization);

        return $enabled ? 0 : $this->forgetBirthDates($organization);
    }

    /** Geburtsdaten am Kunden und in den Ansprechpartnern löschen. */
    public function forgetBirthDates(Organization $organization): int {
        $cleaned = 0;
        foreach ([Customer::class, Supplier::class] as $class) {
            $class::query()->withoutGlobalScopes()
                ->where('organization_id', $organization->id)
                ->where(static function (Builder $query) use ($class): void {
                    $query->whereLikeEscaped('contact_persons', '"birth_date":"', 'both');
                    if ($class === Customer::class) {
                        $query->orWhereNotNull('birth_date');
                    }
                })
                ->orderBy('id')
                ->chunkById(200, static function (Collection $parties) use (&$cleaned): void {
                    foreach ($parties as $party) {
                        $persons = $party->contact_persons;
                        if (is_array($persons)) {
                            foreach ($persons as $index => $entry) {
                                if (array_key_exists('birth_date', $entry)) {
                                    $persons[$index]['birth_date'] = null;
                                }
                            }
                            $party->contact_persons = $persons;
                        }
                        if ($party instanceof Customer) {
                            $party->birth_date = null;
                        }
                        if ($party->isDirty()) {
                            $party->save();
                            $cleaned++;
                        }
                    }
                });
        }

        return $cleaned;
    }

    /**
     * Exportzelle „Bereich: Name <E-Mail>“ je zugeordnetem Bereich.
     *
     * @param  array<string, string>  $labels  aus {@see labels()}
     */
    public function exportCell(Customer|Supplier $party, array $labels): string {
        $parts = [];
        foreach (ContactPersons::normalizeAll((array) ($party->contact_persons ?? [])) as $person) {
            $who = trim(ContactPersons::displayName($person) . (($person['email'] ?? null) !== null ? ' <' . $person['email'] . '>' : ''));
            foreach ($person['areas'] ?? [] as $key) {
                $parts[] = ($labels[$key] ?? $key) . ': ' . $who;
            }
        }

        return implode('; ', $parts);
    }

    /** @return Builder<ContactArea> */
    private function query(int $organizationId): Builder {
        return ContactArea::query()->withoutGlobalScopes()->where('organization_id', $organizationId);
    }
}
