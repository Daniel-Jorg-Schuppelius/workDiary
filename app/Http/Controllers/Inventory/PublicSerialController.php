<?php
/*
 * Created on   : Fri Jun 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PublicSerialController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Platform\Organization;
use App\Models\Shipping\ShipmentParcel;
use App\Services\Inventory\{SerialPassportService, SerialService};
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Öffentlicher Geräte-Pass (Feature 047/048, E2). Erlaubt eine Echtheits-/
 * Statusprüfung per Seriennummer OHNE Anmeldung – pro Organisation ausdrücklich
 * freizuschalten (`settings.serial_passport_enabled` + geheimer Token in der URL,
 * gespeichert nur als Abdruck — siehe SerialPassportService),
 * rate-limitiert und bewusst OHNE personenbezogene Daten (kein Kunde). Verhindert
 * Aufzählung durch unbekannten Token (404) und Drosselung.
 */
class PublicSerialController extends Controller {
    public function __construct(
        private readonly SerialService $serials,
        private readonly SerialPassportService $passports,
    ) {}

    public function show(string $token, Request $request): View {
        // Public-Route ohne Auth: die Auflösung (inkl. Freischaltung) liegt
        // vollständig im Dienst, damit es nur einen Weg vom Token zur Org gibt.
        $org = $this->passports->resolve($token);
        abort_unless($org instanceof Organization, 404);

        $serialNo = $request->string('serial')->toString();
        // Eine Nummer kann es bei mehreren Artikeln geben (MVP-1898): dann zeigt der Pass jeden Treffer mit seinem Artikel.
        $matches = [];
        foreach ($serialNo !== '' ? $this->serials->matches($org->id, $serialNo) : [] as $serial) {
            $parcel = $serial->parcels()->first();
            $matches[] = [
                'serial' => $serial,
                // Packstück „x von n“ (MVP-900) — ohne Sendungsnummer, die verriete den Empfangsort.
                'parcel' => $parcel,
                'parcelCount' => $parcel !== null ? ShipmentParcel::query()->where('stock_delivery_id', $parcel->stock_delivery_id)->count() : null,
            ];
        }

        return view('public.serial-passport', [
            'token' => $token,
            'query' => $serialNo,
            'matches' => $matches,
            'searched' => $serialNo !== '',
            'orgName' => $org->name,
        ]);
    }
}
