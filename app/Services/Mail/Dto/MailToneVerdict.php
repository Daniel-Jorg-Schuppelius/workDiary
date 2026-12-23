<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailToneVerdict.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Mail\Dto;

use App\Enums\Mail\MailToneLevel;

/**
 * Ton-Urteil einer eingehenden Mail (MVP-2065) im `remote_snapshot` des
 * Inbox-Falls unter {@see self::SNAPSHOT_KEY}: Ampel, ein Satz Begründung und
 * die Herkunft (`ai` oder `keywords`). Der Mailtext selbst wird dafür nicht
 * gespeichert.
 */
final readonly class MailToneVerdict {
    public const string SNAPSHOT_KEY = 'tone';

    public const string SOURCE_AI = 'ai';

    public const string SOURCE_KEYWORDS = 'keywords';

    public function __construct(
        public MailToneLevel $level,
        public ?string $reason = null,
        public string $source = self::SOURCE_AI,
    ) {}

    /** Urteil aus einem Snapshot; null ohne oder bei unlesbarem Urteil. */
    public static function fromSnapshot(mixed $snapshot): ?self {
        $data = is_array($snapshot) ? ($snapshot[self::SNAPSHOT_KEY] ?? null) : null;
        if (! is_array($data)) {
            return null;
        }
        $level = is_string($data['level'] ?? null) ? MailToneLevel::tryFrom($data['level']) : null;
        if ($level === null) {
            return null;
        }
        $source = ($data['source'] ?? null) === self::SOURCE_KEYWORDS ? self::SOURCE_KEYWORDS : self::SOURCE_AI;

        return new self($level, is_string($data['reason'] ?? null) ? $data['reason'] : null, $source);
    }

    /** @return array{tone: array{level: string, reason: string|null, source: string}} */
    public function toSnapshot(): array {
        return [self::SNAPSHOT_KEY => [
            'level' => $this->level->value,
            'reason' => $this->reason,
            'source' => $this->source,
        ]];
    }
}
