<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PluginTargetBlockedException.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\Support;

use App\Contracts\Integration\NothingSent;

/** Der Zielhost löst auf eine interne Adresse auf; der Client hat nichts gesendet. */
final class PluginTargetBlockedException extends PluginApiException implements NothingSent {}
