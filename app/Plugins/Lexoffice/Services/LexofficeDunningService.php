<?php
/*
 * Created on   : Fri Jun 26 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : LexofficeDunningService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Plugins\Lexoffice\Services;

use APIToolkit\Entities\ID;
use APIToolkit\Exceptions\ApiException;
use App\Models\Integration\ExternalReference;
use App\Plugins\Lexoffice\Api\LexofficeClientFactory;
use App\Plugins\Lexoffice\LexofficePlugin;
use App\Plugins\Lexoffice\Models\LexofficeVoucher;
use App\Support\Tz;
use Lexoffice\API\Endpoints\Documents\{DunningsEndpoint, InvoicesEndpoint};
use Lexoffice\Entities\Documents\Dunnings\Dunning;
use RuntimeException;

/**
 * Mahnung-Anbindung an Lexoffice (Feature 045).
 *
 * Quelle ist eine ÜBERFÄLLIGE (bereits synchronisierte) Lexoffice-Rechnung
 * ({@see LexofficeVoucher} vom Typ Rechnung). Eine Mahnung entsteht in Lexoffice
 * als Folgebeleg einer Vorgänger-Rechnung: `POST /v1/dunnings?precedingSalesVoucherId={id}`.
 * Der Body wird aus der geladenen Rechnung abgeleitet (Adresse/Positionen).
 *
 * Rechnung und Mahnung über die Beleg-Endpunkte des SDK mit einem Client.
 */
class LexofficeDunningService {
    public const string EXT_TYPE_DUNNING = 'dunning';

    /** Lexoffice-voucherType-Werte für Verkaufsrechnungen. */
    private const array INVOICE_TYPES = VoucherTypes::SALES_INVOICES;

    /**
     * Erstellt eine Lexoffice-Mahnung zur überfälligen Rechnung.
     *
     * @throws RuntimeException Bei fehlender Konfiguration, falschem Belegtyp
     *                          oder API-Fehler.
     */
    public function push(LexofficeVoucher $voucher): ExternalReference {
        $client = app(LexofficeClientFactory::class)->for($voucher->organization_id);

        if (! in_array((string) $voucher->voucher_type, self::INVOICE_TYPES, true)) {
            throw new RuntimeException((string) __('lexoffice::finance.error.lexoffice_dunning_not_invoice'));
        }

        $precedingId = (string) $voucher->external_id;

        // Vorgänger-Rechnung laden (Adresse/Positionen für den Mahnungs-Body).
        try {
            $invoice = (new InvoicesEndpoint($client))->get(new ID($precedingId))->toArray();
        } catch (ApiException $e) {
            throw new RuntimeException(sprintf('Lexoffice invoice fetch failed: HTTP %d', $e->getCode()), 0, $e);
        }

        $payload = [
            'voucherDate' => Tz::now()->format('Y-m-d\TH:i:s.vP'),
            'address' => $invoice['address'] ?? [],
            'lineItems' => $invoice['lineItems'] ?? [],
            'totalPrice' => ['currency' => (string) data_get($invoice, 'totalPrice.currency', 'EUR')],
            'taxConditions' => $invoice['taxConditions'] ?? ['taxType' => 'net'],
            'title' => (string) __('Mahnung'),
        ];

        try {
            $body = (new DunningsEndpoint($client))->create(Dunning::fromArray($payload), new ID($precedingId))->toArray();
        } catch (ApiException $e) {
            throw new RuntimeException(sprintf(
                'Lexoffice dunning failed: HTTP %d %s',
                $e->getCode(),
                mb_substr((string) $e->getContent(), 0, 500),
            ), 0, $e);
        }

        $externalId = (string) ($body['id'] ?? '');
        if ($externalId === '') {
            throw new RuntimeException('Lexoffice dunning returned no id.');
        }

        $payload = ['lexoffice_id' => $externalId, 'preceding_invoice_id' => $precedingId] + $body;
        // Je Rechnung eine Referenz (`extref_unique`): eine weitere Mahnstufe rückt nach, die früheren IDs bleiben
        // in `previous_ids` — sonst scheiterte das Speichern, nachdem Lexoffice die Mahnung angelegt hat (MVP-1858).
        $existing = $this->reference($voucher);
        if ($existing instanceof ExternalReference) {
            $previous = array_values(array_filter((array) ($existing->payload['previous_ids'] ?? []), is_string(...)));
            $previous[] = (string) $existing->external_id;
            $existing->forceFill(['external_id' => $externalId, 'payload' => $payload + ['previous_ids' => $previous], 'synced_at' => now()])->save();

            return $existing;
        }

        return ExternalReference::create([
            'organization_id' => $voucher->organization_id,
            'plugin_id' => LexofficePlugin::ID,
            'external_type' => self::EXT_TYPE_DUNNING,
            'referenceable_type' => $voucher->getMorphClass(),
            'referenceable_id' => $voucher->getKey(),
            'external_id' => $externalId,
            'payload' => $payload,
            'synced_at' => now(),
        ]);
    }

    /**
     * Die ExternalReference der Mahnung zu einer Rechnung.
     */
    public function reference(LexofficeVoucher $voucher): ?ExternalReference {
        return ExternalReference::query()
            ->forPlugin($voucher->organization_id, LexofficePlugin::ID, self::EXT_TYPE_DUNNING)
            ->forReferenceable($voucher)
            ->first();
    }
}
