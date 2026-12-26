<?php
/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RelocatesMailboxMessages.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Mail\Contracts;

use App\Models\Mail\EmailConnection;
use App\Services\Mail\Dto\MailboxLocation;

/**
 * Zusatzfähigkeit eines {@see \App\Services\Mail\MailboxGateway} (Feature 215,
 * MVP-2110): eine verarbeitete Nachricht in einen anderen Ordner verschieben,
 * etwa in den Ordner der zuständigen Person nach der automatischen Ablage
 * und beim Zurücknehmen wieder zurück. Getrennt vom Gateway, damit
 * Transporte und Test-Doubles ohne diese Fähigkeit unverändert bleiben.
 */
interface RelocatesMailboxMessages {
    /**
     * Verschiebt die Nachricht aus `$from` nach `$folder` (Pfad mit `/`) und
     * legt den Ordner bei Bedarf an; danach gilt sie als gelesen. null, wenn
     * sie nicht mehr zu finden ist oder der Server das Verschieben ablehnt.
     *
     * @throws \App\Exceptions\MailboxUnavailableException
     */
    public function relocate(EmailConnection $connection, MailboxLocation $from, string $folder): ?MailboxLocation;
}
