<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : IncomingInvoiceMailTrustController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Finance;

use App\Enums\User\Permission;
use App\Http\Controllers\Controller;
use App\Models\Invoicing\IncomingEInvoice;
use App\Services\Invoicing\Mail\IncomingInvoiceMailTrust;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;

/**
 * Rotes Echtheitsurteil an einer Eingangsrechnung für die Zahlung freigeben
 * (Feature 214, MVP-2096; vier Augen MVP-2098) oder die Bankverbindung der
 * Rechnung als telefonisch geprüft vermerken (MVP-2099). Freigeben darf, wer
 * Zahlungen freigibt; prüfen, wer Bankverbindungen aus Mails prüft.
 */
class IncomingInvoiceMailTrustController extends Controller {
    public function release(Request $request, IncomingEInvoice $incoming, IncomingInvoiceMailTrust $trust): RedirectResponse {
        abort_unless(Gate::allows(Permission::FinancePaymentRelease->value), 403);
        abort_if($incoming->document === null, 404);
        Gate::authorize('view', $incoming->document);
        $data = $request->validate([
            'version' => ['required', 'string', 'size:64'],
            'note' => ['required', 'string', 'max:500'],
        ]);

        return match ($trust->release($incoming, $this->authUser(), (string) $data['version'], trim((string) $data['note']))) {
            IncomingInvoiceMailTrust::STALE => back()->with('error', (string) __('mail_trust.invoice.flash.stale')),
            IncomingInvoiceMailTrust::NOT_HELD => back()->with('error', (string) __('mail_trust.invoice.flash.not_held')),
            IncomingInvoiceMailTrust::SAME_PERSON => back()->with('error', (string) __('mail_trust.invoice.flash.same_person')),
            IncomingInvoiceMailTrust::FIRST_RELEASED => back()->with('success', (string) __('mail_trust.invoice.flash.first_released')),
            default => back()->with('success', (string) __('mail_trust.invoice.flash.released')),
        };
    }

    public function verifyIban(Request $request, IncomingEInvoice $incoming, IncomingInvoiceMailTrust $trust): RedirectResponse {
        abort_unless(Gate::allows(Permission::MailBankDetailsVerify->value), 403);
        abort_if($incoming->document === null, 404);
        Gate::authorize('view', $incoming->document);
        $data = $request->validate(['version' => ['required', 'string', 'size:64']]);

        return match ($trust->verifyIban($incoming, $this->authUser(), (string) $data['version'])) {
            IncomingInvoiceMailTrust::STALE => back()->with('error', (string) __('mail_trust.invoice.flash.stale')),
            IncomingInvoiceMailTrust::NOT_HELD => back()->with('error', (string) __('mail_trust.invoice.flash.not_held')),
            IncomingInvoiceMailTrust::NOT_VERIFIABLE => back()->with('error', (string) __('mail_trust.invoice.flash.not_verifiable')),
            default => back()->with('success', (string) __('mail_trust.invoice.flash.iban_verified')),
        };
    }
}
