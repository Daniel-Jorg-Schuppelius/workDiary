<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OutgoingMimeBuilder.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Smtp;

use App\Enums\MailClient\MailPriority;
use App\Services\MailClient\Dto\{MailAddress, OutgoingMail};
use DateTimeInterface;
use Symfony\Component\Mime\{Address, Email};
use Symfony\Component\Mime\Exception\RfcComplianceException;
use Symfony\Component\Mime\Part\DataPart;

/**
 * Baut die RFC-5322-Nachricht einer {@see OutgoingMail} mit symfony/mime.
 * Dieselben Bytes gehen per SMTP hinaus und als Kopie in den Gesendet-Ordner
 * (`fileSentCopy()`); deshalb ist der Baustein öffentlich und das Datum ein
 * Parameter. Message-ID kommt aus dem Kern, In-Reply-To und References nur
 * mit gültigen IDs. Bcc steht nie im Kopf, nur im Umschlag. Priorität und
 * Lesebestätigung (MVP-2090) nur, wenn die Person sie gesetzt hat.
 */
final class OutgoingMimeBuilder {
    /** @throws RfcComplianceException bei ungültiger Adresse oder Message-ID */
    public function build(OutgoingMail $mail, DateTimeInterface $date): string {
        $email = (new Email)
            ->from(self::address($mail->from))
            ->subject($mail->subject)
            ->date($date);
        foreach ($mail->to as $address) {
            $email->addTo(self::address($address));
        }
        foreach ($mail->cc as $address) {
            $email->addCc(self::address($address));
        }
        foreach ($mail->replyTo as $address) {
            $email->addReplyTo(self::address($address));
        }

        $headers = $email->getHeaders();
        $headers->addIdHeader('Message-ID', self::id($mail->messageId));
        $inReplyTo = self::validIds([(string) $mail->inReplyTo]);
        if ($inReplyTo !== []) {
            $headers->addIdHeader('In-Reply-To', $inReplyTo);
        }
        $references = self::validIds($mail->references);
        if ($references !== []) {
            $headers->addIdHeader('References', $references);
        }
        if ($mail->priority !== MailPriority::Normal) {
            $email->priority($mail->priority->xPriority());
            $headers->addTextHeader('Importance', $mail->priority->value);
        }
        if ($mail->requestReadReceipt) {
            // Die Bestätigung geht an das Postfach selbst, nie an eine Antwortadresse.
            $headers->addMailboxListHeader('Disposition-Notification-To', [self::address($mail->from)]);
        }

        if ($mail->textBody !== null) {
            $email->text($mail->textBody, 'utf-8');
        }
        if ($mail->htmlBody !== null) {
            $email->html($mail->htmlBody, 'utf-8');
        }
        foreach ($mail->attachments as $attachment) {
            $part = new DataPart((string) $attachment->content, $attachment->filename, $attachment->mimeType);
            if ($attachment->isInline && $attachment->contentId !== null && $attachment->contentId !== '') {
                $part->asInline()->setContentId(self::id($attachment->contentId));
            }
            $email->addPart($part);
        }
        if ($mail->textBody === null && $mail->htmlBody === null && $mail->attachments === []) {
            $email->text('', 'utf-8');
        }

        return $email->toString();
    }

    private static function address(MailAddress $address): Address {
        return new Address($address->address, (string) $address->name);
    }

    private static function id(string $id): string {
        return trim($id, " \t<>");
    }

    /**
     * IDs, die symfony als `id-left@id-right` annimmt; ungültige fallen weg statt den Versand zu verhindern.
     *
     * @param list<string> $ids
     * @return list<string>
     */
    private static function validIds(array $ids): array {
        $valid = [];
        foreach ($ids as $id) {
            $id = self::id($id);
            if ($id === '') {
                continue;
            }
            try {
                new Address($id);
                $valid[] = $id;
            } catch (RfcComplianceException) {
                continue;
            }
        }

        return $valid;
    }
}
