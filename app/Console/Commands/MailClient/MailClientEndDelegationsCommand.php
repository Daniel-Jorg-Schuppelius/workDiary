<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailClientEndDelegationsCommand.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Console\Commands\MailClient;

use App\Modules\Attributes\RunsWhenModuleInactive;
use App\Services\MailClient\Delegation\MailDelegations;
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\NumberHelper;
use Illuminate\Console\Command;

/**
 * Beendet abgelaufene Postfach- und Kalendervertretungen (Feature 209, MVP-2089):
 * Zuweisungen und Anmeldung der Vertretung werden frei, die Zeile verschwindet.
 */
#[RunsWhenModuleInactive('Sicherheit: abgelaufene Vertretungen geben Zuweisungen und Anmeldung auch bei abgeschaltetem Modul frei.')]
final class MailClientEndDelegationsCommand extends Command {
    protected $signature = 'mailclient:end-delegations {--organization= : Nur diese Organisation (ID)}';

    protected $description = 'Mailclient: abgelaufene Postfach- und Kalendervertretungen beenden';

    public function handle(MailDelegations $delegations): int {
        $ended = $delegations->endExpired(CarbonImmutable::now(), NumberHelper::toIntOrNull($this->option('organization')));
        $this->info(sprintf('%d Postfach- und %d Kalendervertretungen beendet.', $ended['mail'], $ended['calendar']));

        return self::SUCCESS;
    }
}
