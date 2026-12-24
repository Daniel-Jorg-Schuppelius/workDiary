<?php
/*
 * Created on   : Wed Jun 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DocumentService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Services\Document;

use App\Enums\Document\{DocumentStatus, DocumentType};
use App\Events\Document\DocumentDeleted;
use App\Jobs\ExtractDocumentTextJob;
use App\Models\Document\{Document, DocumentVersion};
use App\Models\Platform\User;
use App\Services\Attachments\FileAttacher;
use CommonToolkit\Helper\FileSystem\File;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\{Carbon, Str};
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Validation\ValidationException;

/**
 * Domain-Service für das Dokumentenmanagement (MVP-031).
 *
 * Versionierung ist append-only: jede Datei landet als neue
 * DocumentVersion, `current_version_id` zeigt auf die jüngste. Die
 * Versionshistorie IST die fachliche Historie — es gibt bewusst keine
 * eigene Event-Tabelle; Audit läuft über den Auditable-Trait plus
 * gezielte audit()-Events für Archivierung/Löschung.
 *
 * Dateien werden über denselben Storage-Mechanismus wie Attachments
 * abgelegt (Disk `local`, Date-Buckets, UUID-Dateinamen — siehe
 * ../WorkDiary-Architecture/security/adr-attachment-paths.md: kein Org-Präfix, Mandanten-
 * trennung ausschließlich auf Anwendungsebene).
 */
class DocumentService implements \App\Plugins\Support\Mirror\Contracts\DocumentVersionImporter {
    /**
     * Legt ein Dokument inkl. Erst-Version aus dem Upload an.
     *
     * @param  Model|null  $documentable  Customer, Project, DiaryEntry oder Asset — null = freies Dokument
     * @param  array<string, mixed>  $attributes
     */
    public function create(?Model $documentable, User $creator, array $attributes, UploadedFile $file): Document {
        $type = $this->parseType((string) ($attributes['document_type'] ?? ''));
        $status = DocumentStatus::tryFrom((string) ($attributes['status'] ?? DocumentStatus::Active->value))
            ?? DocumentStatus::Active;
        [$validFrom, $validUntil] = $this->parseValidity($attributes);

        $document = DB::transaction(function () use ($documentable, $creator, $attributes, $type, $status, $validFrom, $validUntil, $file): Document {
            $document = Document::query()->create([
                'organization_id' => $documentable?->getAttribute('organization_id') ?: $creator->organization_id,
                'documentable_type' => $documentable?->getMorphClass(),
                'documentable_id' => $documentable?->getKey(),
                'title' => $attributes['title'],
                'document_type' => $type->value,
                'status' => $status->value,
                'valid_from' => $validFrom,
                'valid_until' => $validUntil,
                'description' => $attributes['description'] ?? null,
                'created_by_user_id' => $creator->id,
                // Vertraulichkeitsmerkmal (Vollaudit 2026-07, N10).
                'confidential' => (bool) ($attributes['confidential'] ?? false),
                // Personalakte (Feature 141): Kategorie + Aufbewahrungsende, sonst null.
                'hr_category' => $attributes['hr_category'] ?? null,
                'retention_until' => $attributes['retention_until'] ?? null,
            ]);

            $this->storeVersion($document, $creator, $file, 1, $attributes['version_note'] ?? null);
            if (array_key_exists('tags', $attributes)) {
                $document->syncTagNames((string) $attributes['tags']);
            }

            return $document->fresh(['currentVersion']) ?? $document;
        });

        // Telemetry-Light (Feature 036): aggregierter Org-Tageszähler, fire-and-forget.
        app(\App\Services\Metrics\OperationsMetricsService::class)->increment('documents.created', (int) $document->organization_id);

        return $document;
    }

