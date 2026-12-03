<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : UnsafeTargetException.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Exceptions;

use App\Contracts\Integration\NothingSent;
use RuntimeException;

/** Die Adressprüfung ({@see \App\Support\UrlSafety}) hat das Ziel abgewiesen, bevor eine Verbindung entstand. */
final class UnsafeTargetException extends RuntimeException implements NothingSent {}
