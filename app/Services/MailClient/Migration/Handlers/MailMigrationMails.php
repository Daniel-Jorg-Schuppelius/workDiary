<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMigrationMails.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Migration\Handlers;

use App\Enums\Attachments\MailFileFormat;
use App\Enums\MailClient\MailMigrationItemState;
use App\Exceptions\MailFileUnreadableException;
use App\Models\MailClient\{MailMessage, MailMigrationItem, MailMigrationRun};
use App\Models\Platform\User;
use App\Services\Attachments\Mail\MailFileReader;
use App\Services\MailClient\Dto\{MailAddress, OutgoingMail, RemoteAttachment};
use App\Services\MailClient\Exceptions\MailCapabilityMissingException;
use App\Services\MailClient\Imap\Dto\ImapMessageSummary;
use App\Services\MailClient\Imap\ImapMessageReader;
use App\Services\MailClient\Migration\Contracts\MailMigrationHandler;
use App\Services\MailClient\Migration\Dto\{MailMigrationEntry, MailMigrationOutcome};
use App\Services\MailClient\Migration\Exceptions\MailMigrationItemException;
use App\Services\MailClient\Migration\{MailMessageImporters, MailMigrationFiles, MailMigrationUpload};
use App\Services\MailClient\Smtp\OutgoingMimeBuilder;
use Carbon\CarbonImmutable;
use CommonToolkit\Exceptions\Parsers\{DocumentLimitExceededException, MalformedDocumentException};
use CommonToolkit\Helper\Data\{CryptoHelper, StringHelper};
use CommonToolkit\Helper\FileSystem\File;
use CommonToolkit\Parsers\MboxReader;
use DateTimeImmutable;
use ERRORToolkit\Exceptions\FileSystemException;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mime\Exception\RfcComplianceException;

/**
 * Mails aus `.eml`, `.msg`, `.mbox` oder einem ZIP damit. Eine `.eml` geht
 * unverändert zum Anbieter; fehlt ihr die Message-ID, bekommt sie eine aus dem
 * Inhalt (gleiche Datei, gleiche ID). Eine `.msg` wird über den Mail-Leser in
 * eine RFC-5322-Nachricht umgebaut — ein reiner RTF-Text und eingebettete Mails
 * gehen dabei nicht mit, das steht als Hinweis am Eintrag. Eine `.mbox` zerlegt
 * der `MboxReader`; jede Nachricht ist ein Eintrag wie eine `.eml`.
 */
final class MailMigrationMails implements MailMigrationHandler {
    /** Domäne erzeugter Message-IDs; `.invalid` ist nach RFC 2606 nie eine echte. */
    private const string GENERATED_ID_DOMAIN = 'migration.workdiary.invalid';

    private const int LOOKUP_CHUNK = 500;

    public function __construct(
        private readonly MailMigrationUpload $upload,
        private readonly MailFileReader $files,
        private readonly ImapMessageReader $headers,
        private readonly OutgoingMimeBuilder $builder,
        private readonly MailMigrationFiles $store,
        private readonly MailMessageImporters $importers,
    ) {}

    public function read(User $owner, MailMigrationRun $run, UploadedFile $file): array {
        $entries = [];
        $seen = [];
        $limit = MailFileReader::limits()['bytes'];
        $path = (string) $file->getRealPath();
        // Toolkit-Meldungen nennen den Namen der Zwischendatei, nie den Dateinamen der Person.
        $label = basename($path);
        try {
            if (strtolower($file->getClientOriginalExtension()) === 'mbox') {
                $this->readMbox($path, true, File::sanitizeDisplayName($file->getClientOriginalName()), $label, $limit, $run, $entries, $seen);
            } else {
                foreach ($this->upload->entries($file, ['eml', 'msg', 'mbox'], $limit) as $index => $entry) {
                    $bytes = $entry['bytes'];
                    if ($entry['extension'] === 'mbox' && $bytes !== null) {
                        $this->readMbox($bytes, false, $entry['name'], $label . '/' . ($index + 1), $limit, $run, $entries, $seen);

                        continue;
                    }
                    $entries[] = $this->entry($run, ['name' => $entry['name'], 'format' => $entry['extension']], $entry['extension'], $bytes, $seen);
                }
            }
        } catch (ValidationException $e) {
            foreach ($entries as $read) {
                $this->store->delete($read->filePath);
            }

            throw $e;
        }

        return $this->markCached($run, $entries);
    }

