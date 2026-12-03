<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : NothingSent.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Contracts\Integration;

use Throwable;

/**
 * Fehler, der vor dem Senden fällt: Das Fremdsystem hat den Vorgang sicher nicht
 * erhalten. Eine gescheiterte Übertragung gilt dann als „nicht ausgeführt“ und
 * lässt sich ohne Rückfrage erneut senden (MVP-1933).
 */
interface NothingSent extends Throwable {}
