<?php
/*
 * Created on   : Tue Dec 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SendHelpSyncService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\SendHelp\Services;

use App\Models\Platform\Organization;
use App\Plugins\SendHelp\SendHelpConfig;

/**
 * Ein ganzer Abgleich mit SendHelp, für den geplanten Lauf und für „Jetzt
 * abgleichen“ auf der Verwaltungsseite. Die Reihenfolge trägt: erst die
 * Kunden, damit eine Zeit schon auf den frisch verknüpften Kunden trifft, dann
 * Zeiten und Meldungen, zum Schluss die Termine in beide Richtungen.
 * Abgeschaltete Teile fehlen im Ergebnis.
 */
class SendHelpSyncService {
    public const string CUSTOMERS = 'customers';

    public const string TIMES = 'times';

    public const string REPORTS = 'reports';

    public const string PUBLISHED = 'published';

    public const string APPOINTMENTS = 'appointments';

    public function __construct(
        private readonly SendHelpCustomerPushService $customers,
        private readonly SendHelpImportService $times,
        private readonly SendHelpReportImportService $reports,
        private readonly SendHelpCalendarPublishService $calendar,
        private readonly SendHelpCalendarImportService $appointments,
    ) {}

    /**
     * @return array<string, array<string, int|string>> Teil → Zähler, bei einem Fehler zusätzlich `error`
     */
    public function run(Organization $organization): array {
        $config = SendHelpConfig::resolve((int) $organization->id);
        $result = [];

        if ($config['push_customers']) {
            $result[self::CUSTOMERS] = $this->customers->push($organization);
        }
        $result[self::TIMES] = $this->times->importFromApi($organization, $config);
        if ($config['import_reports']) {
            $result[self::REPORTS] = $this->reports->run($organization);
        }
        if ($config['publish_calendar']) {
            $result[self::PUBLISHED] = $this->calendar->publish($organization);
        }
        if ($config['import_calendar']) {
            $result[self::APPOINTMENTS] = $this->appointments->run($organization);
        }

        return $result;
    }

    /**
     * Der erste Fehler eines Laufs, für die Meldung auf der Seite.
     *
     * @param  array<string, array<string, int|string>>  $result
     */
    public static function firstError(array $result): ?string {
        foreach ($result as $part) {
            if (isset($part['error'])) {
                return (string) $part['error'];
            }
        }

        return null;
    }
}
