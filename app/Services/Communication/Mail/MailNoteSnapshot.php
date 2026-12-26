<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailNoteSnapshot.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Communication\Mail;

use App\Enums\Communication\CommunicationDirection;
use Carbon\CarbonImmutable;

/**
 * Eine bewusst gewählte Mail als Momentaufnahme für die Fachakte (Feature 209,
 * MVP-2044): Kopf, Text und Herkunft. Bcc-Empfänger und die Bearbeitung im
 * Team gehören nie hinein; der Aufrufer reicht sie gar nicht erst durch.
 */
final readonly class MailNoteSnapshot {
    /**
     * @param  string  $externalId  `<Message-ID>` oder ein Ersatzschlüssel, wenn die Mail keine trägt
     * @param  list<string>  $to
     * @param  list<string>  $cc
     * @param  array<string, int|string|null>  $origin  Herkunft ohne Inhalt (Quelle, Konto, stabiler Schlüssel)
     */
    public function __construct(
        public CommunicationDirection $direction,
        public string $externalId,
        public ?string $messageId,
        public ?string $fromEmail,
        public ?string $fromName,
        public array $to,
        public array $cc,
        public string $subject,
        public string $body,
        public CarbonImmutable $at,
        public array $origin = [],
    ) {}

    /**
     * Nutzlast des Herkunftsverweises in der Form, die {@see MailOrigin} liest;
     * eine eingegangene Mail nennt kein Postfach, damit eine Antwort aus der
     * Akte keine Reply-To-Adresse des Mail-Eingangs erbt.
     *
     * @return array<string, mixed>
     */
    public function payload(): array {
        $time = $this->direction === CommunicationDirection::Outbound ? 'sent_at' : 'received_at';

        return [
            'direction' => $this->direction->value,
            'message_id' => $this->messageId !== null ? '<' . $this->messageId . '>' : null,
            'from' => ['email' => $this->fromEmail, 'name' => $this->fromName],
            'to' => $this->to,
            'cc' => $this->cc,
            'subject' => $this->subject,
            $time => $this->at->toIso8601String(),
        ] + $this->origin;
    }
}
