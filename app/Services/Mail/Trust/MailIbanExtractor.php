<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailIbanExtractor.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Mail\Trust;

use App\Services\Mail\{MailAttachment, ParsedMessage};
use CommonToolkit\Helper\Data\{BankHelper, StringHelper};
use CommonToolkit\Helper\FileSystem\File;
use ERechnungToolkit\Parsers\ERechnungParser;
use PDFToolkit\Helper\PDFTextProvider;
use Throwable;

/**
 * IBANs einer Mail (Feature 214, MVP-2060): aus dem Text, aus der
 * Textschicht angehängter PDFs und aus E-Rechnungen im XML. Kein OCR und
 * kein GiroCode beim Abruf — gescannte Belege und Zahlcodes prüft der
 * Rechnungseingang beim Import ({@see \App\Services\Billing\Sepa\PaymentProposalService}).
 */
final class MailIbanExtractor {
    private const int MAX_BODY_BYTES = 262_144;

    private const int MAX_FILES = 5;

    private const int MAX_FILE_BYTES = 10_485_760;

    /** @return list<string> normalisiert */
    public function fromBody(ParsedMessage $message): array {
        $text = $message->body !== '' ? $message->body : StringHelper::htmlToText($message->htmlBody);

        return array_values(BankHelper::extractIBANs(substr($text, 0, self::MAX_BODY_BYTES), spaceTolerant: true));
    }

    /** @return list<string> normalisiert */
    public function fromAttachments(ParsedMessage $message): array {
        $ibans = [];
        $files = 0;
        foreach ($message->attachments as $attachment) {
            if ($files >= self::MAX_FILES || $attachment->isInline || $attachment->size() > self::MAX_FILE_BYTES) {
                continue;
            }
            $found = match (true) {
                str_contains(substr($attachment->content, 0, 1024), '%PDF-') => $this->fromPdf($attachment),
                self::isXml($attachment) => $this->fromXml($attachment->content),
                default => null,
            };
            if ($found !== null) {
                $files++;
                array_push($ibans, ...$found);
            }
        }

        return array_values(array_unique($ibans));
    }

    /** @return list<string> */
    private function fromPdf(MailAttachment $attachment): array {
        try {
            $text = File::withTemp($attachment->content, static fn (string $path): ?string => (new PDFTextProvider($path))->rawText(), 'mail-trust', 'pdf');
        } catch (Throwable) {
            return [];
        }

        return array_values(BankHelper::extractIBANs(substr((string) $text, 0, self::MAX_BODY_BYTES * 4), spaceTolerant: true));
    }

    /** @return list<string> */
    private function fromXml(string $xml): array {
        try {
            $document = (new ERechnungParser)->parse($xml);
        } catch (Throwable) {
            return [];
        }
        $iban = BankHelper::normalizeIBAN($document->getPayee()?->getIban() ?? $document->getSeller()->getIban());

        return $iban !== null ? [$iban] : [];
    }

    private static function isXml(MailAttachment $attachment): bool {
        return in_array(strtolower($attachment->mime), ['application/xml', 'text/xml'], true)
            || str_ends_with(strtolower($attachment->filename), '.xml');
    }
}
