<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAttachmentTexts.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Communication\Mail;

use App\Enums\Attachments\AttachmentTextFailure;
use App\Enums\Communication\CommunicationNoteType;
use App\Enums\Document\DocumentTextFailure;
use App\Enums\Mail\MailTrustReason;
use App\Exceptions\DocumentTextUnavailableException;
use App\Jobs\Communication\ExtractMailAttachmentTextJob;
use App\Models\Attachments\{Attachment, AttachmentFileText};
use App\Models\Communication\CommunicationNote;
use App\Models\Document\Document;
use App\Models\Integration\ExternalReference;
use App\Models\Scopes\OrganizationScope;
use App\Services\Attachments\Mail\Dto\{MailFileMessage, MailFilePart};
use App\Services\Attachments\Mail\{MailAttachmentContents, MailFileReader};
use App\Services\Document\DocumentTextExtractor;
use App\Services\Document\Mail\MailAttachmentsToDms;
use App\Services\Mail\{MailAttachmentStore, MailIntakeService, ParsedMessage};
use App\Services\Mail\Trust\MailAttachmentCheck;
use App\Support\MorphMap;
use CommonToolkit\Helper\Data\StringHelper;
use CommonToolkit\Helper\FileSystem\{File as ToolkitFile, Folder};
use Illuminate\Support\Facades\Storage;

/**
 * Volltext der Anhänge abgelegter Mails (MVP-2081): Dateien an E-Mail-Notizen
 * (Mail-Eingang, Mailclient, Rechnungsnachfrage) und die Anhänge abgelegter
 * Mail-Dateien (Feature 204). Gelesen wird mit dem Extraktor des DMS und
 * dessen Grenzen; gefunden wird der Text über die Anhangsuche mit dem
 * Leserecht des Trägers.
 *
 * Nie gelesen werden gesperrte Anhänge (Feature 214) und Anhänge, die als
 * DMS-Dokument abgelegt sind — deren Text trägt das Dokument.
 */
final class MailAttachmentTexts {
    private const string TEMP_DIR = 'app/tmp';

    public function __construct(
        private readonly DocumentTextExtractor $extractor,
        private readonly MailAttachmentContents $contents,
        private readonly MailAttachmentCheck $check,
        private readonly MailToCommunicationNote $notes,
    ) {}

    /** Datei an einer E-Mail-Notiz (Mail-Dateien laufen über {@see MailAttachmentContents}). */
    public function coversNoteFile(Attachment $attachment): bool {
        if ($attachment->mailFormat() !== null || ! MorphMap::is($attachment->attachable_type, CommunicationNote::class)) {
            return false;
        }
        $note = $this->noteOf($attachment);

        return $note !== null && $note->type === CommunicationNoteType::Email;
    }

    /**
     * Lesen anstoßen, falls noch nie geschehen; die Zeile verhindert jedes
     * zweite Anstoßen. Wie beim DMS (`search.indexing`) unterbleibt die
     * Extraktion, wenn die Suche über Dateitext abgeschaltet ist.
     */
    public function queue(Attachment $attachment): bool {
        if (! config('search.indexing', true)) {
            return false;
        }
        $text = AttachmentFileText::query()->withoutGlobalScopes()->createOrFirst(
            ['attachment_id' => (int) $attachment->id],
            ['organization_id' => $attachment->organization_id],
        );
        if (! $text->wasRecentlyCreated) {
            return false;
        }
        ExtractMailAttachmentTextJob::dispatch((int) $attachment->id)->afterCommit();

        return true;
    }

    /** Die eine Lesung (im Job). */
    public function extract(Attachment $attachment): void {
        $row = AttachmentFileText::query()->withoutGlobalScopes()->createOrFirst(
            ['attachment_id' => (int) $attachment->id],
            ['organization_id' => $attachment->organization_id],
        );
        if (! $row->isPending()) {
            return;
        }

        [$text, $failure] = $attachment->mailFormat() !== null ? $this->mailFileText($attachment) : $this->noteFileText($attachment);
        $this->finish($row, $text, $failure);
    }

    /** Abbruch des Jobs: offene Lesung als abgebrochen festhalten. */
    public function markAborted(int $attachmentId): void {
        $row = AttachmentFileText::query()->withoutGlobalScopes()->where('attachment_id', $attachmentId)->first();
        if ($row !== null && $row->isPending()) {
            $this->finish($row, null, AttachmentTextFailure::Aborted);
        }
    }

