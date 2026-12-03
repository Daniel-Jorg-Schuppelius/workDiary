<?php
/*
 * Created on   : Sat Jun 06 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : Tz.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Support;

use App\Models\Platform\{Organization, User};
use App\Support\Query\DateRange;
use Carbon\{CarbonImmutable, CarbonInterface};
use DateTimeZone;
use Illuminate\Support\Facades\Auth;

/**
 * Zentrale Auflösung und Anwendung der "Anzeige-Zeitzone".
 *
 * Grundsatz: In der Datenbank wird durchgängig UTC gespeichert
 * (config('app.timezone') === 'UTC'). Die Umrechnung in die für den Nutzer
 * sichtbare Zeitzone passiert ausschließlich an den Rändern – bei der Anzeige,
 * bei Tagesgrenzen ("heute", Wochenstart) und beim Parsen manueller Eingaben.
 *
 * Auflösungsreihenfolge der aktiven Zeitzone:
 *   1. Persönliche Zeitzone des angemeldeten Benutzers (users.timezone)
 *   2. Zeitzone der aktiven Organisation (currentOrganization->timezone)
 *   3. config('app.display_timezone')
 *   4. 'Europe/Berlin'
 */
final class Tz {
    public const string FALLBACK = 'Europe/Berlin';

    private const string ZONE_BINDING = 'tz.zone';

    /**
     * Liefert die aktuell gültige Anzeige-Zeitzone als IANA-Bezeichner.
     */
    public static function current(): string {
        // Durchgang eines Laufs über alle Organisationen: Es zählt deren Zeitzone, nicht die des Auslösers.
        $zone = self::zone();
        if ($zone !== null) {
            return $zone;
        }

        // 1) User-Override
        $user = Auth::user();
        if ($user instanceof User) {
            $userTz = $user->timezone;
            if ($userTz !== null && self::isValid($userTz)) {
                return $userTz;
            }
        }

        // 2) Aktive Organisation
        if (app()->bound('currentOrganization')) {
            $org = app('currentOrganization');
            if ($org instanceof Organization && is_string($org->timezone) && self::isValid($org->timezone)) {
                return $org->timezone;
            }
        }

        // 3)/4) Konfig-Fallback
        return self::installation();
    }

    /** Anzeige-Zeitzone der Installation. */
    public static function installation(): string {
        $configured = (string) config('app.display_timezone', self::FALLBACK);

        return self::isValid($configured) ? $configured : self::FALLBACK;
    }

    /**
     * Führt $fn in einer bestimmten Zeitzone aus — ein Durchgang je Zeitzone für Läufe, die Organisationen in einer
     * Abfrage sehen (MVP-1942). Welche Organisationen dazugehören, prüft der Lauf selbst ({@see zone()}).
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $fn
     * @return TReturn
     */
    public static function within(string $zone, callable $fn): mixed {
        $previous = self::zone();
        app()->instance(self::ZONE_BINDING, $zone);

        try {
            return $fn();
        } finally {
            if ($previous !== null) {
                app()->instance(self::ZONE_BINDING, $previous);
            } else {
                app()->forgetInstance(self::ZONE_BINDING);
            }
        }
    }

    /** Zeitzone des laufenden Durchgangs, sonst null. */
    public static function zone(): ?string {
        $zone = app()->bound(self::ZONE_BINDING) ? app(self::ZONE_BINDING) : null;

        return is_string($zone) ? $zone : null;
    }

    /** Zeitzone einer Person, sonst die ihrer Organisation — für Nachrichten, die ohne Anmeldung entstehen (MVP-1958). */
    public static function ofUser(User $user): string {
        if (self::isValid($user->timezone)) {
            return (string) $user->timezone;
        }

        return $user->organization instanceof Organization ? self::ofOrganization($user->organization) : self::installation();
    }

    /** Zeitzone einer bestimmten Organisation — für Jobs/Importe ohne gebundene currentOrganization. */
    public static function ofOrganization(Organization $organization): string {
        if (self::isValid($organization->timezone)) {
            return (string) $organization->timezone;
        }

        return self::installation();
    }

    /**
     * Wandelt einen Zeitpunkt in die aktive Anzeige-Zeitzone um.
     * Gibt null durch, damit Aufrufer mit optionalen Werten arbeiten können.
     */
    public static function toLocal(?CarbonInterface $dt): ?CarbonInterface {
        return $dt?->copy()->setTimezone(self::current());
    }

    /**
     * "Jetzt" in der aktiven Anzeige-Zeitzone.
     */
    public static function now(): CarbonImmutable {
        return CarbonImmutable::now(self::current());
    }

    /**
     * Heute als Kalenderdatum — Ortstag der Organisation, sonst der aktiven Zeitzone. Der Wert steht auf Mitternacht
     * UTC wie der Cast `date`; so passt er in Vergleiche mit DATE-Spalten, in SQL wie in PHP (MVP-1930). `today()` und
     * `now()` liefern den UTC-Tag: zwischen 0 und 2 Uhr Ortszeit ist der noch gestern.
     */
    public static function today(?Organization $organization = null): CarbonImmutable {
        return self::day(CarbonImmutable::now(), $organization);
    }

