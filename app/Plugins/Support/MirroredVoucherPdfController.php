<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MirroredVoucherPdfController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\Support;

use App\Enums\User\Permission;
use App\Http\Controllers\Controller;
use App\Models\Finance\AccountingVoucher;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Original-PDF eines gespiegelten Belegs (MVP-1499); der Spiegel ist
 * organisationsgescopt. Das Plugin liefert nur Beleg-ID und Abruf.
 */
abstract class MirroredVoucherPdfController extends Controller {
    /** Programmname in den Meldungen. */
    abstract protected function program(): string;

    /** Fremd-ID des Belegs, sonst null (fremdes Plugin, Belegart ohne PDF). */
    abstract protected function documentId(AccountingVoucher $voucher): ?string;

    abstract protected function isConfigured(int $organizationId): bool;

    /** @throws PluginApiException */
    abstract protected function fetchPdf(int $organizationId, AccountingVoucher $voucher, string $documentId): ?string;

    public function __invoke(AccountingVoucher $voucher): Response {
        Gate::authorize(Permission::VoucherViewAny->value);
        $documentId = $this->documentId($voucher);
        $organizationId = (int) $voucher->organization_id;
        abort_if($documentId === null || ! $this->isConfigured($organizationId), 404);

        try {
            $pdf = $this->fetchPdf($organizationId, $voucher, $documentId);
        } catch (PluginApiException) {
            abort(502, (string) __('billing.feed.original_pdf_failed', ['program' => $this->program()]));
        }
        abort_if($pdf === null, 404, (string) __('billing.feed.original_pdf_missing', ['program' => $this->program()]));

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . strtolower($this->program()) . '-' . Str::slug((string) ($voucher->voucher_number ?: $documentId)) . '.pdf"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
