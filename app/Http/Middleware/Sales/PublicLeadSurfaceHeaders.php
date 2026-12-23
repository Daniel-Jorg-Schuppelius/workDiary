<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PublicLeadSurfaceHeaders.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Middleware\Sales;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header des Anfrageformulars und des Aufnahmebogens (Feature 219,
 * MVP-2074/2075). Läuft außen um {@see \App\Http\Middleware\SecurityHeaders}:
 * Skript- und Style-Regeln bleiben die der Anwendung (Alpine, Nonce), hier
 * wird nur verschärft — kein Index, kein Referrer, nichts im Cache. Einbetten
 * darf nur, wen der Controller über das Request-Attribut
 * {@see self::FRAME_ANCESTORS} nennt (die eingetragenen Origins des
 * Formulars); sonst niemand, auch nicht die eigene Seite.
 */
final class PublicLeadSurfaceHeaders {
    public const string FRAME_ANCESTORS = 'public_lead_frame_ancestors';

    public function handle(Request $request, Closure $next): Response {
        $response = $next($request);
        $h = $response->headers;

        $origins = $request->attributes->get(self::FRAME_ANCESTORS);
        $ancestors = is_array($origins) && $origins !== [] ? implode(' ', array_map(strval(...), $origins)) : "'none'";

        $csp = (string) $h->get('Content-Security-Policy', "default-src 'self'");
        $csp = preg_replace('/(^|;\s*)frame-ancestors[^;]*/', '$1frame-ancestors ' . $ancestors, $csp, 1, $replaced) ?? $csp;
        if ($replaced === 0) {
            $csp .= '; frame-ancestors ' . $ancestors;
        }
        $h->set('Content-Security-Policy', $csp);
        if ($ancestors === "'none'") {
            $h->set('X-Frame-Options', 'DENY');
        } else {
            $h->remove('X-Frame-Options');
        }
        $h->set('Referrer-Policy', 'no-referrer');
        $h->set('X-Robots-Tag', 'noindex, nofollow');
        $h->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
