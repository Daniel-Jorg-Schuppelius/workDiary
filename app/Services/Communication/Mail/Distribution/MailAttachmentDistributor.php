<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAttachmentDistributor.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Communication\Mail\Distribution;

use App\Enums\Diary\{DocumentReceiptSource, DocumentRequestStatus};
use App\Enums\Document\DocumentType;
use App\Enums\Mail\MailTrustReason;
use App\Models\Communication\CommunicationNote;
use App\Models\Customer\Customer;
use App\Models\Diary\{DiaryEntry, OrderDocumentRequest};
use App\Models\Document\Document;
use App\Models\Integration\{ExternalReference, IntegrationInboxItem};
use App\Models\Platform\User;
use App\Models\Scopes\OrganizationScope;
use App\Services\Attachments\FileAttacher;
use App\Services\Attachments\Mail\Dto\MailFilePart;
use App\Services\Diary\Documents\OrderDocumentChecklist;
use App\Services\Document\Mail\MailAttachmentsToDms;
use App\Services\Mail\{MailAttachmentStore, MailIntakeService};
use App\Services\Mail\Trust\MailAttachmentCheck;
use App\Support\SqidEncoder;
use CommonToolkit\Exceptions\Parsers\DocumentLimitExceededException;
use CommonToolkit\Helper\Data\{CryptoHelper, StringHelper};
use CommonToolkit\Helper\FileSystem\File;
use CommonToolkit\Helper\FileSystem\FileTypes\ZipFile;
use Illuminate\Support\Facades\{Gate, Storage};
use InvalidArgumentException;
use LengthException;
use Throwable;

/**
 * „Anhänge verteilen“ (Feature 215, MVP-2063): die Anhänge einer Mail im
 * Eingang oder an einer Kommunikationsnotiz einzeln auf Kunde, Auftrag oder
 * Position einer Anforderungsliste ablegen, mit Dokumentart. ZIP-Anhänge
 * werden mit Grenzen für Anzahl und Größe gelesen; Archive darin bleiben
 * zu. Die Herkunft nennt Mail und Pfad im Archiv, die Ablage läuft über
 * {@see MailAttachmentsToDms} (ein Verweis je Anhang und Pfad, also nie
 * doppelt). Gesperrte Anhänge aus der Echtheitsprüfung (Feature 214) erst
 * nach ihrer Freigabe.
 */
final class MailAttachmentDistributor {
    /** Höchstens so viele Dateien je ZIP-Anhang. */
    public const int MAX_ARCHIVE_ENTRIES = 100;

    /** Höchstens so viele Bytes entpackt je ZIP-Anhang. */
    public const int MAX_ARCHIVE_BYTES = 50 * 1024 * 1024;

    /** Übersprungene Einträge (Archive im Archiv, macOS-Begleitdateien) zählen gesondert, sonst füllten leere Einträge den Dialog. */
    public const int MAX_SKIPPED_ENTRIES = 1000;

    public const string VERSION_SOURCE = 'mail-distribution';

    /** Archive in einem Archiv werden nicht entpackt (Name oder Inhalt). */
    private const array ARCHIVE_EXTENSIONS = ['zip', 'zipx', '7z', 'rar', 'tar', 'gz', 'tgz', 'bz2', 'xz', 'jar', 'cab', 'iso', 'arj', 'lz', 'lzh', 'z'];

    private const array ARCHIVE_MIMES = [
        'application/zip', 'application/x-zip-compressed', 'application/x-7z-compressed', 'application/x-rar-compressed',
        'application/vnd.rar', 'application/x-rar', 'application/x-tar', 'application/gzip', 'application/x-gzip', 'application/x-bzip2',
        'application/x-xz', 'application/java-archive', 'application/vnd.ms-cab-compressed', 'application/x-iso9660-image',
    ];

    private const int MAX_EXTERNAL_ID = 255;

    public function __construct(
        private readonly MailAttachmentStore $store,
        private readonly MailAttachmentsToDms $documents,
        private readonly OrderDocumentChecklist $checklist,
        private readonly MailAttachmentCheck $check,
    ) {}

    public function itemSource(IntegrationInboxItem $item): MailPartSource {
        $snapshot = (array) ($item->remote_snapshot ?? []);
        $blocked = MailAttachmentStore::blockedKeys($snapshot);
        $files = [];
        foreach ($this->store->storedAttachments($item, withBlocked: true) as $meta) {
            $index = (string) (int) ($meta['index'] ?? 0);
            $files[] = [
                'id' => $index,
                'name' => (string) ($meta['original_name'] ?? 'anhang'),
                'mime' => (string) ($meta['mime'] ?? ''),
                'disk' => (string) ($meta['disk'] ?? MailAttachmentStore::DISK),
                'path' => (string) ($meta['stored_path'] ?? ''),
                'blocked' => in_array($index, $blocked, true),
            ];
        }

        return new MailPartSource((int) $item->organization_id, (string) $item->external_id, (string) ($snapshot['subject'] ?? $item->display_title ?? ''), $snapshot, $files, false);
    }

