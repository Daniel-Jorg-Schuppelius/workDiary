<?php
/*
 * Created on   : Sun Nov 08 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SevDeskVoucherPdfController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\SevDesk\Http\Controllers;

use App\Models\Finance\AccountingVoucher;
use App\Plugins\SevDesk\Api\SevDeskClientFactory;
use App\Plugins\SevDesk\Services\SevDeskVoucherLinks;
use App\Plugins\Support\MirroredVoucherPdfController;

/** Original-PDF einer gespiegelten sevDesk-Rechnung oder -Gutschrift (MVP-1499, MVP-1504). */
final class SevDeskVoucherPdfController extends MirroredVoucherPdfController {
    public function __construct(private readonly SevDeskClientFactory $clients) {}

    protected function program(): string {
        return 'sevDesk';
    }

    protected function documentId(AccountingVoucher $voucher): ?string {
        return SevDeskVoucherLinks::pdfSource($voucher)[1] ?? null;
    }

    protected function isConfigured(int $organizationId): bool {
        return $this->clients->isConfigured($organizationId);
    }

    protected function fetchPdf(int $organizationId, AccountingVoucher $voucher, string $documentId): ?string {
        $client = $this->clients->for($organizationId);
        $resource = SevDeskVoucherLinks::pdfSource($voucher)[0] ?? null;
        $pdf = $resource === 'CreditNote' ? $client->creditNotePdf($documentId) : $client->invoicePdf($documentId);

        return $pdf['content'] ?? null;
    }
}