    /**
     * Legt ein Dokument inkl. Erst-Version aus einem bereits vorliegenden
     * Inhalts-String an (statt einer UploadedFile) — für app-generierte
     * Dateien wie den Entsorgungs-Kundennachweis (Feature 100). Metadaten
     * analog {@see create()}, Speicherung analog {@see addVersionFromContents()}.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function createFromContents(?Model $documentable, User $creator, array $attributes, string $contents, string $originalName, ?string $mime = null): Document {
        $type = $this->parseType((string) ($attributes['document_type'] ?? ''));
        $status = DocumentStatus::tryFrom((string) ($attributes['status'] ?? DocumentStatus::Active->value))
            ?? DocumentStatus::Active;
        [$validFrom, $validUntil] = $this->parseValidity($attributes);

        $document = DB::transaction(function () use ($documentable, $creator, $attributes, $type, $status, $validFrom, $validUntil, $contents, $originalName, $mime): Document {
            $document = Document::query()->create([
                'organization_id' => $documentable?->getAttribute('organization_id') ?: $creator->organization_id,
                'documentable_type' => $documentable?->getMorphClass(),
                'documentable_id' => $documentable?->getKey(),
                'title' => $attributes['title'],
                'document_type' => $type->value,
                'status' => $status->value,
                'valid_from' => $validFrom,
                'valid_until' => $validUntil,
                'description' => $attributes['description'] ?? null,
                'created_by_user_id' => $creator->id,
                'confidential' => (bool) ($attributes['confidential'] ?? false),
                'hr_category' => $attributes['hr_category'] ?? null,
                'retention_until' => $attributes['retention_until'] ?? null,
            ]);

            // `version_source` nennt im Audit, woher der Inhalt kam (etwa eine Übernahme aus dem Mailclient).
            $this->addVersionFromContents($document, $creator, $contents, $originalName, $mime, $attributes['version_note'] ?? null, (string) ($attributes['version_source'] ?? 'generated'));

            return $document->fresh(['currentVersion']) ?? $document;
        });

        app(\App\Services\Metrics\OperationsMetricsService::class)->increment('documents.created', (int) $document->organization_id);

        return $document;
    }

    /**
     * Hängt eine neue Datei-Version an (version_no hochzählen,
     * current_version_id umsetzen).
     */
    public function addVersion(Document $document, User $actor, UploadedFile $file, ?string $note = null): DocumentVersion {
        return DB::transaction(function () use ($document, $actor, $file, $note): DocumentVersion {
            $nextNo = (int) $document->versions()->max('version_no') + 1;

            return $this->storeVersion($document, $actor, $file, $nextNo, $note);
        });
    }

    /**
     * Hängt eine neue Version aus einem bereits vorliegenden Inhalts-String an
     * (statt einer UploadedFile) — etwa ein von WebDAV heruntergeladenes Dokument
     * bei der Konfliktauflösung „Remote als neue lokale Version importieren"
     * (Feature 058, Rang 18). Speicherung/Versionierung analog {@see storeVersion}.
     */
    public function addVersionFromContents(Document $document, User $actor, string $contents, string $originalName, ?string $mime = null, ?string $note = null, string $source = 'webdav-import'): DocumentVersion {
        return DB::transaction(function () use ($document, $actor, $contents, $originalName, $mime, $note, $source): DocumentVersion {
            $nextNo = (int) $document->versions()->max('version_no') + 1;

            $ext = '';
            if (str_contains($originalName, '.')) {
                $candidate = strtolower((string) Str::of($originalName)->afterLast('.'));
                if (preg_match('/^[a-z0-9]{1,8}$/', $candidate) === 1) {
                    $ext = '.' . $candidate;
                }
            }
            $folder = 'documents/' . now()->format('Y/m');
            $filename = Str::uuid()->toString() . $ext;
            $path = $folder . '/' . $filename;
            Storage::disk('local')->put($path, $contents);

            /** @var DocumentVersion $version */
            $version = $document->versions()->create([
                'version_no' => $nextNo,
                'disk' => 'local',
                'path' => $path,
                'original_name' => File::sanitizeDisplayName($originalName),
                'mime' => $mime !== null && $mime !== '' ? $mime : 'application/octet-stream',
                'size' => strlen($contents),
                'uploaded_by_user_id' => $actor->id,
                'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
            ]);

            $document->forceFill(['current_version_id' => $version->id])->save();

            $document->audit('document.version.added', [
                'actor_user_id' => $actor->id,
                'version_no' => $nextNo,
                'original_name' => $version->original_name,
                'source' => $source,
            ]);

            $this->queueTextExtraction($version);

            return $version;
        });
    }