    /**
     * Ortstag eines gespeicherten Zeitpunkts als Kalenderdatum, in derselben Form wie {@see today()} (MVP-1941).
     * Nicht für DATE-Spalten: Die sind schon ein Tag und verschöben sich westlich von UTC.
     */
    public static function day(CarbonInterface $at, ?Organization $organization = null): CarbonImmutable {
        $zone = $organization !== null ? self::ofOrganization($organization) : self::current();

        return CarbonImmutable::parse($at->copy()->setTimezone($zone)->toDateString(), 'UTC');
    }

    /**
     * Beginn und Ende der Ortstage $from bis $to als Zeitpunkte in UTC — Grenzen für Abfragen auf Zeitstempel
     * (MVP-1952). Von den Argumenten zählt nur das Datum, wie es `resolveRange()` oder {@see today()} liefern; ein
     * Zeitpunkt in UTC ist deshalb kein gültiges Argument.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function dayBounds(CarbonInterface|string $from, CarbonInterface|string $to, ?Organization $organization = null): array {
        $zone = $organization !== null ? self::ofOrganization($organization) : self::current();

        return [
            CarbonImmutable::parse(DateRange::day($from), $zone)->utc(),
            CarbonImmutable::parse(DateRange::day($to), $zone)->endOfDay()->utc(),
        ];
    }

    /**
     * Der Kalendertag, der irgendwo auf der Welt schon begonnen hat. Vorauswahl für Läufe über alle Organisationen,
     * die danach je Datensatz mit today($organization) entscheiden (MVP-1942).
     */
    public static function latestToday(): CarbonImmutable {
        return CarbonImmutable::parse(CarbonImmutable::now('Pacific/Kiritimati')->toDateString(), 'UTC');
    }

    /**
     * Liegt der Tag eines reinen Datums (Cast `date`) schon zurück? Am Tag selbst
     * noch nicht — `isPast()` auf einem Datum ohne Uhrzeit gilt ab Mitternacht als
     * vergangen. Heute ist {@see today()}.
     */
    public static function isDayOver(?CarbonInterface $date, ?Organization $organization = null): bool {
        return $date !== null && $date->toDateString() < self::today($organization)->toDateString();
    }

    /**
     * Tagesbeginn von $dt (oder jetzt) in der aktiven Anzeige-Zeitzone.
     */
    public static function startOfDay(?CarbonInterface $dt = null): CarbonImmutable {
        $base = $dt ? CarbonImmutable::instance($dt->toDateTimeImmutable()) : CarbonImmutable::now();

        return $base->setTimezone(self::current())->startOfDay();
    }

    /**
     * Interpretiert eine Nutzereingabe als Wert in der aktiven Anzeige-Zeitzone
     * und gibt ihn zur Speicherung in UTC zurück.
     */
    public static function parse(string $value, ?string $format = null): CarbonImmutable {
        $tz = self::current();
        $parsed = $format !== null
            ? CarbonImmutable::createFromFormat($format, $value, $tz)
            : CarbonImmutable::parse($value, $tz);
        if (! $parsed instanceof CarbonImmutable) {
            // createFromFormat kann bei unpassendem Format false liefern.
            $parsed = CarbonImmutable::parse($value, $tz);
        }

        return $parsed->setTimezone('UTC');
    }

    /**
     * Bequemer Wrapper für Controller/Requests: interpretiert eine
     * datetime-local-Eingabe als Org-lokal und liefert einen UTC-DB-String
     * ('Y-m-d H:i:s'). Leere Eingaben → null; ungültige bleiben unverändert,
     * damit die 'date'-Validierungsregel sie meldet.
     */
    public static function toUtcString(?string $value): ?string {
        if ($value === null || trim($value) === '') {
            return null;
        }
        try {
            return self::parse(trim($value))->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return $value;
        }
    }

    /**
     * Prüft, ob $tz ein gültiger IANA-Zeitzonen-Bezeichner ist.
     */
    public static function isValid(?string $tz): bool {
        if ($tz === null || $tz === '') {
            return false;
        }

        return in_array($tz, DateTimeZone::listIdentifiers(), true);
    }

    /**
     * Liste aller Zeitzonen-Bezeichner, gruppiert nach Region – für Dropdowns.
     *
     * @return array<string, list<string>>
     */
    public static function grouped(): array {
        $groups = [];
        foreach (DateTimeZone::listIdentifiers() as $identifier) {
            $region = str_contains($identifier, '/')
                ? (string) strstr($identifier, '/', true)
                : (string) __('Sonstige');
            $groups[$region][] = $identifier;
        }
        ksort($groups);

        return $groups;
    }
}
