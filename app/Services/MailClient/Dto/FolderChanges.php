<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : FolderChanges.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Dto;

/**
 * Eine Seite Änderungen eines Ordners — Ergebnis von `syncFolder()`.
 *
 * - `upserts`: neue oder geänderte Nachrichten (auch nur geänderte Merker).
 * - `removedRemoteIds`: nicht mehr im Ordner (gelöscht oder verschoben;
 *   Graph `@removed`, IMAP verschwundene UID).
 * - `checkpoint`: Fortsetzungspunkt nach dieser Seite, für den Kern
 *   undurchsichtig (nur Skalare und Listen, wird als JSON gespeichert). Der
 *   Kern speichert ihn in derselben Transaktion wie die Seite — scheitert die
 *   Seite, gilt der alte weiter und die Seite kommt erneut. Adapter müssen
 *   eine wiederholte Seite also vertragen.
 * - `isComplete`: die Runde ist fertig, es stehen keine Seiten mehr aus.
 *   false = sofort mit dem neuen Checkpoint weiterlesen.
 * - `checkpointExpired`: der übergebene Checkpoint gilt nicht mehr (Graph 410
 *   bzw. `syncStateNotFound`, IMAP UIDVALIDITY gewechselt). Dann bleiben
 *   `upserts` und `removedRemoteIds` leer; der Kern liest den Ordner ab
 *   `since` neu, ordnet bekannte Nachrichten über den stabilen Schlüssel
 *   wieder zu und entfernt am Ende der Runde, was nicht mehr vorkam.
 * - `uidValidity`: IMAP-UIDVALIDITY des Ordners, sonst null. Weicht sie vom
 *   gespeicherten Wert ab, sind alle bisherigen `remote_id`s des Ordners
 *   ungültig.
 */
final readonly class FolderChanges {
    /**
     * @param  list<RemoteMessageHeader>  $upserts
     * @param  list<string>  $removedRemoteIds
     * @param  array<string, mixed>|null  $checkpoint
     */
    public function __construct(
        public array $upserts = [],
        public array $removedRemoteIds = [],
        public ?array $checkpoint = null,
        public bool $isComplete = true,
        public bool $checkpointExpired = false,
        public ?int $uidValidity = null,
    ) {}
}