    /**
     * Ein Mail-Anhang ist ins DMS gegangen: die Datei an der Notiz derselben
     * Mail verliert ihren eigenen Text, gleich ob sie schon gelesen war.
     */
    public function documentFiled(int $organizationId, string $documentExternalId, string $originalName): void {
        $document = ExternalReference::query()
            ->forPlugin($organizationId, MailIntakeService::PLUGIN_ID, MailAttachmentsToDms::DMS_EXTERNAL_TYPE)
            ->forExternalId($documentExternalId)
            ->first(['payload']);
        $indexed = $this->indexed(is_array($document?->payload) ? $document->payload : []);

        foreach ($this->noteFilesOf($organizationId, $documentExternalId, $originalName, $indexed) as [$attachment]) {
            AttachmentFileText::query()->withoutGlobalScopes()->updateOrCreate(
                ['attachment_id' => (int) $attachment->id],
                ['organization_id' => $attachment->organization_id, 'text' => null, 'failure_reason' => AttachmentTextFailure::FiledAsDocument, 'extracted_at' => now()],
            );
        }
    }

    /**
     * Phase 209 (MVP-2108): Das DMS-Dokument eines Mail-Anhangs ist gelöscht —
     * die Datei an der Notiz wird wieder gelesen, sofern kein anderes Dokument
     * derselben Mail sie abdeckt.
     */
    public function documentRemoved(int $organizationId, int $documentId): void {
        $references = ExternalReference::query()
            ->forPlugin($organizationId, MailIntakeService::PLUGIN_ID, MailAttachmentsToDms::DMS_EXTERNAL_TYPE)
            ->forReferenceableType(Document::class)
            ->where('referenceable_id', $documentId)
            ->get(['external_id', 'payload']);

        foreach ($references as $document) {
            $payload = is_array($document->payload) ? $document->payload : [];
            $files = $this->noteFilesOf($organizationId, (string) $document->external_id, (string) ($payload['original_name'] ?? ''), $this->indexed($payload));
            foreach ($files as [$attachment, $mail]) {
                $row = AttachmentFileText::query()->withoutGlobalScopes()->where('attachment_id', $attachment->id)->first();
                if ($row?->failure_reason !== AttachmentTextFailure::FiledAsDocument || ($mail !== null && $this->filedAsDocument($attachment, $mail))) {
                    continue;
                }
                $row->delete();
                $this->queue($attachment);
            }
        }
    }

    /**
     * Dateien an den Notizen der Mail, die das Dokument abdeckt.
     *
     * @return list<array{0: Attachment, 1: ?ExternalReference}>
     */
    private function noteFilesOf(int $organizationId, string $documentExternalId, string $originalName, bool $indexed): array {
        $mailIds = [];
        $offset = 0;
        while (($hash = strpos($documentExternalId, '#', $offset)) !== false) {
            $mailIds[] = substr($documentExternalId, 0, $hash);
            $offset = $hash + 1;
        }
        if ($mailIds === []) {
            return [];
        }

        $files = [];
        foreach ($this->notes->notesForMail($organizationId, ...$mailIds) as $note) {
            $reference = $this->mailReference($note);
            $suffix = (string) $this->suffixAfterMail($documentExternalId, $reference);
            foreach ($note->attachments()->withoutGlobalScopes()->get() as $attachment) {
                if ($attachment->mailFormat() === null && $this->matchesDocument($attachment, $suffix, $originalName, $indexed)) {
                    $files[] = [$attachment, $reference];
                }
            }
        }

        return $files;
    }

    /**
     * Verweise des Mail-Eingangs und des Verteilens zählen nach dem Index des Anhangs, der Mailclient nach seiner Teil-ID.
     *
     * @param array<array-key, mixed> $payload
     */
    private function indexed(array $payload): bool {
        return ($payload['source'] ?? null) !== MailAttachmentsToDms::MAILCLIENT_VERSION_SOURCE;
    }

