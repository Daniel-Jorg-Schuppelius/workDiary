<?php
/*
 * Created on   : Tue Nov 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : LexofficeTimeVouchers.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\Lexoffice\Services;

use App\Models\Customer\Customer;
use App\Models\Integration\ExternalReference;
use App\Plugins\Lexoffice\LexofficePlugin;
use App\Plugins\Lexoffice\Models\LexofficeTimeVoucher;
use App\Services\Invoicing\Contracts\TimeVoucherSource;
use Carbon\CarbonImmutable;

/** Lexoffice-Zeitbelege eines Kunden mit ihrem Leistungszeitraum (MVP-1734). */
final class LexofficeTimeVouchers implements TimeVoucherSource {
    public function timeVouchers(Customer $customer): array {
        $found = [];
        // Der Kunde steht am Belegdatensatz, die Referenz hängt an ihm (MVP-1856); offene Belege tragen noch keine.
        $vouchers = LexofficeTimeVoucher::query()->forCustomer($customer)->whereNotNull('completed_at')->get()->keyBy('id');
        $references = ExternalReference::query()
            ->forPlugin((int) $customer->organization_id, LexofficePlugin::ID, LexofficePlugin::EXT_TYPE_VOUCHER)
            ->forReferenceableType(LexofficeTimeVoucher::class)
            ->whereIn('referenceable_id', $vouchers->keys()->all())
            ->orderBy('id')
            ->get();
        foreach ($references as $reference) {
            $voucher = $vouchers->get($reference->referenceable_id);
            // Bestand vor MVP-1723 ohne lesbaren Zeitraum bleibt außen vor, wie bisher.
            if ($voucher === null || $voucher->service_starts_on === null || $voucher->service_ends_on === null) {
                continue;
            }
            $found[] = [
                'reference' => $reference,
                'label' => "Lexoffice-Zeitbeleg #{$reference->id}",
                'from' => CarbonImmutable::parse($voucher->service_starts_on)->startOfDay(),
                'to' => CarbonImmutable::parse($voucher->service_ends_on)->endOfDay(),
            ];
        }

        return $found;
    }
}
