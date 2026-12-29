<?php
/*
 * Created on   : Tue Dec 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SendHelpGroupBooker.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\SendHelp\Services;

use App\Plugins\SendHelp\SendHelpPlugin;
use App\Plugins\Support\MatchingTimeGroupBooker;

/**
 * Bindet die gruppierten SendHelp-Zeiten an die universelle Zuordnungs-Inbox
 * (gemeinsame Mechanik: {@see MatchingTimeGroupBooker}).
 */
class SendHelpGroupBooker extends MatchingTimeGroupBooker {
    public function pluginId(): string {
        return 'sendhelp';
    }

    public function __construct(SendHelpImportService $service) {
        parent::__construct($service);
    }

    protected function bookerPluginId(): string {
        return SendHelpPlugin::ID;
    }
}
