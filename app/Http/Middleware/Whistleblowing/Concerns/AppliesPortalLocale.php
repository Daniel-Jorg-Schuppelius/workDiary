<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AppliesPortalLocale.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Middleware\Whistleblowing\Concerns;

use App\Support\Locales;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;

/** Sprachwahl des Meldeportals: `?lang=` merkt sich die Portalsitzung, es gelten nur angebotene Sprachen. */
trait AppliesPortalLocale {
    /**
     * @param  list<string>  $offered
     * @param  string|null  $fallback  ohne (zulässige) Wahl; null = Sprache der App bleibt
     */
    protected function applyLocale(Request $request, array $offered, ?string $fallback): void {
        $wanted = $request->query('lang');
        if (is_string($wanted) && in_array($wanted, $offered, true) && $request->hasSession()) {
            $request->session()->put('wb_locale', $wanted);
        }

        $chosen = $request->hasSession() ? $request->session()->get('wb_locale') : null;
        $locale = is_string($chosen) && in_array($chosen, $offered, true) ? $chosen : $fallback;

        $request->attributes->set('wb_locales', $offered);
        if ($locale !== null) {
            App::setLocale($locale);
            Carbon::setLocale(Locales::carbon($locale));
        }
    }
}
