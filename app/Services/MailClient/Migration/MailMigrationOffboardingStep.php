<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMigrationOffboardingStep.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Migration;

use App\Models\MailClient\MailMigrationRun;
use App\Models\Platform\User;
use App\Services\Org\Contracts\OffboardingStep;

/**
 * Austritt (Feature 209, MVP-2091): Umstiegsläufe dienen nur ihrer Person —
 * Vorschau und Rohdateien entfallen. Was übernommen wurde, folgt den Regeln
 * seines Bereichs (Postfach, Adressbuch, Kalender, Notizen). Blockiert nie,
 * idempotent.
 */
final class MailMigrationOffboardingStep implements OffboardingStep {
    public function __construct(private readonly MailMigrationService $migrations) {}

    public function blockers(User $member): array {
        return [];
    }

    public function onExit(User $member): void {
        MailMigrationRun::query()->withoutGlobalScopes()
            ->where('owner_user_id', $member->getKey())
            ->lazyById()
            ->each(fn (MailMigrationRun $run) => $this->migrations->discard($run));
    }
}
