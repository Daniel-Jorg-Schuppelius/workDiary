<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailIntakeFiler.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Mail\Contracts;

use App\Models\Integration\IntegrationInboxItem;
use App\Models\Mail\EmailConnection;
use App\Models\Platform\Organization;
use App\Services\Mail\ParsedMessage;

/**
 * Erweiterungspunkt des Mail-Eingangs (Feature 215, MVP-2061): läuft nach
 * Handlern und Annotatoren mit dem gespeicherten Inbox-Fall und darf ihn auf
 * dem Weg der Ablage von Hand erledigen. Ein Fehler darf den Abruf nicht
 * anhalten — der Fall bleibt dann offen. Registrierung über
 * `Manifest::extensions()`, gelesen über `ModuleExtensions::activeFor()`.
 */
interface MailIntakeFiler {
    public function file(Organization $organization, EmailConnection $connection, ParsedMessage $message, IntegrationInboxItem $item): void;
}
