<?php
/*
 * Created on   : Thu Sep 24 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAttachmentsToDms.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Document\Mail;

use App\Enums\Document\DocumentType;
use App\Events\Document\MailAttachmentFiled;
use App\Models\Document\Document;
use App\Models\Integration\{ExternalReference, IntegrationInboxItem};
use App\Models\Platform\User;
use App\Services\Attachments\Mail\Dto\MailFilePart;
use App\Services\Document\DocumentService;
use App\Services\Mail\{MailAttachmentStore, MailIntakeService};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Mail-Anhänge ins DMS übernehmen: beim Intake persistierte (MVP-343),
 * idempotent je Message-ID + Index, und gewählte aus dem Mailclient (MVP-2044).
 */
class MailAttachmentsToDms {
    public const string DMS_EXTERNAL_TYPE = 'message-attachment';

    /** Quelle der Erstversion im Dokument-Audit und Herkunft im Verweis. */
    public const string MAILCLIENT_VERSION_SOURCE = 'mailclient';

    public function __construct(
        private readonly DocumentService $documents,
        private readonly MailAttachmentStore $store,
    ) {}

    /** @return list<Document> */
    /**
     * „Ins DMS übernehmen" (Option b): jeden persistierten Anhang als eigenes
     * Dokument (inkl. Erst-Version) mit Herkunftsvermerk anlegen. Idempotent über
     * eine {@see ExternalReference} je (Message-ID, Anhang-Index) — ein zweiter
     * Aufruf legt nichts doppelt an.
     *
     * @return list<Document>
     */
    public function importAttachmentsToDms(IntegrationInboxItem $item, User $actor, ?Model $documentable = null): array {
        if ($item->plugin_id !== MailIntakeService::PLUGIN_ID) {
            throw new RuntimeException('Kein E-Mail-Inbox-Eintrag.');
        }

        $messageId = (string) $item->external_id;
        $snapshot = (array) ($item->remote_snapshot ?? []);
        $subject = (string) ($snapshot['subject'] ?? '');

        $created = [];
        foreach ($this->store->storedAttachments($item) as $meta) {
            $externalId = $messageId . '#' . (int) ($meta['index'] ?? 0);

            $alreadyImported = ExternalReference::query()
                ->forPlugin($item->organization_id, MailIntakeService::PLUGIN_ID, self::DMS_EXTERNAL_TYPE)
                ->forExternalId($externalId)
                ->exists();
            if ($alreadyImported) {
                continue; // schon übernommen (Doppelauflösung)
            }

            $disk = (string) ($meta['disk'] ?? MailAttachmentStore::DISK);
            $source = (string) ($meta['stored_path'] ?? '');
            if ($source === '' || ! Storage::disk($disk)->exists($source)) {
                continue;
            }

            $mime = trim((string) ($meta['mime'] ?? ''));
            $upload = new UploadedFile(
                Storage::disk($disk)->path($source),
                (string) ($meta['original_name'] ?? 'anhang'),
                $mime !== '' ? $mime : null,
                null,
                true, // programmatischer Upload → is_uploaded_file()-Check überspringen
            );

            $document = $this->documents->create($documentable, $actor, $this->documentAttributes(
                (string) Storage::disk($disk)->get($source),
                $mime !== '' ? $mime : null,
                (string) ($meta['original_name'] ?? 'anhang'),
                Storage::disk($disk)->path($source),
                $subject,
                $messageId,
            ), $upload);

            ExternalReference::query()->create([
                'organization_id' => $item->organization_id,
                'plugin_id' => MailIntakeService::PLUGIN_ID,
                'external_type' => self::DMS_EXTERNAL_TYPE,
                'external_id' => $externalId,
                'referenceable_type' => $document->getMorphClass(),
                'referenceable_id' => $document->getKey(),
                'payload' => ['original_name' => $meta['original_name'] ?? null, 'message_id' => $messageId],
                'synced_at' => now(),
            ]);
            // Phase 206: Volltext für Mail-Anhänge (MVP-2081) — die Datei an der Notiz wird nicht ein zweites Mal gelesen.
            MailAttachmentFiled::dispatch((int) $item->organization_id, $externalId, (string) ($meta['original_name'] ?? ''));

            $created[] = $document;
        }

        return $created;
    }

    /**
     * Ein Anhang aus einem Postfach des Mailclients (MVP-2044) als Dokument am
     * Ziel: gleiche E-Rechnungs-Erkennung und Herkunft wie beim Mail-Eingang.
     * Den Inhalt hat der Aufrufer geladen und geprüft; ob dieselbe Mail am Ziel
     * schon liegt, entscheidet er über die Notiz.
     */
    public function importContent(Model $documentable, User $actor, MailFilePart $file, string $externalId, string $messageId, string $subject, bool $confidential = false, ?DocumentType $type = null, ?string $description = null, string $source = self::MAILCLIENT_VERSION_SOURCE): Document {
        $attributes = $this->documentAttributes($file->content, $file->mime !== '' ? $file->mime : null, $file->name, null, $subject, $messageId);
        // Phase 206: Anhänge verteilen (Feature 215, MVP-2063) — gewählte Dokumentart und Herkunft mit Pfad im Archiv.
        if ($type !== null) {
            $attributes['document_type'] = $type->value;
        }
        if ($description !== null) {
            $attributes['description'] = $description;
        }
        $document = $this->documents->createFromContents($documentable, $actor, [
            ...$attributes,
            'confidential' => $confidential,
            'version_source' => $source,
        ], $file->content, $file->name, $file->mime !== '' ? $file->mime : null);

        ExternalReference::query()->create([
            'organization_id' => $document->organization_id,
            'plugin_id' => MailIntakeService::PLUGIN_ID,
            'external_type' => self::DMS_EXTERNAL_TYPE,
            'external_id' => $externalId,
            'referenceable_type' => $document->getMorphClass(),
            'referenceable_id' => $document->getKey(),
            'payload' => ['original_name' => $file->name, 'message_id' => $messageId, 'source' => $source],
            'synced_at' => now(),
        ]);
        // Phase 206: Volltext für Mail-Anhänge (MVP-2081).
        MailAttachmentFiled::dispatch((int) $document->organization_id, $externalId, $file->name);

        return $document;
    }

    /**
     * Titel, Typ und Herkunftsvermerk: eine Eingangs-E-Rechnung (XML oder
     * ZUGFeRD-PDF, Nachtrag 045b) wird Typ Rechnung mit sprechendem Titel,
     * alles andere Typ Sonstiges unter dem Dateinamen.
     *
     * @return array{title: string, document_type: string, description: string}
     */
    private function documentAttributes(string $content, ?string $mime, string $name, ?string $path, string $subject, string $messageId): array {
        $documentType = DocumentType::Other;
        $title = $name;
        $parsedInvoice = app(\App\Services\Invoicing\EInvoice\IncomingEInvoiceService::class)->parse($content, $mime, $path);
        if ($parsedInvoice !== null) {
            $documentType = DocumentType::Invoice;
            $title = (string) __('E-Rechnung :number — :seller', [
                'number' => $parsedInvoice->getId(),
                'seller' => $parsedInvoice->getSeller()->getName(),
            ]);
        }

        return [
            'title' => $title,
            'document_type' => $documentType->value,
            'description' => (string) __('mail.dms.origin', ['subject' => $subject, 'message_id' => $messageId]),
        ];
    }
}
