<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RemindKnowledgeReadingsCommand.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Console\Commands\Knowledge;

use App\Console\Concerns\IteratesModuleOrganizations;
use App\Models\Platform\Organization;
use App\Services\Knowledge\Pages\KnowledgeReadingReminderService;
use Illuminate\Console\Command;

/**
 * Erinnert an fällige, befristete Pflichtlektüre (Feature 191, MVP-2077) —
 * je Person und Fassung einmal, gebündelt je Lauf.
 */
class RemindKnowledgeReadingsCommand extends Command {
    use IteratesModuleOrganizations;

    protected $signature = 'knowledge-pages:remind-readings {--organization= : Nur diese Organisation (ID)}';

    protected $description = 'Erinnert an fällige Pflichtlektüre mit Frist (einmal je Person und Fassung)';

    public function handle(KnowledgeReadingReminderService $reminders): int {
        $reminded = 0;
        $failures = $this->forEachOrganization(function (Organization $organization) use ($reminders, &$reminded): void {
            $count = $reminders->remind($organization);
            $reminded += $count;
            if ($count > 0) {
                $this->line(sprintf('Organisation #%d: %d Person(en) erinnert.', $organization->id, $count));
            }
        });
        $this->info(sprintf('%d Person(en) an fällige Pflichtlektüre erinnert.', $reminded));

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }
}