    /**
     * Legt ein Dokument aus einer bereits gespeicherten Datei an (MVP-1076:
     * Produktionsdatei aus einem Kundeneingang). Metadaten wie {@see create()},
     * die Datei wird kopiert — die Quelle bleibt unverändert.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function createFromStoredFile(?Model $documentable, User $creator, array $attributes, string $disk, string $path, string $originalName, ?string $mime = null): Document {
        $type = $this->parseType((string) ($attributes['document_type'] ?? ''));

        $document = DB::transaction(function () use ($documentable, $creator, $attributes, $type, $disk, $path, $originalName, $mime): Document {
            $document = Document::query()->create([
                'organization_id' => $documentable?->getAttribute('organization_id') ?: $creator->organization_id,
                'documentable_type' => $documentable?->getMorphClass(),
                'documentable_id' => $documentable?->getKey(),
                'title' => $attributes['title'],
                'document_type' => $type->value,
                'status' => DocumentStatus::Active->value,
                'description' => $attributes['description'] ?? null,
                'created_by_user_id' => $creator->id,
                'confidential' => (bool) ($attributes['confidential'] ?? false),
            ]);

            $this->addVersionFromStoredFile($document, $creator, $disk, $path, $originalName, $mime, $attributes['version_note'] ?? null);

            return $document->fresh(['currentVersion']) ?? $document;
        });

        app(\App\Services\Metrics\OperationsMetricsService::class)->increment('documents.created', (int) $document->organization_id);

        return $document;
    }

    /**
     * Hängt eine bereits gespeicherte Datei als neue Version an — Kopie auf
     * der Disk (Stream), ohne den Inhalt in den Speicher zu laden.
     */
    public function addVersionFromStoredFile(Document $document, User $actor, string $disk, string $path, string $originalName, ?string $mime = null, ?string $note = null): DocumentVersion {
        return DB::transaction(function () use ($document, $actor, $disk, $path, $originalName, $mime, $note): DocumentVersion {
            $nextNo = (int) $document->versions()->max('version_no') + 1;

            $ext = strtolower(File::extension($originalName));
            $target = 'documents/' . now()->format('Y/m') . '/' . Str::uuid()->toString() . (preg_match('/^[a-z0-9]{1,8}$/', $ext) === 1 ? '.' . $ext : '');
            if ($disk === 'local') {
                Storage::disk('local')->copy($path, $target);
            } else {
                $stream = Storage::disk($disk)->readStream($path)
                    ?? throw ValidationException::withMessages(['file' => (string) __('document.error.source_missing')]);
                Storage::disk('local')->writeStream($target, $stream);
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }

            /** @var DocumentVersion $version */
            $version = $document->versions()->create([
                'version_no' => $nextNo,
                'disk' => 'local',
                'path' => $target,
                'original_name' => File::sanitizeDisplayName($originalName),
                'mime' => $mime !== null && $mime !== '' ? $mime : 'application/octet-stream',
                'size' => (int) Storage::disk('local')->size($target),
                'uploaded_by_user_id' => $actor->id,
                'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
            ]);

            $document->forceFill(['current_version_id' => $version->id])->save();

            $document->audit('document.version.added', [
                'actor_user_id' => $actor->id,
                'version_no' => $nextNo,
                'original_name' => $version->original_name,
                'source' => 'stored-file',
            ]);

            $this->queueTextExtraction($version);

            return $version;
        });
    }

    /**
     * Aktualisiert die Metadaten (Titel, Typ, Gültigkeit, Beschreibung,
     * Status draft/active). `updated`-Diff kommt automatisch über den
     * Auditable-Trait.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(Document $document, User $actor, array $attributes): Document {
        $type = array_key_exists('document_type', $attributes)
            ? $this->parseType((string) $attributes['document_type'])
            : $document->document_type;
        $status = array_key_exists('status', $attributes)
            ? (DocumentStatus::tryFrom((string) $attributes['status']) ?? $document->status)
            : $document->status;
        [$validFrom, $validUntil] = $this->parseValidity($attributes + [
            'valid_from' => $attributes['valid_from'] ?? $document->valid_from?->toDateString(),
            'valid_until' => $attributes['valid_until'] ?? $document->valid_until?->toDateString(),
        ]);

        return DB::transaction(function () use ($document, $actor, $attributes, $type, $status, $validFrom, $validUntil): Document {
            unset($actor);

            $document->update([
                'title' => $attributes['title'] ?? $document->title,
                'document_type' => $type->value,
                'status' => $status->value,
                'valid_from' => $validFrom,
                'valid_until' => $validUntil,
                'description' => array_key_exists('description', $attributes) ? $attributes['description'] : $document->description,
                // Vertraulichkeitsmerkmal (Vollaudit 2026-07, N10); Personalakten
                // (Feature 141) bleiben immer vertraulich.
                'confidential' => $document->isPersonnelFile() || (array_key_exists('confidential', $attributes)
                    ? (bool) $attributes['confidential']
                    : $document->confidential),
            ]);

            // Schlagwörter (MVP-819) ordnen, sie ändern den Inhalt nicht — sie
            // bleiben auch an archivierten Dokumenten pflegbar.
            if (array_key_exists('tags', $attributes)) {
                $document->syncTagNames((string) $attributes['tags']);
            }

            return $document;
        });
    }

    /**
     * Gibt ein kunden-/auftragsgebundenes Dokument fürs Kundenportal frei
     * (Welle D). Idempotent. Neben dem Auditable-`updated`-Diff wird das
     * fachliche Event `document.released_to_customer` in die Hash-Kette
     * geschrieben. Die NOT-NULL-Spalte `created_by_user_id` bleibt unberührt —
     * nur die Freigabe-Felder werden gesetzt.
     */
    public function releaseToCustomer(Document $document, User $actor): Document {
        if ($document->customer_visible) {
            return $document;
        }

        return DB::transaction(function () use ($document, $actor): Document {
            $document->update([
                'customer_visible' => true,
                'customer_released_at' => now(),
                'customer_released_by' => $actor->id,
            ]);
            $document->audit('document.released_to_customer', ['actor_user_id' => $actor->id]);

            return $document;
        });
    }

