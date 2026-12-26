<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMigrationHandler.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Migration\Contracts;

use App\Models\MailClient\{MailMigrationItem, MailMigrationRun};
use App\Models\Platform\User;
use App\Services\MailClient\Exceptions\MailProviderException;
use App\Services\MailClient\Migration\Dto\{MailMigrationEntry, MailMigrationOutcome};
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Ein Bestand des Umstiegs (Mails, Kontakte, Kalender, Aufgaben, Notizen):
 * liest die Datei in Einträge für die Vorschau und übernimmt einen Eintrag.
 * Nur innerhalb des Umstiegs, kein Erweiterungspunkt.
 */
interface MailMigrationHandler {
    /**
     * @return list<MailMigrationEntry>
     *
     * @throws ValidationException Datei unlesbar, leer oder zu groß
     */
    public function read(User $owner, MailMigrationRun $run, UploadedFile $file): array;

    /**
     * Übernimmt einen Eintrag und prüft dabei die Dublette erneut.
     *
     * @throws MailProviderException Anbieter nicht erreichbar oder Ordner fehlt — der Lauf hält an
     */
    public function import(User $owner, MailMigrationRun $run, MailMigrationItem $item): MailMigrationOutcome;
}
