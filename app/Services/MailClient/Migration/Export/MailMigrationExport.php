<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMigrationExport.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Migration\Export;

use App\Enums\MailClient\{MailMigrationItemState, MailRight};
use App\Models\MailClient\{MailAttachment, MailMessage, MailMigrationItem, MailMigrationRun};
use App\Models\Platform\User;
use App\Services\Attachments\Mail\MailFileReader;
use App\Services\MailClient\Dto\{MailAddress, OutgoingMail, RemoteAttachment};
use App\Services\MailClient\Exceptions\{MailCapabilityMissingException, MailContentTooLargeException, MailMessageNotFoundException, MailProviderException};
use App\Services\MailClient\MailProviderRegistry;
use App\Services\MailClient\Migration\Dto\{MailMigrationEntry, MailMigrationOutcome};
use App\Services\MailClient\Migration\{MailMigrationFiles, MailMigrationUpload};
use App\Services\MailClient\Smtp\OutgoingMimeBuilder;
use App\Support\Tz;
use Carbon\{CarbonImmutable, CarbonInterface};
use CommonToolkit\Helper\Data\{CryptoHelper, StringHelper};
use CommonToolkit\Helper\FileSystem\FileTypes\ZipFile;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\Mime\Exception\RfcComplianceException;

/**
 * Export eines Ordners als `.eml` im ZIP (Feature 209, MVP-2091): nur aus
 * Postfächern, die die Person lesen darf, und nur Mails im Zeitraum der
 * Kopfzeile. Jede Mail wird aus Kopf, Text und Anhängen beim Anbieter neu
 * gebaut — Message-ID, Absender, Empfänger, Betreff, Datum, Bezüge und
 * Anhänge bleiben, Bcc und Transportköpfe (Received, Signaturen) nicht.
 */
final class MailMigrationExport {
    public const int MAX_MESSAGES = 500;

    /** Größe des ZIP über alle Mails; was darüber liegt, bleibt als gescheitert sichtbar. */
    public const int MAX_ARCHIVE_BYTES = 48 * 1024 * 1024;

    public function __construct(
        private readonly MailProviderRegistry $providers,
        private readonly OutgoingMimeBuilder $builder,
        private readonly MailMigrationFiles $files,
    ) {}

    /** @return list<MailMigrationEntry> */
    public function read(User $owner, MailMigrationRun $run, CarbonInterface $from, CarbonInterface $to): array {
        $bounds = Tz::dayBounds($from, $to);
        $query = MailMessage::query()->withoutGlobalScopes()
            ->accessibleTo($owner, MailRight::Read)
            ->where('mail_account_id', $run->mail_account_id)
            ->where('mail_folder_id', $run->mail_folder_id)
            ->present()
            ->where(static fn (Builder $q) => $q->whereBetween('received_at', $bounds)
                ->orWhere(static fn (Builder $w) => $w->whereNull('received_at')->whereBetween('sent_at', $bounds)));
        $count = (clone $query)->count();
        if ($count === 0) {
            throw MailMigrationUpload::reject('export_empty');
        }
        if ($count > self::MAX_MESSAGES) {
            throw MailMigrationUpload::reject('export_too_many', ['max' => self::MAX_MESSAGES, 'count' => $count]);
        }

        $entries = [];
        foreach ($query->orderBy('received_at')->orderBy('id')->get() as $message) {
            $entries[] = new MailMigrationEntry([
                'message' => (int) $message->getKey(),
                'subject' => $message->subject,
                'from' => $message->from_address,
                'date' => ($message->sent_at ?? $message->received_at)?->utc()->toIso8601String(),
                'size' => $message->size_bytes,
            ], (string) $message->stable_key, MailMigrationItemState::Pending);
        }

        return $entries;
    }