    /** Notiz mit Anhängen; die Sperren stehen im Verweis auf die Mail (Schnappschuss des Eingangs). */
    public function noteSource(CommunicationNote $note): MailPartSource {
        $reference = ExternalReference::query()->withoutGlobalScopes()
            ->where('organization_id', $note->organization_id)
            ->where('plugin_id', MailIntakeService::PLUGIN_ID)
            ->where('external_type', MailIntakeService::EXTERNAL_TYPE)
            ->forReferenceable($note)
            ->first();
        $snapshot = is_array($reference?->payload) ? $reference->payload : [];
        $messageId = (string) ($reference->external_id ?? '');
        // Sperre über den Index an der Datei (Phase 209, MVP-2108), bei älteren Dateien über den Namen.
        $blocked = MailAttachmentStore::blockedKeys($snapshot);
        $blockedNames = [];
        foreach ((array) ($snapshot['attachments'] ?? []) as $meta) {
            if (is_array($meta) && in_array((string) ($meta['index'] ?? ''), $blocked, true)) {
                $blockedNames[] = (string) ($meta['original_name'] ?? '');
            }
        }
        $files = [];
        foreach ($note->attachments()->orderBy('id')->get() as $attachment) {
            $files[] = [
                'id' => 'note-' . $attachment->id,
                'name' => (string) $attachment->original_name,
                'mime' => (string) ($attachment->mime ?? ''),
                'disk' => (string) $attachment->disk,
                'path' => (string) $attachment->path,
                'blocked' => $attachment->mail_part_key !== null
                    ? in_array($attachment->mail_part_key, $blocked, true)
                    : in_array((string) $attachment->original_name, $blockedNames, true),
            ];
        }

        return new MailPartSource((int) $note->organization_id, $messageId !== '' ? $messageId : 'note:' . $note->id, (string) $note->subject, $snapshot, $files, (bool) $note->confidential);
    }

    /**
     * Teile der Quelle: jeder Anhang, ZIP-Anhänge aufgelöst in ihre Dateien.
     * Inhalt nur für die genannten Teile, damit viele Archive nicht zugleich
     * im Speicher liegen.
     *
     * @param  list<string>  $contentFor  Teilschlüssel
     * @return list<MailPart>
     */
    public function parts(MailPartSource $source, array $contentFor = []): array {
        $contentFor = array_fill_keys($contentFor, true);
        $parts = [];
        foreach ($source->files as $file) {
            $blocked = $file['blocked'];
            $externalId = $source->messageId . '#' . $file['id'];
            $content = $file['path'] !== '' && Storage::disk($file['disk'])->exists($file['path']) ? (string) Storage::disk($file['disk'])->get($file['path']) : null;
            if ($content === null) {
                $parts[] = new MailPart($this->key($externalId), $file['name'], $file['mime'], 0, self::externalId($externalId), blocked: $blocked, refusal: 'missing');

                continue;
            }
            if ($this->isZip($file['name'], $file['mime'], $content)) {
                array_push($parts, ...$this->archiveParts($file, $externalId, $blocked, $contentFor));

                continue;
            }
            $key = $this->key($externalId);
            $parts[] = new MailPart($key, self::displayName($file['name']), $file['mime'], strlen($content), self::externalId($externalId), blocked: $blocked, content: isset($contentFor[$key]) ? $content : '');
        }

        return $parts;
    }

