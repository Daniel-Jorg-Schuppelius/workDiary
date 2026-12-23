<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailClientPruneDraftUploadsCommand.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Console\Commands\MailClient;

use App\Modules\Attributes\RunsWhenModuleInactive;
use App\Services\MailClient\Compose\MailDraftFiles;
use CommonToolkit\Helper\Data\NumberHelper;
use Illuminate\Console\Command;

/**
 * Räumt hochgeladene Entwurfsanhänge ohne Entwurf ab (Feature 209, MVP-2040):
 * Dateien, deren Entwurf über das Konto mitgelöscht wurde, und Uploads, deren
 * Speichern abbrach. Die Schonfrist schützt ein Speichern, das gerade läuft.
 */
#[RunsWhenModuleInactive('Löschung: Entwurfsdateien ohne Entwurf sind wertlos und werden auch bei abgeschaltetem Modul entfernt (Datensparsamkeit).')]
final class MailClientPruneDraftUploadsCommand extends Command {
    private const int GRACE_HOURS = 24;

    protected $signature = 'mailclient:prune-draft-uploads {--organization= : Nur diese Organisation (ID)}';

    protected $description = 'Verwaiste Anhänge von Mailclient-Entwürfen löschen (älter als 24 Stunden)';

    public function handle(MailDraftFiles $files): int {
        $before = now()->subHours(self::GRACE_HOURS);
        $only = NumberHelper::toIntOrNull($this->option('organization'));
        $deleted = 0;

        foreach ($files->organizationIds() as $organizationId) {
            if ($only === null || $organizationId === $only) {
                $deleted += $files->pruneOrphans($organizationId, $before);
            }
        }

        $this->info(sprintf('%d verwaiste Entwurfsanhänge gelöscht.', $deleted));

        return self::SUCCESS;
    }
}