    /** @return array{0: ?string, 1: ?AttachmentTextFailure} */
    private function noteFileText(Attachment $attachment): array {
        $note = $this->noteOf($attachment);
        $reference = $note !== null ? $this->mailReference($note) : null;
        if ($this->blockedByVerdict($attachment, $reference)) {
            return [null, AttachmentTextFailure::Blocked];
        }
        if ($reference !== null && $this->filedAsDocument($attachment, $reference)) {
            return [null, AttachmentTextFailure::FiledAsDocument];
        }

        $disk = Storage::disk((string) $attachment->disk);
        if (! $disk->exists((string) $attachment->path)) {
            return [null, AttachmentTextFailure::Missing];
        }
        $path = $disk->path((string) $attachment->path);
        // Erst die Größe, dann der Inhalt: eine zu große Datei wird gar nicht erst geladen.
        if (ToolkitFile::size($path) <= (int) config('media.text_extraction.max_bytes', 50 * 1024 * 1024)
            && $this->blockedByContent((string) $attachment->original_name, ToolkitFile::read($path))) {
            return [null, AttachmentTextFailure::Blocked];
        }

        try {
            return [$this->extractor->extractFile($path, (string) $attachment->original_name, (string) $attachment->mime), null];
        } catch (DocumentTextUnavailableException $e) {
            return [null, AttachmentTextFailure::fromDocument($e->reason)];
        }
    }

    /**
     * Anhänge einer abgelegten Mail-Datei, eingebettete Mails eingeschlossen;
     * nur Teile auf der Positivliste und ohne Programmkopf.
     *
     * @return array{0: ?string, 1: ?AttachmentTextFailure}
     */
    private function mailFileText(Attachment $attachment): array {
        $message = $this->contents->message($attachment);
        if ($message === null) {
            return [null, AttachmentTextFailure::Missing];
        }

        $blocks = [];
        $blocked = false;
        $tooLarge = false;
        foreach ($this->fileParts($message, '') as $path => $part) {
            $content = $this->contents->partContent($attachment, $path);
            if ($content === null) {
                continue;
            }
            if (! $part->safe || $this->blockedByContent($part->name, $content)) {
                $blocked = true;

                continue;
            }
            try {
                $blocks[] = $part->name . "\n" . $this->extractContent($content, $part->name, $part->mime);
            } catch (DocumentTextUnavailableException $e) {
                $tooLarge = $tooLarge || in_array($e->reason, [DocumentTextFailure::TooLarge, DocumentTextFailure::TooManyPages], true);
            }
        }

        if ($blocks !== []) {
            return [StringHelper::truncate(implode("\n\n", $blocks), MailFileReader::MAX_TEXT_CHARS, ''), null];
        }

        return [null, match (true) {
            $tooLarge => AttachmentTextFailure::TooLarge,
            $blocked => AttachmentTextFailure::Blocked,
            default => AttachmentTextFailure::Empty,
        }];
    }

    /** @return iterable<string, MailFilePart> Pfad wie „1“, „2.0“ → Datei-Teil */
    private function fileParts(MailFileMessage $message, string $prefix): iterable {
        foreach ($message->attachments as $index => $part) {
            $path = $prefix === '' ? (string) $index : $prefix . '.' . $index;
            if ($part->message !== null) {
                yield from $this->fileParts($part->message, $path);
            } elseif (preg_match(MailFileMessage::PART_PATH_PATTERN, $path) === 1) {
                yield $path => $part;
            }
        }
    }

    /** @throws DocumentTextUnavailableException */
    private function extractContent(string $content, string $name, string $mime): string {
        $directory = storage_path(self::TEMP_DIR);
        if (! Folder::exists($directory)) {
            Folder::create($directory, 0755, true);
        }
        $extension = mb_strtolower((string) preg_replace('/[^A-Za-z0-9]/', '', pathinfo($name, PATHINFO_EXTENSION)));

        return ToolkitFile::withTemp(
            $content,
            fn (string $path): string => $this->extractor->extractFile($path, $name, $mime),
            'mail-part-',
            $extension !== '' ? $extension : null,
            $directory,
        );
    }

    /** Vom Urteil der Echtheitsprüfung gesperrt und nicht freigegeben; ohne Index an der Datei zählt der Name. */
    private function blockedByVerdict(Attachment $attachment, ?ExternalReference $reference): bool {
        $snapshot = is_array($reference?->payload) ? $reference->payload : [];
        $blocked = MailAttachmentStore::blockedKeys($snapshot);
        if ($blocked === []) {
            return false;
        }
        if ($attachment->mail_part_key !== null) {
            return in_array($attachment->mail_part_key, $blocked, true);
        }
        foreach ((array) ($snapshot['attachments'] ?? []) as $meta) {
            if (is_array($meta) && in_array((string) ($meta['index'] ?? ''), $blocked, true)
                && (string) ($meta['original_name'] ?? '') === (string) $attachment->original_name) {
                return true;
            }
        }

        return false;
    }

