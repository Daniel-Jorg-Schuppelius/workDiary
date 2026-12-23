<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CheckIncomingInvoiceRequirementsJob.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Jobs\Invoicing;

use App\Models\Invoicing\IncomingEInvoice;
use App\Services\Invoicing\Requirements\IncomingInvoiceRequirements;
use App\Support\OrganizationContext;
use DateTimeInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\{ShouldBeUniqueUntilProcessing, ShouldQueue};
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Throwable;

/**
 * Pflichtangaben einer Eingangsrechnung prüfen (Feature 208, MVP-2079), wenn
 * der Eingang keinen Text hatte oder das Dokument eine neue Fassung bekam.
 *
 * In der Medien-Warteschlange wie die Seitenarbeit: OCR gehört nie in den
 * Request. Was an der Datei scheitert, scheitert beim zweiten Mal genauso.
 */
final class CheckIncomingInvoiceRequirementsJob implements ShouldBeUniqueUntilProcessing, ShouldQueue {
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $timeout = 1800;

    public int $tries = 1;

    public int $uniqueFor = 3600;

    public function __construct(
        public readonly int $incomingId,
        public readonly int $organizationId = 0,
    ) {
        $this->onQueue('media');

        if (! app()->runningUnitTests()) {
            $this->onConnection('media');
        }
    }

    public function uniqueId(): string {
        return (string) $this->incomingId;
    }

    public function retryUntil(): DateTimeInterface {
        return now()->addHours(12);
    }

    public function handle(IncomingInvoiceRequirements $requirements): void {
        $incoming = $this->incoming();
        if ($incoming === null || $incoming->organization === null) {
            return;
        }

        OrganizationContext::run($incoming->organization, static fn () => $requirements->run($incoming));
    }

    public function failed(?Throwable $e): void {
        $incoming = $this->incoming();
        if ($incoming !== null) {
            app(IncomingInvoiceRequirements::class)->markFailed($incoming);
        }
    }

    private function incoming(): ?IncomingEInvoice {
        // Ohne Global Scopes: der Worker hat keine gebundene Organisation.
        return IncomingEInvoice::query()->withoutGlobalScopes()->find($this->incomingId);
    }
}
