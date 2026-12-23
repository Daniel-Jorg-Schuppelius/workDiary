<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailPart.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Communication\Mail\Distribution;

/**
 * Ein Anhang einer Mail oder eine Datei aus einem ZIP-Anhang im Dialog
 * „Anhänge verteilen“ (Feature 215, MVP-2063). Verteilen lässt sich nur, was
 * nicht gesperrt und nicht abgewiesen ist ({@see self::REFUSALS}).
 */
final readonly class MailPart {
    /** Gründe, aus denen ein Teil nicht verteilt wird. */
    public const array REFUSALS = ['nested_archive', 'mime', 'size', 'archive_limit', 'archive_unsafe', 'archive_unreadable', 'missing'];

    public function __construct(
        /** Stabiler Schlüssel im Formular (Prüfsumme aus Quelle und Pfad). */
        public string $key,
        public string $name,
        public string $mime,
        public int $size,
        /** Herkunft im Verweis: Message-ID, Anhang und Pfad im Archiv. */
        public string $externalId,
        public ?string $archiveName = null,
        public ?string $archivePath = null,
        public bool $blocked = false,
        public ?string $refusal = null,
        public string $content = '',
    ) {}

    public function distributable(): bool {
        return ! $this->blocked && $this->refusal === null;
    }
}
