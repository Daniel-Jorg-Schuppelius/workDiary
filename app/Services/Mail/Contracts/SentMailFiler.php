<?php
/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SentMailFiler.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Mail\Contracts;

use App\Models\Mail\EmailConnection;
use App\Models\Platform\Organization;
use App\Services\Mail\ParsedMessage;

/**
 * Erweiterungspunkt für den Gesendet-Ordner eines Postfachs (MVP-2109): eine
 * selbst verschickte Mail als ausgehende Korrespondenz ablegen. Ohne Inbox-Fall
 * und ohne Echtheitsprüfung — der Absender ist das eigene Postfach. true, wenn
 * abgelegt; eine schon abgelegte Mail legt er nicht noch einmal ab.
 * Registrierung über `Manifest::extensions()`, gelesen über `ModuleExtensions::activeFor()`.
 */
interface SentMailFiler {
    public function fileSent(Organization $organization, EmailConnection $connection, ParsedMessage $message): bool;
}
