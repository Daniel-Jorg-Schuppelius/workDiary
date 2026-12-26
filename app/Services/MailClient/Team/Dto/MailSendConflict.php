<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailSendConflict.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Team\Dto;

use App\Enums\MailClient\MailSendConflictKind;
use App\Support\CarbonFmt;
use Carbon\CarbonImmutable;

/**
 * Eine Änderung seit dem Öffnen (MVP-2043): wer, wann, wie viele. Nennt nur
 * Personen und Zeiten, nie Betreff oder Text der neuen Nachrichten.
 */
final readonly class MailSendConflict {
    public function __construct(
        public MailSendConflictKind $kind,
        public ?int $userId = null,
        public ?string $userName = null,
        public ?CarbonImmutable $at = null,
        public int $count = 1,
    ) {}

    /** Hinweiszeile für die Oberfläche, in der Anzeige-Zeitzone. */
    public function text(): string {
        return trans_choice('mailclient_team.conflict.' . $this->kind->value . '.text', $this->count, [
            'name' => $this->userName ?? (string) __('mailclient_team.someone'),
            'at' => $this->at !== null ? CarbonFmt::fdatetime($this->at) : '—',
            'count' => $this->count,
        ]);
    }

    /** Bestandteil des Fingerabdrucks: ändert sich, sobald etwas Neues hinzukommt. */
    public function signature(): string {
        return implode(':', [$this->kind->value, (string) ($this->userId ?? 0), (string) ($this->at?->getTimestamp() ?? 0), (string) $this->count]);
    }
}
