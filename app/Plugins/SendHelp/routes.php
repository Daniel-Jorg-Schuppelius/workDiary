<?php
/*
 * Created on   : Tue Dec 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : routes.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

use App\Plugins\SendHelp\Http\Controllers\SendHelpController;
use Illuminate\Support\Facades\Route;

/**
 * Plugin-eigene Routen (SendHelp-Abgleich). Geladen vom
 * {@see \App\Plugins\SendHelp\SendHelpServiceProvider}. Admin-Berechtigung wird
 * im Controller geprüft.
 */
Route::middleware(['web', 'auth', 'access.new'])->group(function (): void {
    Route::get('admin/sendhelp', [SendHelpController::class, 'index'])->name('admin.sendhelp.index');
    Route::post('admin/sendhelp/sync', [SendHelpController::class, 'sync'])->name('admin.sendhelp.sync');
});
