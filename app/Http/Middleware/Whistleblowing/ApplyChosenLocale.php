<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ApplyChosenLocale.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Middleware\Whistleblowing;

use App\Http\Middleware\Whistleblowing\Concerns\AppliesPortalLocale;
use App\Support\Locales;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sprache der Seiten ohne Portalbezug (Startseite, Postfach vor der Anmeldung).
 * Welches Portal gilt, ist hier noch unbekannt — deshalb alle aktiven Sprachen;
 * nach der Anmeldung prüft {@see EnsureMailboxSession} gegen das Portal.
 */
class ApplyChosenLocale {
    use AppliesPortalLocale;

    public function handle(Request $request, Closure $next): Response {
        $this->applyLocale($request, Locales::enabledCodes(), null);

        return $next($request);
    }
}
