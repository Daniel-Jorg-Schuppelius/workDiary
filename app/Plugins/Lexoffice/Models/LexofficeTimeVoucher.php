<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : LexofficeTimeVoucher.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\Lexoffice\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Customer\Customer;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Support\Carbon;

/**
 * Ein Beleg aus Zeiten eines Kunden in Lexoffice (MVP-1856). Die
 * Fremdreferenz (`external_type = voucher`) hängt an diesem Datensatz, nicht
 * am Kunden — `extref_unique` trägt je Ziel nur eine. Angelegt vor dem
 * API-Aufruf; ohne `completed_at` ist der Beleg offen und wird vor dem
 * nächsten abgeschlossen ({@see \App\Plugins\Lexoffice\LexofficePlugin::exportCustomerTime()}).
 *
 * @property int $id
 * @property int $organization_id
 * @property int $customer_id
 * @property string|null $voucher_number im Bestand vor MVP-1723 unbekannt
 * @property Carbon|null $service_starts_on
 * @property Carbon|null $service_ends_on
 * @property string|null $external_id Beleg-ID in Lexoffice; leer, solange die Antwort aussteht
 * @property list<int>|null $time_entry_ids gesendete Zeiten
 * @property list<int>|null $shortfall_ids aufgefüllte Soll-Befunde
 * @property Carbon|null $completed_at Referenz angelegt, Zeiten und Befunde markiert
 * @property Carbon|null $created_at
 */
class LexofficeTimeVoucher extends Model {
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id', 'customer_id', 'voucher_number', 'service_starts_on', 'service_ends_on',
        'external_id', 'time_entry_ids', 'shortfall_ids', 'completed_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'service_starts_on' => 'date',
        'service_ends_on' => 'date',
        'time_entry_ids' => 'array',
        'shortfall_ids' => 'array',
        'completed_at' => 'datetime',
    ];

    /**
     * Belege eines Kunden, ohne globale Scopes mit ausdrücklicher Organisation
     * (wie `ExternalReference::forPlugin()`).
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function forCustomer(Builder $query, Customer $customer): void {
        $query->withoutGlobalScopes()
            ->where('organization_id', $customer->organization_id)
            ->where('customer_id', $customer->getKey());
    }
}
