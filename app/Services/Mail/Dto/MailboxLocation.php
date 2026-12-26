<?php
/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailboxLocation.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Mail\Dto;

/**
 * Wo eine Nachricht auf dem Server liegt (Feature 215, MVP-2110): Ordnerpfad
 * mit `/`, die Message-ID und, je Transport, die UID (IMAP) bzw. die Kennung
 * (Graph). Graph vergibt beim Verschieben eine neue Kennung; fehlt sie oder
 * ist sie veraltet, sucht der Transport über die Message-ID.
 */
final readonly class MailboxLocation {
    public function __construct(
        public string $folder,
        public string $messageId,
        public ?int $uid = null,
        public ?string $externalId = null,
    ) {}
}
