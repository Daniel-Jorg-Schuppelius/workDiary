<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailPartSource.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Communication\Mail\Distribution;

/**
 * Herkunft der Anhänge im Dialog „Anhänge verteilen“ (MVP-2063): ein Fall
 * im Mail-Eingang oder eine Kommunikationsnotiz, mit dem Schnappschuss, der
 * das Echtheits-Urteil trägt.
 */
final readonly class MailPartSource {
    /**
     * @param  array<string, mixed>  $snapshot
     * @param  list<array{id: string, name: string, mime: string, disk: string, path: string, blocked: bool}>  $files
     */
    public function __construct(
        public int $organizationId,
        public string $messageId,
        public string $subject,
        public array $snapshot,
        public array $files,
        public bool $confidential,
    ) {}
}
