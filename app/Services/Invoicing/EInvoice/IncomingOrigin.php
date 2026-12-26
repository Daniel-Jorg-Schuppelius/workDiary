<?php
/*
 * Created on   : Sat Oct 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : IncomingOrigin.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Invoicing\EInvoice;

use App\Services\Mail\Dto\MailTrustVerdict;
use Carbon\CarbonInterface;
use CommonToolkit\Helper\Data\StringHelper;

/** Herkunft eines Rechnungseingangs aus dem Postfach (MVP-1107): Absender und Message-ID; seit MVP-1811 auch Absendername, Empfangszeit und Postfach. */
final class IncomingOrigin {
    private const int SUBJECT_LIMIT = 500;

    private const int FIELD_LIMIT = 191;

    private const int BODY_LIMIT = 100000;

    /** @param  list<string>  $attachmentNames */
    public function __construct(
        public readonly ?string $senderEmail = null,
        public readonly ?string $reference = null,
        public readonly ?string $subject = null,
        public readonly array $attachmentNames = [],
        public readonly ?string $senderName = null,
        public readonly ?string $receivedAt = null,
        public readonly ?string $mailbox = null,
        // Text der Mail (MVP-1812), zum Nachsehen neben dem Original.
        public readonly ?string $body = null,
        // Echtheitsurteil der Mail und Zeitpunkt der Prüfung (MVP-2096); null = ungeprüfte Herkunft, kein Urteil am Eingang.
        public readonly ?MailTrustVerdict $trust = null,
        public readonly ?CarbonInterface $trustCheckedAt = null,
    ) {}

    /**
     * Felder der Herkunfts-Mail für `summary`, gekürzt auf ihre Grenzen; leere fehlen.
     *
     * @return array<string, string>
     */
    public function summaryFields(): array {
        $fields = [];
        foreach ([
            'mail_subject' => [$this->subject, self::SUBJECT_LIMIT],
            'mail_from_name' => [$this->senderName, self::FIELD_LIMIT],
            'mail_received_at' => [$this->receivedAt, self::FIELD_LIMIT],
            'mail_mailbox' => [$this->mailbox, self::FIELD_LIMIT],
        ] as $key => [$value, $limit]) {
            if ($value !== null && trim($value) !== '') {
                $fields[$key] = mb_substr(trim($value), 0, $limit);
            }
        }

        return $fields;
    }

    /** Mailtext für die verschlüsselte Spalte — nie die leere Zeichenkette, die liest ein verschlüsseltes Feld nicht zurück. */
    public function storedBody(): ?string {
        return StringHelper::trimToNull(mb_substr((string) $this->body, 0, self::BODY_LIMIT));
    }
}
