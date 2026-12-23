<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ThrottleRequestsPerRouteTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Http\Middleware\ThrottleRequestsPerRoute;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{RateLimiter, Route};
use Tests\TestCase;

/**
 * Laravel zählte `throttle:max,decay` ohne Präfix für alle Routen einer
 * Person auf einen Zähler: gedrosselte Schritte irgendwo sperrten fremde
 * Routen mit kleinerer Grenze (Abnahme MVP-2092).
 */
class ThrottleRequestsPerRouteTest extends TestCase {
    protected function setUp(): void {
        parent::setUp();
        RateLimiter::for('throttle-test-named', static fn (Request $request): Limit => Limit::perMinute(1)->by('ttn:' . $request->ip()));
        Route::get('/_throttle-test/a', static fn (): string => 'a')->middleware('throttle:2,1')->name('throttle-test.a');
        Route::get('/_throttle-test/b', static fn (): string => 'b')->middleware('throttle:2,1')->name('throttle-test.b');
        Route::get('/_throttle-test/c', static fn (): string => 'c')->middleware('throttle:2,1,throttle-test-group');
        Route::get('/_throttle-test/d', static fn (): string => 'd')->middleware('throttle:2,1,throttle-test-group');
        Route::get('/_throttle-test/named', static fn (): string => 'n')->middleware('throttle:throttle-test-named');
        Route::get('/_throttle-test/double', static fn (): string => 'x')->middleware(['throttle:5,1', 'throttle:2,1'])->name('throttle-test.double');
    }

    public function test_throttle_alias_uses_the_per_route_middleware(): void {
        $this->assertSame(ThrottleRequestsPerRoute::class, app('router')->getMiddleware()['throttle']);
    }

    public function test_each_route_counts_on_its_own(): void {
        $this->get('/_throttle-test/a')->assertOk();
        $this->get('/_throttle-test/a')->assertOk();
        $this->get('/_throttle-test/a')->assertStatus(429);

        // Vorher teilte b den Zähler von a und antwortete sofort 429.
        $this->get('/_throttle-test/b')->assertOk();
    }

    public function test_explicit_prefix_keeps_a_shared_budget(): void {
        $this->get('/_throttle-test/c')->assertOk();
        $this->get('/_throttle-test/c')->assertOk();
        $this->get('/_throttle-test/d')->assertStatus(429);
    }

    public function test_named_limiter_is_unchanged(): void {
        $this->get('/_throttle-test/named')->assertOk();
        $this->get('/_throttle-test/named')->assertStatus(429);
    }

    public function test_two_limits_on_one_route_count_separately(): void {
        // Gemeinsamer Schlüssel zählte jede Anfrage doppelt: schon die zweite wäre 429.
        $this->get('/_throttle-test/double')->assertOk();
        $this->get('/_throttle-test/double')->assertOk();
        $this->get('/_throttle-test/double')->assertStatus(429);
    }
}
