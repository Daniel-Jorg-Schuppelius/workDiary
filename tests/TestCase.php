<?php
/*
 * Created on   : Wed Apr 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TestCase.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests;

use App\Support\DatabaseHealth;
use Database\Seeders\TestingSeeder;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Foundation\Testing\{RefreshDatabaseState, TestCase as BaseTestCase};
use Illuminate\Support\Facades\Event;
use Tests\Support\{CacheValueGuard, ContactProjectionGuard, PersistedTestDatabase};

abstract class TestCase extends BaseTestCase {
    /**
     * Wird von Laravels RefreshDatabase ausgewertet: legt einmalig pro
     * Test-Prozess Permissions und globale Rollen an. Spart so die
     * sonst per setUp() pro Testmethode ausgeführten RolesSeeder- und
     * PermissionsSeeder-Calls.
     */
    protected bool $seed = true;

    protected string $seeder = TestingSeeder::class;

    /** Prozessweiter Zustand des Fingerprint-Skips (siehe PersistedTestDatabase). */
    private static bool $markerHandled = false;

    protected function setUp(): void {
        // Vor dem App-Boot: ist die MariaDB-Test-DB aus einem früheren Lauf
        // noch pristine, RefreshDatabase das migrate:fresh ersparen. Steht ein
        // Neuaufbau an, parallel laufende Rebuilds drosseln (Slot-Semaphore).
        $rebuildSlot = null;
        if (!RefreshDatabaseState::$migrated && !self::$markerHandled && PersistedTestDatabase::enabled()) {
            if (PersistedTestDatabase::isPristine()) {
                RefreshDatabaseState::$migrated = true;
                self::$markerHandled = true;
            } else {
                $rebuildSlot = PersistedTestDatabase::acquireRebuildSlot();
            }
        }

        try {
            parent::setUp();

            // Lief eben ein frisches migrate:fresh+seed (erster RefreshDatabase-Test
            // des Prozesses), den neuen Zustand als wiederverwendbar markieren.
            if (!self::$markerHandled && RefreshDatabaseState::$migrated && PersistedTestDatabase::enabled()) {
                PersistedTestDatabase::storeMarker();
                self::$markerHandled = true;
            }
        } finally {
            PersistedTestDatabase::releaseRebuildSlot($rebuildSlot);
        }

        // Tests sollen nicht vom gebauten Vite-Manifest abhaengen.
        $this->withoutVite();

        // withoutVite() tauscht die Vite-Instanz gegen eine Fake-Instanz aus,
        // wodurch der in AppServiceProvider beim Boot gesetzte CSP-Nonce
        // verloren geht. Erneut setzen, damit @cspNonce / der CSP-Header
        // (siehe SecurityHeaders, CspNonceTest) weiterhin ein Nonce tragen.
        \Illuminate\Support\Facades\Vite::useCspNonce();

        // Legacy-Seiten in der neuen Ansicht; die klassische (Vorgabe im Betrieb) prüfen eigene Tests.
        config(['app.legacy_view' => \App\Legacy\Support\LegacyView::MODERN]);

        // Verhindert, dass DatabaseHealth-Marker zwischen Tests (oder zwischen
        // Tests und der Dev-Umgebung) durchsickern. Tests, die absichtlich
        // PDOExceptions ausl\u00f6sen (z. B. DatabaseUnavailableTest), w\u00fcrden
        // sonst nachfolgende Tests pauschal in 503 laufen lassen.
        DatabaseHealth::reset();

        // Der Cache hält nur Arrays, Skalare und Enums: Objekte liest kein Store
        // zurück (Befund 2026-10-20, CLAUDE.md „Cache“). Ein Objekt im Wert bricht
        // den Test hier ab, statt produktiv still zum Cache-Miss zu werden.
        Event::listen(KeyWritten::class, static function (KeyWritten $event): void {
            $class = CacheValueGuard::objectIn($event->value);
            if ($class !== null) {
                throw new \LogicException(sprintf('Cache-Schlüssel „%s“ hält ein Objekt der Klasse %s; der Cache nimmt nur Arrays, Skalare und Enums (CLAUDE.md „Cache“).', $event->key, $class));
            }
        });

        // Die SSRF-Schranke prüft auch im Test, aber nicht gegen das DNS des Läufers:
        // Loopback-Namen bleiben intern, reservierte Namen lösen nicht auf, alles
        // andere ist eine feste öffentliche Adresse (Befund CI 2026-12-23).
        \App\Support\UrlSafety::resolveHostsUsing(static function (string $host): array {
            $host = strtolower(rtrim($host, '.'));
            if ($host === 'localhost' || str_ends_with($host, '.localhost')) {
                return ['127.0.0.1', '::1'];
            }
            foreach (['.invalid', '.test', '.example', '.local', '.internal', '.home.arpa'] as $reserved) {
                if (str_ends_with($host, $reserved)) {
                    return [];
                }
            }

            return ['93.184.216.34'];
        });

        // Anschrift und Bank von Kunde und Lieferant schreibt nur der Satellit (MVP-1700); die
        // Projektion zieht der Observer still nach. Ein direkter Schreibweg aus app/ bricht hier ab.
        foreach ([\App\Models\Customer\Customer::class, \App\Models\Supplier\Supplier::class] as $party) {
            Event::listen('eloquent.saving: ' . $party, static function (\Illuminate\Database\Eloquent\Model $model): void {
                ContactProjectionGuard::check($model, base_path());
            });
        }
    }

    /**
     * Markiert die Sitzung als frisch angemeldet — `actingAs()` feuert kein
     * Login-Ereignis, die `reauth`-Schranke (Audit 2026-09-17, authflow-1)
     * würde sonst jede geschützte Aktion abweisen.
     */
    /**
     * Jeder Test-Request beginnt wie in Produktion ohne die Stände der
     * Request-Merker. Laravel verwirft scoped gebundene Instanzen nur je echtem
     * Request oder Job; im Test liefe sonst der Stand des vorigen Requests
     * weiter (etwa Plugin-Einstellungen, die der Test dazwischen per Abfrage ändert).
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null) {
        foreach ([
            \App\Plugins\Support\PluginSettingsMemo::class,
            \App\Services\TimeApproval\ClosureLockMemo::class,
            'cache.__memoized:' . config('cache.default'),
        ] as $memo) {
            $this->app->forgetInstance($memo);
        }

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    protected function withRecentAuthentication(): static {
        $this->withSession([\App\Support\Auth\RecentAuthentication::SESSION_KEY => time()]);

        return $this;
    }

    protected function tearDown(): void {
        DatabaseHealth::reset();
        \App\Support\UrlSafety::resolveHostsUsing(null);

        parent::tearDown();

        // RefreshDatabase setzt $migrated zurück, wenn die Verbindung beim
        // Abbau nicht mehr in der Transaktion steckt (z. B. implizites Commit
        // durch DDL im Test). Dann ist die DB verschmutzt → Marker weg, damit
        // der nächste Lauf frisch migriert.
        if (self::$markerHandled && !RefreshDatabaseState::$migrated && PersistedTestDatabase::enabled()) {
            PersistedTestDatabase::invalidate();
            self::$markerHandled = false;
        }
    }
}
