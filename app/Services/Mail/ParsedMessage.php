<?php
/*
 * Created on   : Sun Jul 05 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ParsedMessage.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Mail;

use App\Models\Mail\EmailConnection;
use App\Services\Mail\Dto\MailTrustVerdict;
use Illuminate\Support\{Carbon, Str};

/**
 * Transport-neutrale, bereits geparste Eingangsnachricht (Feature 056, MVP-117).
 * Der IMAP-Adapter erzeugt sie; der {@see MailIntakeService} arbeitet nur hiermit
 * (im Test synthetisch, kein echter Server).
 */
final class ParsedMessage {
    /**
     * @param  int  $attachmentCount  Gemeldete Anzahl Anhänge (auch wenn der
     *                                Inhalt nicht extrahiert wurde)
     * @param  list<MailAttachment>  $attachments  Extrahierte Anhänge (Rang 7):
     *                                der Intake persistiert sie temporär und die
     *                                Auflösung übernimmt sie an die Notiz/ins DMS
     * @param  list<string>  $references  Message-IDs der References-Kette (Threading, 065)
     * @param  list<string>  $replyTo  Adressen aus Reply-To, normalisiert (Feature 214)
     * @param  list<array{fingerprint: string, last4: string, state: string}>  $trustIbans
     * @param  list<string>  $to  Empfänger, normalisiert (Gesendet-Ordner, MVP-2109)
     * @param  list<string>  $cc
     */
    public function __construct(
        public readonly string $messageId,
        public readonly int $uid,
        public readonly string $fromEmail,
        public readonly string $fromName,
        public readonly string $subject,
        public readonly string $body,
        public readonly Carbon $receivedAt,
        public readonly int $attachmentCount = 0,
        public readonly array $attachments = [],
        // Threading + Loop-Schutz (Feature 065, P2):
        public readonly ?string $inReplyTo = null,
        public readonly array $references = [],
        public readonly bool $isAutoSubmitted = false,
        // Provider-ID für Nicht-IMAP-Transporte (Graph-Message-ID, Feature 102);
        // IMAP adressiert weiterhin über die numerische UID.
        public readonly ?string $externalId = null,
        // Abrufstand nach dieser Nachricht (MVP-1139); null = noch kein Sicherungspunkt.
        public readonly ?MailboxCursor $cursorAfter = null,
        // Echtheitsprüfung (Feature 214, MVP-2059): Kopfzeilen oben zuerst, Reply-To, HTML für die Linkprüfung.
        public readonly array $replyTo = [],
        public readonly MailHeaders $headers = new MailHeaders,
        public readonly ?string $htmlBody = null,
        // Urteil, einmal vor den Handlern gebildet ({@see MailIntakeService}), mit
        // den Bankverbindungen als Fingerabdruck (MVP-2060).
        public readonly ?MailTrustVerdict $trust = null,
        public readonly array $trustIbans = [],
        // Phase 209: Gesendet-Ordner (MVP-2109) — die ausgehende Notiz nennt die Empfänger.
        public readonly array $to = [],
        public readonly array $cc = [],
    ) {}

    /**
     * Message-IDs aus In-Reply-To und References in beiden Schreibweisen —
     * gespeichert wird je nach Weg mit oder ohne spitze Klammern, Clients
     * zitieren beides (Konsolidierungs-Audit 2026-10-21, ko-07).
     *
     * @return list<string>
     */
    public function referencedIds(): array {
        $variants = [];
        foreach ([$this->inReplyTo, ...$this->references] as $id) {
            $bare = self::bareMessageId((string) $id);
            if ($bare !== null) {
                $variants[$bare] = true;
                $variants['<' . $bare . '>'] = true;
            }
        }

        return array_map('strval', array_keys($variants));
    }

    /** Message-ID ohne spitze Klammern, null wenn leer. */
    public static function bareMessageId(string $id): ?string {
        $bare = trim($id, "<> \t");

        return $bare !== '' ? $bare : null;
    }

    public function withCursorAfter(?MailboxCursor $cursor): self {
        return $this->copy(['cursorAfter' => $cursor]);
    }

    /** @param list<MailAttachment> $attachments */
    public function withAttachments(array $attachments): self {
        return $this->copy(['attachments' => $attachments]);
    }

    /** @param list<array{fingerprint: string, last4: string, state: string}> $ibans */
    public function withTrust(?MailTrustVerdict $trust, array $ibans = []): self {
        return $this->copy(['trust' => $trust, 'trustIbans' => $ibans]);
    }

    /** @param array<string, mixed> $changes */
    private function copy(array $changes): self {
        $pick = fn (string $key): mixed => array_key_exists($key, $changes) ? $changes[$key] : $this->{$key};

        return new self(
            messageId: $this->messageId,
            uid: $this->uid,
            fromEmail: $this->fromEmail,
            fromName: $this->fromName,
            subject: $this->subject,
            body: $this->body,
            receivedAt: $this->receivedAt,
            attachmentCount: $this->attachmentCount,
            attachments: $pick('attachments'),
            inReplyTo: $this->inReplyTo,
            references: $this->references,
            isAutoSubmitted: $this->isAutoSubmitted,
            externalId: $this->externalId,
            cursorAfter: $pick('cursorAfter'),
            replyTo: $this->replyTo,
            headers: $this->headers,
            htmlBody: $this->htmlBody,
            trust: $pick('trust'),
            trustIbans: $pick('trustIbans'),
            to: $this->to,
            cc: $this->cc,
        );
    }

    /**
     * Roh-/Herkunftsnachweis für das Inbox-Item (Postfach + Message-ID, DoD 056).
     *
     * @return array<string, mixed>
     */
    public function snapshot(EmailConnection $connection): array {
        $snapshot = [
            'message_id' => $this->messageId,
            'from' => ['email' => $this->fromEmail, 'name' => $this->fromName],
            'subject' => $this->subject,
            'body' => Str::limit($this->body, 20000),
            'received_at' => $this->receivedAt->toIso8601String(),
            'attachment_count' => $this->attachments !== [] ? count($this->attachments) : $this->attachmentCount,
            'mailbox' => $connection->name . ' / ' . $connection->folder,
        ];
        if ($this->replyTo !== []) {
            $snapshot['reply_to'] = $this->replyTo;
        }

        return $snapshot;
    }
}
