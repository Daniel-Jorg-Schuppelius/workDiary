<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailRecipientController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\MailClient;

use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Models\Contacts\AddressBookContact;
use App\Models\MailClient\{MailAccount, MailMessage};
use App\Services\MailClient\MailAccountAccess;
use App\Services\MailClient\Recipients\MailRecipientSuggestions;
use Illuminate\Contracts\View\View;
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\Gate;

/**
 * Empfänger im Verfassen-Dialog (MVP-2086): Vorschläge je Person, ohne
 * gemeinsamen Cache und mit `no-store`, damit kein Zwischenspeicher sie
 * weitergibt; dazu „Absender als Kontakt speichern“ aus einer Nachricht.
 */
class MailRecipientController extends Controller {
    use ResolvesCurrentOrganization;

    public function search(Request $request, MailRecipientSuggestions $suggestions): JsonResponse {
        Gate::authorize('viewAny', MailAccount::class);
        $request->validate(['q' => ['nullable', 'string', 'max:120']]);

        return response()
            ->json(['items' => $suggestions->search($this->authUser(), $this->currentOrganization()->id, $request->string('q')->value())])
            ->header('Cache-Control', 'no-store, private');
    }

    /**
     * Kontaktdialog mit Name und Adresse des Absenders vorbelegt — ins
     * persönliche Adressbuch, nie automatisch in die Stammdaten.
     */
    public function contact(MailMessage $message, MailAccountAccess $access): View {
        Gate::authorize('viewAny', MailAccount::class);
        Gate::authorize('create', AddressBookContact::class);
        abort_unless($message->remote_deleted_at === null && $access->allowsMessage($this->authUser(), $message), 404);

        $contact = new AddressBookContact(['contact_name' => $message->from_name, 'email' => $message->from_address]);
        $contact->syncContactName();

        return view('address-book._form_dialog', ['contact' => $contact]);
    }
}
