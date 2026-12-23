<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RemoteAttachment.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Dto;

/**
 * Anhang: in der Liste von {@see RemoteMessageBody} nur Angaben, aus
 * `fetchAttachment()` zusätzlich `content`; beim Versand der zu sendende Inhalt.
 */
final readonly class RemoteAttachment {
    public function __construct(
        public string $filename,
        public ?string $remoteId = null,
        public ?string $mimeType = null,
        public ?int $sizeBytes = null,
        public ?string $contentId = null,
        public bool $isInline = false,
        public ?string $content = null,
    ) {}
}