    /** Zieht die Kundenfreigabe zurück (Welle D). Idempotent. */
    public function revokeFromCustomer(Document $document, User $actor): Document {
        if (! $document->customer_visible) {
            return $document;
        }

        return DB::transaction(function () use ($document, $actor): Document {
            $document->update([
                'customer_visible' => false,
                'customer_released_at' => null,
                'customer_released_by' => null,
            ]);
            $document->audit('document.revoked_from_customer', ['actor_user_id' => $actor->id]);

            return $document;
        });
    }

    /** Archiviert manuell (Dokument bleibt mit Historie erhalten). */
    public function archive(Document $document, User $actor): Document {
        if ($document->status === DocumentStatus::Archived) {
            return $document;
        }

        return DB::transaction(function () use ($document, $actor): Document {
            $document->update(['status' => DocumentStatus::Archived->value]);
            $document->audit('document.archived', ['actor_user_id' => $actor->id]);

            return $document;
        });
    }

    /**
     * Soft-Delete. Dateien der Versionen bleiben im Storage erhalten —
     * Soft-Delete ist reversibel, endgültige Bereinigung ist Sache des
     * Datenlebenszyklus (außerhalb des MVP).
     */
    public function delete(Document $document, User $actor): void {
        $this->assertNotBound($document);
        $this->assertNoSplitParts($document);

        DB::transaction(function () use ($document, $actor): void {
            // Fachliches Event VOR dem Delete, damit es gemeinsam mit dem
            // Auditable-`deleted` in der Hash-Kette landet.
            $document->audit('document.deleted', ['actor_user_id' => $actor->id]);
            $document->delete();
            DocumentDeleted::dispatch((int) $document->organization_id, (int) $document->id);
        });
    }

    /**
     * Endgültig vernichten (MVP-1210): Versionen samt Dateien und Dokument hart
     * löschen — nur für Nicht-Rechnungen (verworfene oder abgelegte Eingänge).
     * Gebundene Nachweise und Legal Hold sperren wie beim Soft-Delete.
     */
    public function purge(Document $document, ?User $actor, string $reason): void {
        $this->assertNotBound($document);
        $this->assertNoSplitParts($document);
        app(\App\Services\Retention\LegalHoldService::class)->assertNotHeld($document);

        // Versionen sind für Eloquent append-only; sie fallen per FK mit dem
        // Dokument, die Dateien danach — wie bei der Personalakte (Feature 141).
        $files = $document->versions()->get()
            ->map(static fn (DocumentVersion $version): array => [(string) ($version->disk ?: 'local'), (string) $version->path])
            ->all();
        DB::transaction(function () use ($document, $actor, $reason): void {
            $document->audit('document.purged', ['actor_user_id' => $actor?->id, 'reason' => $reason]);
            $document->forceFill(['current_version_id' => null])->saveQuietly();
            $document->forceDelete();
            DocumentDeleted::dispatch((int) $document->organization_id, (int) $document->id);
        });
        foreach ($files as [$disk, $path]) {
            if ($path !== '') {
                Storage::disk($disk)->delete($path);
            }
        }
    }

