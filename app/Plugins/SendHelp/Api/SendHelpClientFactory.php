<?php
/*
 * Created on   : Tue Dec 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SendHelpClientFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\SendHelp\Api;

use App\Plugins\SendHelp\SendHelpConfig;
use App\Plugins\Support\PluginOrgContext;

/**
 * Die eine Stelle, die SendHelp-Clients aus den Einstellungen der Organisation
 * baut; `null` heißt gebundene Organisation bzw. Einzelplatz-Konfiguration.
 * Ohne Zugangsdaten liefert sie einen Client, der
 * {@see SendHelpApiClient::isConfigured()} verneint.
 */
class SendHelpClientFactory {
    public function for(?int $organizationId): SendHelpApiClient {
        $config = SendHelpConfig::resolve($organizationId ?? PluginOrgContext::currentId());

        return new SendHelpApiClient($config['api_key'], $config['base_url'], $config['allow_private_network']);
    }

    public function isConfigured(?int $organizationId): bool {
        return $this->for($organizationId)->isConfigured();
    }
}
