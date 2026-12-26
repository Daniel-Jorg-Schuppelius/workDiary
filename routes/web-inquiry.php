<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : web-inquiry.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

use App\Http\Controllers\Sales\PublicWebInquiryController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Anfrageformular der Website (Feature 219, MVP-2074)
|--------------------------------------------------------------------------
| Ohne Sitzung, Cookies und CSRF: Eingebettet fehlen fremden Seiten die
| Cookies. Die Einsendung schützt ein verschlüsselter Formularzustand
| (Mindestzeit, ein Eingang je Zustand), das versteckte Feld und die
| Drosselung je Adresse und je Formular im Controller.
*/

Route::get('anfrage/{key}', [PublicWebInquiryController::class, 'show'])
    ->where('key', '[a-z0-9]{32}')
    ->middleware('throttle:60,1')
    ->name('web-inquiry.show');

Route::post('anfrage/{key}', [PublicWebInquiryController::class, 'submit'])
    ->where('key', '[a-z0-9]{32}')
    ->name('web-inquiry.submit');