    /** Programm oder getarntes Programm — dieselbe Prüfung wie im Mail-Eingang. */
    private function blockedByContent(string $name, string $content): bool {
        return in_array($this->check->classify($name, $content), [MailTrustReason::AttachmentExecutable, MailTrustReason::AttachmentDisguised], true);
    }

    /** Liegt diese Datei derselben Mail schon als (nicht gelöschtes) DMS-Dokument vor? */
    private function filedAsDocument(Attachment $attachment, ExternalReference $reference): bool {
        $mailId = (string) $reference->external_id;
        $bare = ParsedMessage::bareMessageId($mailId);
        $prefixes = array_values(array_unique(array_filter([$mailId, $bare, $bare !== null ? '<' . $bare . '>' : null])));
        if ($prefixes === []) {
            return false;
        }

        $documents = ExternalReference::query()
            ->forPlugin($attachment->organization_id, MailIntakeService::PLUGIN_ID, MailAttachmentsToDms::DMS_EXTERNAL_TYPE)
            ->forReferenceableType(Document::class)
            ->where(function ($q) use ($prefixes): void {
                foreach ($prefixes as $prefix) {
                    $q->orWhereLikeEscaped('external_id', $prefix . '#', 'prefix');
                }
            })
            ->get(['external_id', 'payload', 'referenceable_id']);

        foreach ($documents as $document) {
            $payload = is_array($document->payload) ? $document->payload : [];
            if ($this->matchesDocument($attachment, (string) $this->suffixAfterMail((string) $document->external_id, $reference), (string) ($payload['original_name'] ?? ''), $this->indexed($payload))
                && Document::query()->withoutGlobalScope(OrganizationScope::class)->whereKey($document->referenceable_id)->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Verteilen nennt die Notiz-Datei (`note-<id>`), der Mail-Eingang den Index
     * des Anhangs — an der Datei seit Phase 209 als `mail_part_key` (MVP-2108).
     * Ohne Schlüssel zählt der Name, aber nur, wenn er an der Notiz einmalig ist.
     */
    private function matchesDocument(Attachment $attachment, string $suffix, string $originalName, bool $indexed): bool {
        if ($suffix === 'note-' . $attachment->id) {
            return true;
        }
        if ($indexed && $attachment->mail_part_key !== null && ! str_starts_with($suffix, 'note-')) {
            return $suffix === $attachment->mail_part_key;
        }

        return $originalName !== '' && $originalName === (string) $attachment->original_name
            && Attachment::query()->withoutGlobalScopes()
                ->where('attachable_type', $attachment->attachable_type)
                ->where('attachable_id', $attachment->attachable_id)
                ->where('original_name', $attachment->original_name)
                ->count() === 1;
    }

    /** Teil des Dokumentverweises hinter `<Mail>#`, gleich in welcher Schreibweise der Message-ID. */
    private function suffixAfterMail(string $documentExternalId, ?ExternalReference $reference): ?string {
        $bare = ParsedMessage::bareMessageId((string) ($reference->external_id ?? ''));
        if ($bare === null) {
            return null;
        }
        foreach ([(string) $reference?->external_id, $bare, '<' . $bare . '>'] as $prefix) {
            if (str_starts_with($documentExternalId, $prefix . '#')) {
                return substr($documentExternalId, strlen($prefix) + 1);
            }
        }

        return null;
    }

    private function mailReference(CommunicationNote $note): ?ExternalReference {
        return ExternalReference::query()
            ->forPlugin($note->organization_id, MailIntakeService::PLUGIN_ID, MailIntakeService::EXTERNAL_TYPE)
            ->forReferenceable($note)
            ->first();
    }

    private function noteOf(Attachment $attachment): ?CommunicationNote {
        return CommunicationNote::query()->withoutGlobalScopes()->whereNull('deleted_at')->find($attachment->attachable_id);
    }

    /** Nur eine offene Zeile wird geschrieben: ein inzwischen abgelegtes Dokument überstimmt die Lesung. */
    private function finish(AttachmentFileText $row, ?string $text, ?AttachmentTextFailure $failure): void {
        AttachmentFileText::query()->withoutGlobalScopes()
            ->whereKey($row->id)
            ->whereNull('extracted_at')
            ->whereNull('failure_reason')
            ->update(['text' => $text, 'failure_reason' => $failure?->value, 'extracted_at' => now(), 'updated_at' => now()]);
    }
}
