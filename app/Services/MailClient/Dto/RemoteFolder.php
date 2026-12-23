<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RemoteFolder.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Dto;

use App\Enums\MailClient\MailFolderRole;

/**
 * Ordner beim Anbieter, Ergebnis von `listFolders()`.
 *
 * `remoteId` ist je Konto eindeutig und stabil (Graph: Ordner-ID, IMAP: voller
 * Pfad im Rohformat des Servers). `path` ist die lesbare, dekodierte Form
 * (modifiziertes UTF-7 aufgelöst), `parentRemoteId` die Kennung des
 * Elternordners oder null auf oberster Ebene. Nicht auswählbare Ordner
 * (IMAP `\Noselect`) werden angezeigt, aber nie abgeglichen.
 */
final readonly class RemoteFolder {
    public function __construct(
        public string $remoteId,
        public string $name,
        public string $path,
        public MailFolderRole $role = MailFolderRole::Custom,
        public ?string $parentRemoteId = null,
        public bool $isSelectable = true,
    ) {}
}