    /**
     * Ziel aus dem Formularwert (`customer:<sqid>`, `order:<sqid>`,
     * `position:<sqid>`) in der Organisation, nur mit Recht am Ziel: Dokument
     * anlegen und Kunde bzw. Auftrag sehen, für eine Position zusätzlich die
     * Liste des Auftrags pflegen.
     *
     * @return array{0: Customer|DiaryEntry, 1: OrderDocumentRequest|null}|null
     */
    public function target(User $actor, int $organizationId, string $value): ?array {
        [$kind, $sqid] = array_pad(explode(':', $value, 2), 2, '');
        $gate = Gate::forUser($actor);
        if ($sqid === '' || ! $gate->allows('create', Document::class)) {
            return null;
        }
        $sqids = app(SqidEncoder::class);

        switch ($kind) {
            case 'customer':
                $id = $sqids->decode(Customer::class, $sqid);
                $customer = $id !== null ? Customer::query()->withoutGlobalScope(OrganizationScope::class)->where('organization_id', $organizationId)->whereKey($id)->first() : null;

                return $customer instanceof Customer && $gate->allows('view', $customer) ? [$customer, null] : null;
            case 'order':
                $id = $sqids->decode(DiaryEntry::class, $sqid);
                $order = $id !== null ? DiaryEntry::query()->withoutGlobalScope(OrganizationScope::class)->where('organization_id', $organizationId)->whereKey($id)->first() : null;

                return $order instanceof DiaryEntry && $gate->allows('view', $order) ? [$order, null] : null;
            case 'position':
                $id = $sqids->decode(OrderDocumentRequest::class, $sqid);
                $position = $id !== null ? OrderDocumentRequest::query()->withoutGlobalScope(OrganizationScope::class)->where('organization_id', $organizationId)->whereKey($id)->first() : null;
                $order = $position instanceof OrderDocumentRequest
                    ? DiaryEntry::query()->withoutGlobalScope(OrganizationScope::class)->where('organization_id', $organizationId)->whereKey($position->diary_entry_id)->first()
                    : null;
                if (! $order instanceof DiaryEntry || ! in_array($position->status->value, DocumentRequestStatus::openValues(), true)) {
                    return null;
                }

                return $gate->allows('view', $order) && $gate->allows('pause', $order) ? [$order, $position] : null;
            default:
                return null;
        }
    }

    /**
     * Verteilt die gewählten Teile. Teile ohne Ziel, gesperrte, abgewiesene
     * und solche, deren Ziel die Person nicht bedienen darf, bleiben liegen.
     *
     * @param  array<string, array{target?: string|null, type?: string|null}>  $assignments  Teilschlüssel → Ziel und Dokumentart
     */
    public function distribute(User $actor, MailPartSource $source, array $assignments): MailDistributionResult {
        $result = new MailDistributionResult;
        $chosen = array_keys(array_filter($assignments, static fn (array $choice): bool => trim((string) ($choice['target'] ?? '')) !== ''));
        foreach ($this->parts($source, array_map('strval', $chosen)) as $part) {
            $choice = $assignments[$part->key] ?? null;
            $value = is_array($choice) ? trim((string) ($choice['target'] ?? '')) : '';
            if ($value === '') {
                continue;
            }
            if (! $part->distributable()) {
                $result->refused[] = $part->name;

                continue;
            }
            $target = $this->target($actor, $source->organizationId, $value);
            if ($target === null) {
                $result->denied[] = $part->name;

                continue;
            }
            [$documentable, $position] = $target;
            $existing = ExternalReference::query()
                ->forPlugin($source->organizationId, MailIntakeService::PLUGIN_ID, MailAttachmentsToDms::DMS_EXTERNAL_TYPE)
                ->forExternalId($part->externalId)
                ->exists();
            if ($existing) {
                $result->existing[] = $part->name;

                continue;
            }
            // Ohne Wahl erkennt der Import die Art selbst (E-Rechnung → Rechnung).
            $type = DocumentType::tryFrom((string) ($choice['type'] ?? ''));
            $document = $this->documents->importContent(
                $documentable,
                $actor,
                new MailFilePart($part->name, $part->mime, $part->size, content: $part->content, safe: true),
                $part->externalId,
                $source->messageId,
                $source->subject,
                $source->confidential,
                $type,
                $this->origin($source, $part),
                self::VERSION_SOURCE,
            );
            if ($position !== null) {
                $this->checklist->markReceived($position, DocumentReceiptSource::Mail, $actor, $document);
            }
            $result->filed[] = $document;
        }

        return $result;
    }

