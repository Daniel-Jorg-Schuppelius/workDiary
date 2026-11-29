<?php
/*
 * Created on   : Sun Nov 08 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : EasybillVoucherPdfController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\Easybill\Http\Controllers;

use App\Models\Finance\AccountingVoucher;
use App\Plugins\Easybill\Api\EasybillClientFactory;
use App\Plugins\Easybill\Services\EasybillVoucherLinks;
use App\Plugins\Support\MirroredVoucherPdfController;

/** Original-PDF eines gespiegelten easybill-Dokuments (MVP-1499). */
final class EasybillVoucherPdfController extends MirroredVoucherPdfController {
    public function __construct(private readonly EasybillClientFactory $clients) {}

    protected function program(): string {
        return 'easybill';
    }

    protected function documentId(AccountingVoucher $voucher): ?string {
        return EasybillVoucherLinks::documentId($voucher);
    }

    protected function isConfigured(int $organizationId): bool {
        return $this->clients->isConfigured($organizationId);
    }

    protected function fetchPdf(int $organizationId, AccountingVoucher $voucher, string $documentId): ?string {
        return $this->clients->for($organizationId)->downloadPdf($documentId);
    }
}