    /**
     * Jede Nachricht einer mbox läuft wie eine `.eml`. Der Leser streamt, eine
     * Nachricht über der Grenze überspringt er und meldet sie ohne Inhalt.
     *
     * @param  string  $source  Pfad der hochgeladenen Datei (in Stücken gelesen) oder Inhalt eines Archiveintrags
     * @param  string  $label  Name in Meldungen des Toolkits
     * @param  list<MailMigrationEntry>  $entries
     * @param  array<string, true>  $seen
     *
     * @throws ValidationException
     */
    private function readMbox(string $source, bool $isFile, string $name, string $label, int $limit, MailMigrationRun $run, array &$entries, array &$seen): void {
        $free = MailMigrationUpload::MAX_ENTRIES - count($entries);
        if ($free < 1) {
            throw MailMigrationUpload::reject('too_many', ['max' => MailMigrationUpload::MAX_ENTRIES]);
        }
        try {
            $messages = $isFile ? MboxReader::fromFile($source, $limit, $free) : MboxReader::fromString($source, $limit, $free, $label);
            foreach ($messages as $message) {
                $preview = ['name' => $name . ' #' . $message->getNumber(), 'format' => 'mbox'];
                $entries[] = $this->entry($run, $preview, 'eml', $message->isSkipped() ? null : (string) $message->getRaw(), $seen, $label . '#' . $message->getNumber(), $message->getEnvelopeDate());
            }
        } catch (DocumentLimitExceededException $e) {
            throw $e->getKind() === DocumentLimitExceededException::KIND_ENTRIES
                ? MailMigrationUpload::reject('too_many', ['max' => MailMigrationUpload::MAX_ENTRIES])
                : MailMigrationUpload::reject('too_large');
        } catch (MalformedDocumentException|FileSystemException) {
            throw MailMigrationUpload::reject('unreadable');
        }
    }

    /**
     * Eine Mail-Datei als Eintrag; der Inhalt wird sofort abgelegt, ein Archiv
     * läge sonst vollständig im Speicher.
     *
     * @param  array<string, mixed>  $preview
     * @param  string|null  $bytes  null = größer als die Grenze
     * @param  array<string, true>  $seen
     * @param  DateTimeImmutable|null  $envelopeDate  Datum der mbox-Trennzeile, Ersatz für eine fehlende Kopfzeile `Date`
     */
    private function entry(MailMigrationRun $run, array $preview, string $extension, ?string $bytes, array &$seen, ?string $documentName = null, ?DateTimeImmutable $envelopeDate = null): MailMigrationEntry {
        if ($bytes === null) {
            return MailMigrationEntry::failed($preview, 'too_large');
        }
        try {
            [$mime, $summary, $notices] = $extension === 'msg' ? $this->fromMsg($bytes) : $this->fromEml($bytes, $documentName, $envelopeDate);
        } catch (MailFileUnreadableException $e) {
            return MailMigrationEntry::failed($preview, 'file_' . $e->reason->value);
        } catch (MailMigrationItemException $e) {
            return MailMigrationEntry::failed($preview, $e->errorCode);
        }
        $preview += $summary + ['notices' => $notices, 'size' => strlen($mime)];
        $identity = (string) CryptoHelper::hash('<' . $summary['message_id'] . '>');
        if (isset($seen[$identity])) {
            return MailMigrationEntry::duplicate($preview + ['duplicate_of' => 'file'], $identity);
        }
        $seen[$identity] = true;

        return new MailMigrationEntry($preview, $identity, MailMigrationItemState::Pending, $this->store->put((int) $run->organization_id, $mime));
    }

    public function import(User $owner, MailMigrationRun $run, MailMigrationItem $item): MailMigrationOutcome {
        $account = $run->account;
        $folder = $run->folder;
        $importer = $account !== null ? $this->importers->for($account) : null;
        if ($account === null || $folder === null || $importer === null) {
            throw new MailCapabilityMissingException('import');
        }
        $mime = $this->store->get($item->file_path);
        if ($mime === null) {
            return MailMigrationOutcome::failed('stored_missing');
        }

        return $importer->importMessage($account, $folder, $mime, (bool) $run->option('mark_read', true))
            ? MailMigrationOutcome::done()
            : MailMigrationOutcome::duplicate();
    }

    /**
     * @return array{0: string, 1: array{subject: string|null, from: string|null, date: string|null, message_id: string}, 2: list<string>}
     *
     * @throws MailFileUnreadableException
     */
    private function fromEml(string $bytes, ?string $documentName = null, ?DateTimeImmutable $envelopeDate = null): array {
        $this->files->precheck($bytes, MailFileFormat::Eml, $documentName);
        $mime = (string) preg_replace('/\r\n|\r|\n/', "\r\n", $bytes);
        $end = strpos($mime, "\r\n\r\n");
        $header = $this->headers->header(new ImapMessageSummary(uid: 0, headers: $end === false ? $mime : substr($mime, 0, $end)));
        $notices = [];
        $sentAt = $header->sentAt;
        if ($sentAt === null && $envelopeDate !== null) {
            // Ohne Kopfzeile setzte der Server den Zeitpunkt der Übernahme.
            $sentAt = CarbonImmutable::instance($envelopeDate);
            $mime = 'Date: ' . $sentAt->format(DATE_RFC2822) . "\r\n" . $mime;
            $notices[] = 'date_from_envelope';
        }
        $messageId = trim((string) $header->internetMessageId, " \t<>");
        if ($messageId === '') {
            $messageId = $this->generatedId($bytes);
            $mime = 'Message-ID: <' . $messageId . ">\r\n" . $mime;
            $notices[] = 'message_id_added';
        }

        return [$mime, [
            'subject' => StringHelper::trimToNull($header->subject),
            'from' => $header->from?->address,
            'date' => ($sentAt ?? $header->receivedAt)?->utc()->toIso8601String(),
            'message_id' => $messageId,
        ], $notices];
    }

