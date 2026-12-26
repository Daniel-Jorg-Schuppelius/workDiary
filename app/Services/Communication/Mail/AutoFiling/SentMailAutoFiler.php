<?php
/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SentMailAutoFiler.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Communication\Mail\AutoFiling;

use App\Enums\Communication\CommunicationDirection;
use App\Models\Diary\DiaryEntry;
use App\Models\Mail\EmailConnection;
use App\Models\Platform\{Organization, User};
use App\Services\Attachments\FileAttacher;
use App\Services\Attachments\Mail\Dto\MailFilePart;
use App\Services\Communication\Mail\{MailNoteSnapshot, MailToCommunicationNote};
use App\Services\Mail\Contracts\SentMailFiler;
use App\Services\Mail\{MailAttachmentStore, MailReferenceMatcher, OrderMailTag, ParsedMessage};
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\{EmailHelper, StringHelper};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gesendet-Ordner des Mail-Eingangs (MVP-2109): eine selbst verschickte Mail
 * mit gültiger Auftragskennung im Betreff wird ausgehende Notiz am Auftrag,
 * die Anhänge an der Notiz. Ohne Kennung bleibt sie liegen; eine schon
 * abgelegte Mail (gleiche Message-ID, auch aus dem Mailclient) nie zweimal.
 */
final class SentMailAutoFiler implements SentMailFiler {
    /** Herkunft der Notiz im Verweis. */
    public const string SOURCE = 'mail_intake_sent';

    public function __construct(
        private readonly MailReferenceMatcher $references,
        private readonly MailToCommunicationNote $notes,
        private readonly MailAttachmentStore $store,
        private readonly MailAutoFiler $filer,
    ) {}

    public function fileSent(Organization $organization, EmailConnection $connection, ParsedMessage $message): bool {
        $bare = ParsedMessage::bareMessageId($message->messageId);
        if ($bare === null || $connection->einvoice_intake || $connection->callreport_intake || OrderMailTag::parse($message->subject) === []) {
            return false;
        }
        $order = $this->references->order($organization, $message->subject);
        $actor = $order === null ? null : $this->actor($organization, $message, $order);
        if ($order === null || $actor === null) {
            return false;
        }
        $files = $this->files($message, (int) $organization->id);

        return DB::transaction(function () use ($organization, $connection, $message, $bare, $order, $actor, $files): bool {
            if ($this->notes->notesForMail((int) $organization->id, $bare)->isNotEmpty()) {
                return false;
            }
            $this->notes->bookSnapshot($order, $actor, new MailNoteSnapshot(
                direction: CommunicationDirection::Outbound,
                externalId: '<' . $bare . '>',
                messageId: $bare,
                fromEmail: StringHelper::trimToNull($message->fromEmail),
                fromName: StringHelper::trimToNull($message->fromName),
                to: $message->to,
                cc: $message->cc,
                subject: StringHelper::trimToNull($message->subject) ?? (string) __('mail.inbox.no_subject'),
                body: $message->body,
                at: CarbonImmutable::instance($message->receivedAt),
                origin: ['source' => self::SOURCE, 'email_connection_id' => (int) $connection->id],
            ), $files);

            return true;
        });
    }

    /** Wer sie verschickt hat, sonst wer den Auftrag führt. */
    private function actor(Organization $organization, ParsedMessage $message, DiaryEntry $order): ?User {
        $from = EmailHelper::normalize($message->fromEmail);
        $sender = $from === '' ? null : User::query()
            ->where('organization_id', $organization->id)
            ->whereNull('deactivated_at')
            ->where('email', $from)
            ->first();

        return $sender instanceof User ? $sender : $this->filer->recipient($organization, $order);
    }

    /**
     * Anhänge mit denselben Grenzen wie im Eingang, eingebettete Bilder nicht;
     * reicht das Kontingent nicht, kommt die Notiz ohne sie.
     *
     * @return list<MailFilePart>
     */
    private function files(ParsedMessage $message, int $organizationId): array {
        $files = [];
        foreach ($message->attachments as $attachment) {
            if (! $attachment->isInline && $this->store->rejectionReason($attachment) === null) {
                $files[] = new MailFilePart($attachment->filename, $attachment->mime, $attachment->size(), content: $attachment->content, safe: true);
            }
        }
        $bytes = array_sum(array_map(static fn (MailFilePart $file): int => $file->size, $files));
        if ($bytes > 0) {
            try {
                FileAttacher::ensureQuota($bytes, 'attachments', $organizationId);
            } catch (ValidationException) {
                return [];
            }
        }

        return $files;
    }
}
