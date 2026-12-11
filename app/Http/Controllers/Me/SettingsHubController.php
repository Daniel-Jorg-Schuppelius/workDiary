<?php
/*
 * Created on   : Thu Dec 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SettingsHubController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Http\Controllers\Me;

use App\Http\Controllers\Controller;
use App\Services\Navigation\SettingsDirectory;
use Illuminate\View\View;

/**
 * Einstellungsseite (Phase 200): ein Ort für Verwaltung, Stammdaten und System.
 * Zeigt nur, was Plan und Recht dem Nutzer öffnen; ohne Eintrag 403.
 */
class SettingsHubController extends Controller {
    public function __construct(private readonly SettingsDirectory $directory) {}

    public function index(): View {
        $groups = $this->directory->groups($this->authUser());
        abort_if($groups === [], 403);

        return view('me.settings-hub', ['groups' => $groups]);
    }
}
