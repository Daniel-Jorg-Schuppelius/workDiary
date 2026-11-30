<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : IncomingInvoicesCleanupCommand.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Console\Commands\Invoicing;

use App\Console\Concerns\IteratesOrganizations;
use App\Models\Platform\Organization;
use App\Services\Invoicing\Retention\IncomingInvoiceCleanup;
use Illuminate\Console\Command;

/**
 * Rechnungseingang: leert den Text der Herkunfts-Mail entschiedener Belege nach
 * der Frist und löscht gemerkte „keine Rechnung“-Dateien, die seit der Frist
 * niemand mehr geschickt hat. Die Belege selbst bleiben. Betreff, Absendername
 * und Anhangsnamen verschwinden nach derselben Frist aus dem Audit-Protokoll —
 * auch bei gelöschten Eingängen, dort ab der letzten Protokollzeile.
 */
class IncomingInvoicesCleanupCommand extends Command {
    use IteratesOrganizations;

    protected $signature = 'incoming-invoices:cleanup ' . self::ORGANIZATION_OPTION;

    protected $description = 'Leert abgelaufene Mailtexte des Rechnungseingangs und löscht gemerkte Dateien ohne Treffer.';

    public function handle(IncomingInvoiceCleanup $cleanup): int {
        $failures = $this->forEachOrganization(function (Organization $org) use ($cleanup): void {
            $mails = $cleanup->clearExpiredMailTexts($org);
            $audited = $cleanup->redactClearedMailAudit($org);
            $files = $cleanup->deleteStaleDismissedFiles($org);
            if ($mails > 0 || $audited > 0 || $files > 0) {
                $this->line("Organisation #{$org->id}: {$mails} Mailtexte geleert, Protokoll von {$audited} Belegen bereinigt, {$files} gemerkte Dateien gelöscht.");
            }
        });

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }
}
