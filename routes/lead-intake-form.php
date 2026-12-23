<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : lead-intake-form.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

use App\Http\Controllers\Sales\PublicLeadIntakeController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Aufnahmebogen über den befristeten Link (Feature 219, MVP-2075)
|--------------------------------------------------------------------------
| Eigene anonyme Sitzung mit CSRF: Der signierte Einstieg bindet den Link an
| die Sitzung, alle weiteren Schritte verlangen Token und Bindung.
*/

Route::get('aufnahmebogen/{token}', [PublicLeadIntakeController::class, 'enter'])
    ->where('token', '[A-Za-z0-9]{48}')
    ->middleware('throttle:30,1')
    ->name('lead-intake-form.show');

Route::get('aufnahmebogen/{token}/bogen', [PublicLeadIntakeController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{48}')
    ->middleware('throttle:60,1')
    ->name('lead-intake-form.page');

Route::patch('aufnahmebogen/{token}/felder/{field}', [PublicLeadIntakeController::class, 'autosave'])
    ->where('token', '[A-Za-z0-9]{48}')
    ->where('field', '[a-z0-9_]{1,80}')
    ->middleware('throttle:120,1')
    ->name('lead-intake-form.autosave');

Route::post('aufnahmebogen/{token}/bogen', [PublicLeadIntakeController::class, 'save'])
    ->where('token', '[A-Za-z0-9]{48}')
    ->middleware('throttle:20,1')
    ->name('lead-intake-form.save');

Route::post('aufnahmebogen/{token}/unterlagen', [PublicLeadIntakeController::class, 'upload'])
    ->where('token', '[A-Za-z0-9]{48}')
    ->middleware('throttle:20,1')
    ->name('lead-intake-form.upload');

Route::post('aufnahmebogen/{token}/abschliessen', [PublicLeadIntakeController::class, 'complete'])
    ->where('token', '[A-Za-z0-9]{48}')
    ->middleware('throttle:10,1')
    ->name('lead-intake-form.complete');
