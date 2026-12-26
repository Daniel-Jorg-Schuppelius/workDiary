<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : IncomingInvoiceRequirementsController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Concerns\AuthorizesOrganizationManagement;
use App\Http\Controllers\Controller;
use App\Models\Invoicing\IncomingEInvoice;
use App\Services\Invoicing\Requirements\IncomingInvoiceRequirements;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Pflichtangaben einer Eingangsrechnung auf Klick prüfen (Feature 208,
 * MVP-2079) — wenn beim Eingang kein Text vorlag. Die Prüfung läuft in der
 * Medien-Warteschlange; das Ergebnis ist ein Hinweis ohne Sperre.
 */
class IncomingInvoiceRequirementsController extends Controller {
    use AuthorizesOrganizationManagement;

    public function check(IncomingEInvoice $incoming, IncomingInvoiceRequirements $requirements): RedirectResponse {
        $this->authorizeBilling();
        abort_if($incoming->document === null, 404);
        Gate::authorize('view', $incoming->document);
        if (! IncomingInvoiceRequirements::applies($incoming)) {
            return back()->with('error', (string) __('invoice_requirements.flash.not_applicable'));
        }
        $requirements->queue($incoming);

        return back()->with('success', (string) __('invoice_requirements.flash.queued'));
    }
}
