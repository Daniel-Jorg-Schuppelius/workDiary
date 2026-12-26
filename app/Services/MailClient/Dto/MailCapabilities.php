<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailCapabilities.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Dto;

/**
 * Was ein Konto beim Anbieter sicher kann. Fehlt eine Fähigkeit, bietet die
 * Oberfläche die Aktion nicht an, und der Adapter lehnt sie mit
 * {@see \App\Services\MailClient\Exceptions\MailCapabilityMissingException} ab.
 *
 * - `canMoveSafely`: Verschieben ohne Datenverlust (Graph immer; IMAP mit MOVE
 *   oder COPY plus UIDPLUS/`UID EXPUNGE`).
 * - `filesSentCopy`: der Anbieter legt Gesendetes selbst ab (Graph); sonst
 *   übernimmt der Kern das über `fileSentCopy()`.
 */
final readonly class MailCapabilities {
    public function __construct(
        public bool $canMoveSafely = false,
        public bool $filesSentCopy = false,
        public bool $supportsCategories = false,
        public bool $supportsAutoReply = false,
        public bool $supportsServerRules = false,
    ) {}
}
