<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailToneSettingsController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Mail;

use App\Http\Controllers\Concerns\{AuthorizesOrganizationManagement, ResolvesCurrentOrganization};
use App\Http\Controllers\Controller;
use App\Services\Mail\Tone\MailToneAnnotator;
use App\Settings\{SettingScope, SettingsRegistry};
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\View\View;

/** Schalter der Ton-Ampel eingehender Mails je Organisation (Feature 216, MVP-2065). */
class MailToneSettingsController extends Controller {
    use AuthorizesOrganizationManagement;
    use ResolvesCurrentOrganization;

    public function edit(SettingsRegistry $settings): View {
        $this->admin();

        return view('admin.mail._tone_dialog', [
            'enabled' => (bool) $settings->effective(MailToneAnnotator::SETTING, $this->currentOrganization())->value,
        ]);
    }

    public function update(Request $request, SettingsRegistry $settings): RedirectResponse {
        $admin = $this->admin();
        $data = $request->validate(['enabled' => ['required', 'boolean']]);

        $settings->set(MailToneAnnotator::SETTING, (bool) $data['enabled'], SettingScope::Organization, $this->currentOrganization(), (int) $admin->id);

        return back()->with('success', __('mail_tone.flash.saved'));
    }
}
