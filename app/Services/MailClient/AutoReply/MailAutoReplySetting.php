<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAutoReplySetting.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\AutoReply;

use App\Enums\MailClient\{MailAutoReplyAudience, MailAutoReplyMode};
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\CryptoHelper;

/**
 * Abwesenheitsnotiz eines Postfachs (MVP-2089). Texte sind Klartext, Zeiten
 * UTC. Der Fingerabdruck ist der Stand beim Öffnen: weicht der Anbieter beim
 * Speichern davon ab, hat inzwischen jemand anderes (Urlaubsautomatik,
 * Outlook) geändert.
 */
final readonly class MailAutoReplySetting {
    public function __construct(
        public MailAutoReplyMode $mode,
        public MailAutoReplyAudience $audience = MailAutoReplyAudience::All,
        public string $internalText = '',
        public string $externalText = '',
        public ?CarbonImmutable $startsAt = null,
        public ?CarbonImmutable $endsAt = null,
    ) {}

    /** Gilt die Notiz gerade? Ein abgelaufener Zeitraum ist beim Anbieter still aus. */
    public function isActiveAt(CarbonImmutable $now): bool {
        return match ($this->mode) {
            MailAutoReplyMode::Off => false,
            MailAutoReplyMode::Always => true,
            MailAutoReplyMode::Scheduled => $this->startsAt !== null && $this->endsAt !== null && $now->greaterThanOrEqualTo($this->startsAt) && $now->lessThan($this->endsAt),
        };
    }

    public function fingerprint(): string {
        return (string) CryptoHelper::hash(implode("\x1f", [
            $this->mode->value,
            $this->audience->value,
            $this->internalText,
            $this->externalText,
            $this->startsAt?->utc()->format('Y-m-d H:i'),
            $this->endsAt?->utc()->format('Y-m-d H:i'),
        ]));
    }
}
