<?php
/*
 * Created on   : Tue Dec 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SendHelpCalendarConnection.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\SendHelp\Services;

use App\Plugins\Support\Calendar\RemoteCalendarConnection;

/**
 * SendHelp hat je Organisation genau eine Anbindung, sie steht in den
 * Plugin-Einstellungen. Eine eigene Verbindungszeile gibt es deshalb nicht;
 * ob die Gegenstelle antwortet, zeigt der Health-Check des Plugins.
 */
final class SendHelpCalendarConnection implements RemoteCalendarConnection {
    public function __construct(private readonly int $organizationId) {}

    public function organizationId(): int {
        return $this->organizationId;
    }

    public function markPublished(): void {}

    public function recordConnectionFailure(string $error): void {}

    public function recordConnectionSuccess(): void {}
}