    /**
     * Baut eine Mail und legt sie verschlüsselt ab.
     *
     * @throws MailProviderException Anbieter nicht erreichbar — der Lauf hält an
     */
    public function export(User $owner, MailMigrationRun $run, MailMigrationItem $item): MailMigrationOutcome {
        $account = $run->account;
        $adapter = $account !== null ? $this->providers->forAccount($account) : null;
        if ($account === null || $adapter === null) {
            throw new MailCapabilityMissingException('provider');
        }
        $message = MailMessage::query()->withoutGlobalScopes()
            ->whereKey((int) $item->detail('message'))
            ->where('mail_account_id', $account->getKey())
            ->present()
            ->first();
        if (! $message instanceof MailMessage) {
            return MailMigrationOutcome::failed('not_found');
        }
        $sender = trim((string) $message->from_address);
        if ($sender === '') {
            return MailMigrationOutcome::failed('no_sender');
        }

        $limit = MailFileReader::limits()['bytes'];
        try {
            $body = $adapter->fetchBody($account, $message);
            $attachments = [];
            $size = strlen((string) $body->text) + strlen((string) $body->html);
            foreach ($body->attachments as $remote) {
                if ($size >= $limit) {
                    return MailMigrationOutcome::failed('too_large');
                }
                $part = new MailAttachment([
                    'remote_id' => $remote->remoteId,
                    'filename' => $remote->filename,
                    'mime' => $remote->mimeType,
                    'content_id' => $remote->contentId,
                    'is_inline' => $remote->isInline,
                ]);
                $content = $adapter->fetchAttachment($account, $message, $part, $limit - $size);
                $size += strlen((string) $content->content);
                $attachments[] = new RemoteAttachment($remote->filename, null, $remote->mimeType, $remote->sizeBytes, $remote->contentId, $remote->isInline, (string) $content->content);
            }
        } catch (MailContentTooLargeException) {
            return MailMigrationOutcome::failed('too_large');
        } catch (MailMessageNotFoundException) {
            return MailMigrationOutcome::failed('not_found');
        }

        $messageId = trim((string) $message->internet_message_id, " \t<>");
        try {
            $mime = $this->builder->build(new OutgoingMail(
                from: new MailAddress($sender, StringHelper::trimToNull($message->from_name)),
                to: self::addresses($message->to_addresses),
                subject: (string) $message->subject,
                messageId: $messageId !== '' ? $messageId : substr((string) CryptoHelper::hash((string) $message->stable_key), 0, 40) . '@export.workdiary.invalid',
                cc: self::addresses($message->cc_addresses),
                replyTo: self::addresses($message->reply_to_addresses),
                textBody: $body->text,
                htmlBody: $body->html,
                attachments: $attachments,
                inReplyTo: $message->in_reply_to,
                references: $message->reference_ids ?? [],
            ), $message->sent_at ?? $message->received_at ?? CarbonImmutable::now('UTC'));
        } catch (RfcComplianceException) {
            return MailMigrationOutcome::failed('invalid_address');
        }

        $total = (int) $run->option('bytes', 0) + strlen($mime);
        if ($total > self::MAX_ARCHIVE_BYTES) {
            return MailMigrationOutcome::failed('archive_full');
        }
        $path = $this->files->put((int) $run->organization_id, $mime);
        $run->forceFill(['options' => [...($run->options ?? []), 'bytes' => $total]])->save();

        return MailMigrationOutcome::done(null, $path);
    }

    /** ZIP der exportierten Mails; Namen nach Position, nie nach Betreff. Null, wenn nichts exportiert ist. */
    public function archive(MailMigrationRun $run): ?string {
        $entries = [];
        MailMigrationItem::query()->withoutGlobalScopes()
            ->where('mail_migration_run_id', $run->getKey())
            ->where('state', MailMigrationItemState::Done->value)
            ->whereNotNull('file_path')
            ->orderBy('position')
            ->each(function (MailMigrationItem $item) use (&$entries): void {
                $mime = $this->files->get($item->file_path);
                if ($mime !== null) {
                    $entries[sprintf('%04d.eml', $item->position)] = $mime;
                }
            });

        return $entries === [] ? null : ZipFile::createFromStrings($entries);
    }

    /**
     * @param  list<array{address: string, name: string|null}>|null  $stored
     * @return list<MailAddress>
     */
    private static function addresses(?array $stored): array {
        $out = [];
        foreach ($stored ?? [] as $address) {
            if (trim($address['address']) !== '') {
                $out[] = new MailAddress(trim((string) $address['address']), StringHelper::trimToNull($address['name'] ?? null));
            }
        }

        return $out;
    }
}