    /**
     * Als Nachweis gebundene Versionen (Feature 157) überleben jeden Löschweg —
     * der FK der Manifestzeile ist RESTRICT, hier endet es mit einer Meldung statt still.
     */
    private function assertNotBound(Document $document): void {
        $bound = \App\Models\Contract\ContractSigningManifestItem::query()
            ->withoutGlobalScopes()
            ->whereIn('document_version_id', $document->versions()->select('id'))
            ->exists();
        if ($bound) {
            throw ValidationException::withMessages(['document' => (string) __('contract-signing.error.document_bound')]);
        }
    }

    /**
     * Original einer aufgeteilten Sammel-PDF (Feature 208, MVP-1662): bleibt,
     * solange einer seiner Teile besteht — die Teile verweisen darauf als
     * Nachweis (GoBD).
     */
    private function assertNoSplitParts(Document $document): void {
        $hasParts = \App\Models\Invoicing\IncomingEInvoice::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $document->organization_id)
            ->where('source_document_id', $document->id)
            ->exists();
        if ($hasParts) {
            throw ValidationException::withMessages(['document' => (string) __('incoming_pdf.split.error.original_protected')]);
        }
    }

    /**
     * Erweiterungs- und Server-MIME-Prüfung (analog AttachmentController) —
     * eine Wahrheit für Dokument-Upload, Versions-Upload und Personalakte.
     */
    public function assertAllowedFile(UploadedFile $file): void {
        // Interne Fläche: auch Mail-Dateien (Feature 204), ihr Text kommt über den DocumentTextExtractor.
        if (! FileAttacher::accepts($file, \App\Enums\Attachments\UploadPurpose::Internal)) {
            throw ValidationException::withMessages([
                'file' => (string) __('Dateityp nicht erlaubt.'),
            ]);
        }
    }

    /**
     * Persistiert eine Datei als Version und setzt den current-Zeiger.
     * Storage analog AttachmentController::store() (Date-Bucket + UUID).
     */
    private function storeVersion(Document $document, User $uploader, UploadedFile $file, int $versionNo, ?string $note): DocumentVersion {
        $ext = strtolower($file->getClientOriginalExtension() ?: ($file->extension() ?? ''));
        $folder = 'documents/' . now()->format('Y/m');
        $filename = Str::uuid()->toString() . ($ext !== '' ? '.' . $ext : '');
        $path = $file->storeAs($folder, $filename, 'local');

        /** @var DocumentVersion $version */
        $version = $document->versions()->create([
            'version_no' => $versionNo,
            'disk' => 'local',
            'path' => $path,
            'original_name' => File::sanitizeDisplayName($file->getClientOriginalName()),
            'mime' => $file->getMimeType(),
            'size' => (int) $file->getSize(),
            'uploaded_by_user_id' => $uploader->id,
            'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
        ]);

        $document->forceFill(['current_version_id' => $version->id])->save();

        $document->audit('document.version.added', [
            'actor_user_id' => $uploader->id,
            'version_no' => $versionNo,
            'original_name' => $version->original_name,
        ]);

        $this->queueTextExtraction($version);

        return $version;
    }

    /**
     * Dateitext für den Tätigkeitsindex auslesen lassen (MVP-819) — in der
     * Medien-Warteschlange, weil OCR bei Scans minutenlang läuft.
     *
     * Der Text existiert ausschließlich für den Index; ist die Indizierung
     * abgeschaltet, unterbleibt auch die Extraktion.
     */
    private function queueTextExtraction(DocumentVersion $version): void {
        if (! config('search.indexing', true)) {
            return;
        }

        ExtractDocumentTextJob::dispatch((int) $version->id)->afterCommit();
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{0: ?string, 1: ?string}
     */
    private function parseValidity(array $attributes): array {
        $from = filled($attributes['valid_from'] ?? null) ? Carbon::parse((string) $attributes['valid_from'])->toDateString() : null;
        $until = filled($attributes['valid_until'] ?? null) ? Carbon::parse((string) $attributes['valid_until'])->toDateString() : null;

        if ($from !== null && $until !== null && $until < $from) {
            throw ValidationException::withMessages([
                'valid_until' => (string) __('document.error.valid_until_before_from'),
            ]);
        }

        return [$from, $until];
    }

    private function parseType(string $value): DocumentType {
        $type = DocumentType::tryFrom($value);
        if (! $type instanceof DocumentType) {
            throw ValidationException::withMessages([
                'document_type' => (string) __('document.error.unknown_type'),
            ]);
        }

        return $type;
    }
}
