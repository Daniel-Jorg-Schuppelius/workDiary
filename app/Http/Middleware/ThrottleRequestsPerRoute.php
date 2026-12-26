<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ThrottleRequestsPerRoute.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * `throttle:max,decay` ohne Präfix zählt bei Laravel alle Routen einer Person
 * auf einen Zähler: sechs beliebige gedrosselte Schritte sperrten jede Route
 * mit Grenze 6 (Abnahme MVP-2092). Der Schlüssel trägt deshalb Route und
 * Grenze. Benannte Limiter und ein ausdrückliches Präfix (gemeinsames Budget
 * einer Gruppe, `throttle:20,1,install`) bleiben beim Verhalten von Laravel.
 */
final class ThrottleRequestsPerRoute extends ThrottleRequests {
    /**
     * @param  int|string  $maxAttempts
     * @param  float|int  $decayMinutes
     */
    public function handle($request, Closure $next, $maxAttempts = 60, $decayMinutes = 1, $prefix = ''): Response {
        // Laravel erkennt einen benannten Limiter nur an genau drei Argumenten.
        if (func_num_args() === 3 && is_string($maxAttempts) && $this->limiter->limiter($maxAttempts) !== null) {
            return parent::handle($request, $next, $maxAttempts);
        }
        if ($prefix === '') {
            $prefix = self::routeScope($request) . '|' . $maxAttempts . ',' . $decayMinutes . '|';
        }

        return parent::handle($request, $next, $maxAttempts, $decayMinutes, $prefix);
    }

    private static function routeScope(Request $request): string {
        $route = $request->route();
        if (! $route instanceof Route) {
            return '';
        }

        return $route->getName() ?? implode(',', $route->methods()) . ' ' . $route->uri();
    }
}