    /**
     * @param  array{id: string, name: string, mime: string, disk: string, path: string, blocked: bool}  $file
     * @param  array<string, true>  $contentFor
     * @return list<MailPart>
     */
    private function archiveParts(array $file, string $externalId, bool $blocked, array $contentFor): array {
        $nested = [];
        $skipped = 0;
        $skip = static function (string $path) use (&$nested, &$skipped): bool {
            $base = basename(str_replace('\\', '/', $path));
            $macOs = str_starts_with($path, '__MACOSX/') || str_starts_with($base, '._') || $base === '.DS_Store';
            $archive = ! $macOs && in_array(strtolower(pathinfo($base, PATHINFO_EXTENSION)), self::ARCHIVE_EXTENSIONS, true);
            if (! $macOs && ! $archive) {
                return false;
            }
            if (++$skipped > self::MAX_SKIPPED_ENTRIES || ($archive && count($nested) >= self::MAX_ARCHIVE_ENTRIES)) {
                throw new LengthException('Zu viele übersprungene Einträge im Archiv.');
            }
            // Begleitdateien von macOS gehören nicht zum Inhalt, Archive im Archiv bleiben zu.
            if ($archive) {
                $nested[] = $path;
            }

            return true;
        };
        $archiveName = self::displayName($file['name']);
        try {
            $entries = ZipFile::readEntriesFromFile(Storage::disk($file['disk'])->path($file['path']), self::MAX_ARCHIVE_ENTRIES, self::MAX_ARCHIVE_BYTES, $skip);
        } catch (DocumentLimitExceededException|LengthException) {
            return [new MailPart($this->key($externalId), $archiveName, $file['mime'], 0, self::externalId($externalId), blocked: $blocked, refusal: 'archive_limit')];
        } catch (InvalidArgumentException) {
            return [new MailPart($this->key($externalId), $archiveName, $file['mime'], 0, self::externalId($externalId), blocked: $blocked, refusal: 'archive_unsafe')];
        } catch (Throwable) {
            return [new MailPart($this->key($externalId), $archiveName, $file['mime'], 0, self::externalId($externalId), blocked: $blocked, refusal: 'archive_unreadable')];
        }

        $maxBytes = (int) config('mail_intake.attachments.max_bytes', 25 * 1024 * 1024);
        $allowed = array_values(array_diff(array_map('strtolower', (array) config('mail_intake.attachments.allowed_mimes', [])), self::ARCHIVE_MIMES));
        $parts = [];
        foreach ($entries as $path => $content) {
            $entryId = $externalId . '/' . $path;
            $mime = $content === '' ? 'application/octet-stream' : strtolower((string) (File::mimeTypeFromContent($content) ?: 'application/octet-stream'));
            // Dieselbe Gefahrenprüfung wie für einen Anhang der Mail: ein Skript im ZIP ist sonst nur „Text“.
            $danger = $this->check->classify((string) $path, $content);
            $refusal = match (true) {
                in_array($danger, [MailTrustReason::AttachmentExecutable, MailTrustReason::AttachmentDisguised], true) => 'dangerous',
                in_array($mime, self::ARCHIVE_MIMES, true) => 'nested_archive',
                strlen($content) > $maxBytes => 'size',
                ! in_array($mime, $allowed, true) => 'mime',
                default => null,
            };
            $key = $this->key($entryId);
            $parts[] = new MailPart($key, self::displayName((string) $path), $mime, strlen($content), self::externalId($entryId), $archiveName, (string) $path, $blocked, $refusal, $refusal === null && isset($contentFor[$key]) ? $content : '');
        }
        foreach ($nested as $path) {
            $entryId = $externalId . '/' . $path;
            $parts[] = new MailPart($this->key($entryId), self::displayName($path), '', 0, self::externalId($entryId), $archiveName, $path, $blocked, 'nested_archive');
        }

        return $parts;
    }

    /** ZIP nach Name oder Angabe und zugleich nach Inhalt — Office-Dateien sind auch ZIPs, aber keine Archive. */
    private function isZip(string $name, string $mime, string $content): bool {
        $declared = strtolower(pathinfo($name, PATHINFO_EXTENSION)) === 'zip' || in_array(strtolower($mime), ['application/zip', 'application/x-zip-compressed'], true);

        return $declared && $content !== '' && in_array(File::mimeTypeFromContent($content), ['application/zip', 'application/x-zip-compressed'], true);
    }

    private function origin(MailPartSource $source, MailPart $part): string {
        $values = ['subject' => $source->subject, 'message_id' => $source->messageId];

        return $part->archivePath !== null
            ? (string) __('mail_filing.distribute.origin_archive', [...$values, 'archive' => (string) $part->archiveName, 'path' => $part->archivePath])
            : (string) __('mail_filing.distribute.origin', $values);
    }

    private function key(string $externalId): string {
        return substr((string) CryptoHelper::hash($externalId), 0, 16);
    }

    /** Verweise haben 255 Zeichen; lange Pfade enden in einer Prüfsumme, damit zwei nie zusammenfallen. */
    private static function externalId(string $id): string {
        return strlen($id) <= self::MAX_EXTERNAL_ID ? $id : substr($id, 0, self::MAX_EXTERNAL_ID - 65) . '#' . (string) CryptoHelper::hash($id);
    }

    /** Dateiname wie bei der Ablage: ohne Pfad, Steuer- und Formatzeichen. */
    private static function displayName(string $path): string {
        return StringHelper::truncate(FileAttacher::displayName($path, 'anhang'), 180, '…');
    }
}
