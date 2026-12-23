<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SyncWindow.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Dto;

use Carbon\CarbonImmutable;

/**
 * Auftrag an `syncFolder()` für genau eine Seite.
 *
 * - `checkpoint`: der zuletzt gespeicherte Fortsetzungspunkt aus
 *   {@see FolderChanges::$checkpoint}; null = Erstabgleich bzw. Neuabgleich
 *   nach abgelaufenem Checkpoint.
 * - `since`: untere Grenze des Erst- bzw. Neuabgleichs (Empfangsdatum); ältere
 *   Nachrichten lädt nur ein ausdrückliches Nachladen. Mit Checkpoint ohne
 *   Bedeutung.
 * - `pageSize`: höchstens so viele Nachrichten je Seite.
 */
final readonly class SyncWindow {
    /** @param  array<string, mixed>|null  $checkpoint */
    public function __construct(
        public ?array $checkpoint,
        public ?CarbonImmutable $since,
        public int $pageSize,
    ) {}
}
