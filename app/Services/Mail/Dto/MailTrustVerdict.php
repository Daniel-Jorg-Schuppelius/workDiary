<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailTrustVerdict.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Mail\Dto;

use App\Enums\Mail\MailTrustLevel;

/**
 * Echtheits-Urteil einer eingehenden Mail (MVP-2059) im `remote_snapshot`
 * des Inbox-Falls unter {@see self::SNAPSHOT_KEY}. Gründe sind Schlüssel,
 * keine Texte; gesperrte Anhänge nennt der Schlüssel des Anhangs im Snapshot.
 */
final readonly class MailTrustVerdict {
    public const string SNAPSHOT_KEY = 'trust';

    /**
     * @param list<string> $reasons
     * @param list<string> $blockedAttachments
     */
    public function __construct(
        public MailTrustLevel $level,
        public array $reasons = [],
        public array $blockedAttachments = [],
    ) {}

    /** Urteil aus einem Snapshot; null ohne oder bei unlesbarem Urteil. */
    public static function fromSnapshot(mixed $snapshot): ?self {
        $data = is_array($snapshot) ? ($snapshot[self::SNAPSHOT_KEY] ?? null) : null;
        if (! is_array($data)) {
            return null;
        }
        $level = is_string($data['level'] ?? null) ? MailTrustLevel::tryFrom($data['level']) : null;
        if ($level === null) {
            return null;
        }

        return new self($level, self::strings($data['reasons'] ?? null), self::strings($data['blocked_attachments'] ?? null));
    }

    /**
     * Fail-closed: Ohne lesbares Urteil gilt eine Mail nicht als echt, die
     * automatische Ablage bleibt aus.
     */
    public static function allowsAutomation(mixed $snapshot): bool {
        return self::fromSnapshot($snapshot)?->level === MailTrustLevel::Green;
    }

    /** @return array{trust: array{level: string, reasons: list<string>, blocked_attachments: list<string>}} */
    public function toSnapshot(): array {
        return [self::SNAPSHOT_KEY => [
            'level' => $this->level->value,
            'reasons' => $this->reasons,
            'blocked_attachments' => $this->blockedAttachments,
        ]];
    }

    /** @return list<string> */
    private static function strings(mixed $values): array {
        return is_array($values) ? array_values(array_filter($values, 'is_string')) : [];
    }
}
