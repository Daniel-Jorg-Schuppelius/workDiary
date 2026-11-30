<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MirroredInvoices.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Finance\ExternalInvoices;

use App\Enums\Billing\DocumentKind;
use App\Enums\Finance\AccountingVoucherState;
use App\Models\Customer\Customer;
use App\Models\Finance\AccountingVoucher;
use App\Models\Integration\ExternalReference;
use App\Support\MorphMap;

/**
 * Leseseite des Belegspiegels `accounting_vouchers` für die direkte Zuordnung
 * extern angelegter Rechnungen: Auswahlliste je Kunde und Empfänger einer
 * Fremd-ID. Für Fakturaprogramme, die über den {@see \App\Services\Finance\Accounting\Vouchers\VoucherMirror}
 * spiegeln; Lexoffice führt einen eigenen Spiegel.
 */
final class MirroredInvoices {
    private const int CANDIDATE_LIMIT = 50;

    /**
     * Festgeschriebene Rechnungen des Kunden, neueste zuerst.
     *
     * @param  DocumentKind|null  $kind  Belegart, wenn der Spiegel des Programms mehr als Rechnungen unter einer ID-Form führt
     * @param  string  $idPrefix  Präfix der Rechnungs-IDs im Spiegel; die Liste nennt die ID ohne ihn
     * @return list<array{external_id: string, number: string|null, date: string|null}>
     */
    public static function candidates(int $organizationId, string $pluginId, int $customerId, ?DocumentKind $kind = null, string $idPrefix = ''): array {
        $query = AccountingVoucher::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('plugin_id', $pluginId)
            ->where('customer_id', $customerId)
            ->whereNotIn('voucher_state', [AccountingVoucherState::Draft->value, AccountingVoucherState::Cancelled->value]);
        if ($kind !== null) {
            $query->where('document_kind', $kind->value);
        }
        if ($idPrefix !== '') {
            $query->whereLikeEscaped('external_id', $idPrefix, 'prefix');
        }

        return array_values($query
            ->orderByDesc('voucher_date')
            ->limit(self::CANDIDATE_LIMIT)
            ->get(['external_id', 'voucher_number', 'voucher_date'])
            ->map(static fn (AccountingVoucher $voucher): array => [
                'external_id' => substr((string) $voucher->external_id, strlen($idPrefix)),
                'number' => $voucher->voucher_number,
                'date' => $voucher->voucher_date?->toDateString(),
            ])
            ->all());
    }

    /** Kunde, dem der Spiegel den Beleg zuordnet; null, wenn er ihn nicht kennt oder keinen Kunden führt. */
    public static function customerId(int $organizationId, string $pluginId, string $mirroredExternalId): ?int {
        $customerId = AccountingVoucher::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('plugin_id', $pluginId)
            ->where('external_id', $mirroredExternalId)
            ->value('customer_id');

        return $customerId !== null ? (int) $customerId : null;
    }

    /**
     * Kunde hinter einem Kontakt des Fremdsystems, nach der Regel des Spiegels
     * ({@see \App\Services\Finance\Accounting\Vouchers\VoucherMirror}): für Rechnungen, die der Spiegel nicht
     * oder ohne Kunden führt.
     *
     * @param  list<string>  $types  Referenzarten, unter denen das Programm Kunden verknüpft
     */
    public static function customerForContact(int $organizationId, string $pluginId, string $contactExternalId, array $types = [ExternalReference::TYPE_CONTACT]): ?int {
        $contactExternalId = trim($contactExternalId);
        if ($contactExternalId === '') {
            return null;
        }
        $reference = ExternalReference::query()
            ->forPlugin($organizationId, $pluginId)
            ->whereIn('external_type', $types)
            ->forExternalId($contactExternalId)
            ->orderBy('id')
            ->get(['id', 'referenceable_type', 'referenceable_id'])
            ->first(static fn (ExternalReference $reference): bool => MorphMap::is($reference->referenceable_type, Customer::class));

        return $reference !== null ? (int) $reference->referenceable_id : null;
    }
}