    /**
     * @return array{0: string, 1: array{subject: string|null, from: string|null, date: string|null, message_id: string}, 2: list<string>}
     *
     * @throws MailFileUnreadableException
     * @throws MailMigrationItemException
     */
    private function fromMsg(string $bytes): array {
        $this->files->precheck($bytes, MailFileFormat::Msg);
        $message = $this->files->read($bytes, MailFileFormat::Msg);
        $sender = trim((string) ($message->from['address'] ?? ''));
        if ($sender === '') {
            throw new MailMigrationItemException('no_sender');
        }

        $notices = [];
        $messageId = trim((string) $message->messageId, " \t<>");
        if ($messageId === '') {
            $messageId = $this->generatedId($bytes);
            $notices[] = 'message_id_added';
        }
        if ($message->hasRtf && $message->text === '' && $message->html === null) {
            $notices[] = 'rtf_only';
        }
        if ($message->textTruncated) {
            $notices[] = 'text_truncated';
        }
        $attachments = [];
        foreach ($message->attachments as $part) {
            if ($part->isMessage()) {
                $notices[] = 'nested_skipped';

                continue;
            }
            $attachments[] = new RemoteAttachment($part->name, null, $part->mime, $part->size, $part->contentId, $part->inline, $part->content);
        }
        if ($message->timestamp === null) {
            $notices[] = 'date_missing';
        }
        $date = $message->timestamp !== null ? CarbonImmutable::createFromTimestampUTC($message->timestamp) : CarbonImmutable::now('UTC');

        try {
            $mime = $this->builder->build(new OutgoingMail(
                from: new MailAddress($sender, StringHelper::trimToNull($message->from['name'] ?? null)),
                to: self::addresses($message->to),
                subject: $message->subject,
                messageId: $messageId,
                cc: self::addresses($message->cc),
                textBody: ! $message->textFromHtml && $message->text !== '' ? $message->text : null,
                htmlBody: $message->html,
                attachments: $attachments,
            ), $date);
        } catch (RfcComplianceException) {
            throw new MailMigrationItemException('invalid_address');
        }

        return [$mime, [
            'subject' => StringHelper::trimToNull($message->subject),
            'from' => $sender,
            'date' => $message->timestamp !== null ? $date->toIso8601String() : null,
            'message_id' => $messageId,
        ], array_values(array_unique($notices))];
    }

    /**
     * Liegt eine Message-ID schon im Zwischenspeicher des Zielkontos (in irgendeinem
     * Ordner), ist der Eintrag eine Dublette — eine Abfrage je Block.
     *
     * @param  list<MailMigrationEntry>  $entries
     * @return list<MailMigrationEntry>
     */
    private function markCached(MailMigrationRun $run, array $entries): array {
        $ids = [];
        foreach ($entries as $entry) {
            if ($entry->state === MailMigrationItemState::Pending) {
                $ids[] = '<' . $entry->preview['message_id'] . '>';
            }
        }
        $known = [];
        foreach (array_chunk(array_values(array_unique($ids)), self::LOOKUP_CHUNK) as $chunk) {
            foreach (MailMessage::query()->withoutGlobalScopes()->where('mail_account_id', $run->mail_account_id)->present()->whereIn('internet_message_id', $chunk)->pluck('internet_message_id') as $id) {
                $known[(string) $id] = true;
            }
        }
        if ($known === []) {
            return $entries;
        }

        return array_map(function (MailMigrationEntry $entry) use ($known): MailMigrationEntry {
            if ($entry->state !== MailMigrationItemState::Pending || ! isset($known['<' . $entry->preview['message_id'] . '>'])) {
                return $entry;
            }
            $this->store->delete($entry->filePath);

            return MailMigrationEntry::duplicate($entry->preview + ['duplicate_of' => 'mailbox'], $entry->identity);
        }, $entries);
    }

    private function generatedId(string $bytes): string {
        return substr((string) CryptoHelper::hash($bytes), 0, 40) . '@' . self::GENERATED_ID_DOMAIN;
    }

    /**
     * @param  list<array{name: string, address: string}>  $recipients
     * @return list<MailAddress>
     */
    private static function addresses(array $recipients): array {
        $out = [];
        foreach ($recipients as $recipient) {
            $address = trim($recipient['address']);
            if ($address !== '') {
                $out[] = new MailAddress($address, StringHelper::trimToNull($recipient['name']));
            }
        }

        return $out;
    }
}
