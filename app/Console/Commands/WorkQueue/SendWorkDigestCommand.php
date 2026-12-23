<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SendWorkDigestCommand.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Console\Commands\WorkQueue;

use App\Console\Concerns\IteratesOrganizations;
use App\Models\Platform\{Organization, User};
use App\Services\WorkQueue\Digest\WorkDigest;
use Illuminate\Console\Command;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

/**
 * Tageskurzfassung des Arbeitsvorrats (Feature 179, MVP-2057). Läuft alle
 * 15 Minuten; je Person zählt deren Ortszeit und Versandzeit, das Versandbuch
 * verhindert einen zweiten Versand am selben Ortstag. Der Arbeitsvorrat ist
 * Plattform — Quellen abgeschalteter Module filtert der Sammler.
 */
class SendWorkDigestCommand extends Command {
    use IteratesOrganizations;

    protected $signature = 'work-queue:send-digests ' . self::ORGANIZATION_OPTION;

    protected $description = 'Versendet die fällige Tageskurzfassung des Arbeitsvorrats an Personen, die sie eingeschaltet haben (Feature 179)';

    public function handle(WorkDigest $digest): int {
        $failures = $this->forEachOrganization(function (Organization $organization) use ($digest): void {
            // Konsole ohne Spatie-Team-Kontext — ohne ihn fänden die Rechteprüfungen der Quellen keine Org-Rollen.
            $registrar = app(PermissionRegistrar::class);
            $previousTeam = $registrar->getPermissionsTeamId();
            $registrar->setPermissionsTeamId($organization->id);
            $sent = 0;

            try {
                User::query()
                    ->where('organization_id', $organization->id)
                    ->whereNull('deactivated_at')
                    ->whereNull('customer_id')
                    ->whereNotNull('email')
                    ->whereNotNull('preferences')
                    ->chunkById(200, function ($users) use ($digest, $organization, &$sent): void {
                        foreach ($users as $user) {
                            if (! WorkDigest::enabledFor($user)) {
                                continue;
                            }
                            try {
                                $sent += $digest->sendIfDue($user, $organization) ? 1 : 0;
                            } catch (Throwable $e) {
                                // Eine Person darf den Lauf der Organisation nicht kippen.
                                report($e);
                            }
                        }
                    });
            } finally {
                $registrar->setPermissionsTeamId($previousTeam);
            }

            if ($sent > 0) {
                $this->line("Organisation #{$organization->id}: {$sent} Tageskurzfassungen versendet.");
            }
        });
        $digest->prune();

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }
}
