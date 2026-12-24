<?php
/*
 * Created on   : Thu Sep 24 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailToCommunicationNote.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Communication\Mail;

use App\Enums\Communication\{CommunicationDirection, CommunicationNoteType};
use App\Models\Communication\CommunicationNote;
use App\Models\Customer\Customer;
use App\Models\Diary\DiaryEntry;
use App\Models\Integration\{ExternalReference, IntegrationInboxItem};
use App\Models\Platform\User;
use App\Services\Attachments\FileAttacher;
use App\Services\Attachments\Mail\Dto\MailFilePart;
use App\Services\Communication\CommunicationNoteService;
use App\Services\Integration\InboxActionService;
use App\Services\Mail\{MailAttachmentStore, MailIntakeService, ParsedMessage};
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Database\Eloquent\{Collection, Model};
use Illuminate\Support\Facades\{DB, Storage};
use RuntimeException;

/**
 * Mail als Kommunikationsnotiz buchen: aus dem Mail-Eingang (Feature 117) oder
 * als Übernahme aus dem Mailclient (MVP-2044); Anhänge hängen an der Notiz.
 * Beide Wege führen die Herkunft im selben Verweis (Plugin `email`, Typ
 * `message`), damit dieselbe Mail am selben Träger nur einmal liegt.
 */
class MailToCommunicationNote {
    /** Längster übernommener Text, wie der Schnappschuss des Mail-Eingangs ({@see ParsedMessage::snapshot()}). */
    public const int MAX_BODY_CHARS = 20000;

    /** Spaltenbreite von `communication_notes.subject`. */
    public const int MAX_SUBJECT_CHARS = 180;

    public function __construct(
        private readonly CommunicationNoteService $notes,
        private readonly InboxActionService $actions,
        private readonly MailAttachmentStore $store,
    ) {}

    /**
     * Träger ist der Kunde oder — Antwort auf eine Rechnung zum Auftrag
     * (Feature 166, MVP-1201) — der Auftrag selbst.
     */
    public function bookAsCommunicationNote(IntegrationInboxItem $item, Customer|DiaryEntry $notable, User $actor, bool $attachFiles = true): CommunicationNote {
        if ($item->plugin_id !== MailIntakeService::PLUGIN_ID) {
            throw new RuntimeException('Kein E-Mail-Inbox-Eintrag.');
        }

        // Schon aus einem Postfach übernommen (MVP-2044): der Fall schließt auf diese Notiz.
        $existing = $this->existingNote($notable, (string) $item->external_id);
        if ($existing !== null) {
            $this->actions->assignTo($item, $existing);

            return $existing;
        }

        $snapshot = $item->remote_snapshot ?? [];

        // Phase 206: Volltext für Mail-Anhänge (MVP-2081) — in einem Schritt, damit das Lesen der
        // Dateien erst nach dem Verweis auf die Mail beginnt (Sperren, Ablage im DMS).
        return DB::transaction(function () use ($item, $notable, $actor, $attachFiles, $snapshot): CommunicationNote {
            $note = $this->notes->create($notable, $actor, [
                'type' => CommunicationNoteType::Email->value,
                'direction' => CommunicationDirection::Inbound->value,
                'subject' => (string) ($snapshot['subject'] ?? $item->display_title ?? ''),
                'body' => (string) ($snapshot['body'] ?? ''),
                'occurred_at' => $item->occurred_at?->toIso8601String() ?? 'now',
            ]);

            // Anhänge der Mail gehören zur Korrespondenz → an die Notiz hängen.
            if ($attachFiles) {
                $this->attachStoredFilesToNote($item, $note, $actor);
            }

            // Schließt den Inbox-Fall (Status + Audit) und bindet Message-ID→Notiz.
            $this->actions->assignTo($item, $note);

            return $note;
        });
    }

    /**
     * Mail aus einem Postfach des Mailclients als Notiz am Träger (MVP-2044):
     * der Schnappschuss als Text, die gewählten Dateien an der Notiz und die
     * Herkunft im selben Verweis wie beim Mail-Eingang. Die Doppelprüfung
     * ({@see existingNote()}) und die Rechte am Träger verantwortet der Aufrufer.
     *
     * @param  list<MailFilePart>  $files  geladene, geprüfte Anhänge
     */
    public function bookSnapshot(Model $notable, User $actor, MailNoteSnapshot $snapshot, array $files = [], bool $confidential = false): CommunicationNote {
        // Ein vorgehender Absenderzeitstempel scheitert sonst an der Zukunftsprüfung der Notiz.
        $at = $snapshot->at->isFuture() ? now()->toImmutable() : $snapshot->at;

        return DB::transaction(function () use ($notable, $actor, $snapshot, $files, $confidential, $at): CommunicationNote {
            $note = $this->notes->create($notable, $actor, [
                'type' => CommunicationNoteType::Email->value,
                'direction' => $snapshot->direction->value,
                'subject' => StringHelper::truncate($snapshot->subject, self::MAX_SUBJECT_CHARS),
                'body' => StringHelper::truncate($snapshot->body, self::MAX_BODY_CHARS),
                'occurred_at' => $at->toIso8601String(),
                'confidential' => $confidential,
            ]);

            foreach ($files as $file) {
                app(FileAttacher::class)->storeContent($note, $file->content, $file->name, $file->mime, (int) $actor->getKey(), ['organization_id' => $note->organization_id]);
            }

            ExternalReference::query()->create([
                'organization_id' => $note->organization_id,
                'plugin_id' => MailIntakeService::PLUGIN_ID,
                'external_type' => MailIntakeService::EXTERNAL_TYPE,
                'referenceable_type' => $note->getMorphClass(),
                'referenceable_id' => $note->getKey(),
                'external_id' => $snapshot->externalId,
                'payload' => $snapshot->payload(),
                'synced_at' => now(),
            ]);

            return $note;
        });
    }

    /**
     * Die Notiz am Träger, hinter der dieselbe Mail steht — gebucht aus dem
     * Mail-Eingang, aus einem Postfach übernommen oder als Antwort gesendet.
     * Message-IDs zählen mit und ohne spitze Klammern.
     */
    public function existingNote(Model $notable, string ...$externalIds): ?CommunicationNote {
        $orgId = $notable->getAttribute('organization_id');
        if ($orgId === null) {
            return null;
        }

        return $this->notesForMail((int) $orgId, ...$externalIds)
            ->first(static fn (CommunicationNote $note): bool => $note->notable_type === $notable->getMorphClass() && (int) $note->notable_id === (int) $notable->getKey());
    }

    /**
     * Alle Notizen der Organisation zu einer Mail, älteste zuerst, ohne
     * Sichtprüfung — die Rechte am Ergebnis prüft der Aufrufer.
     *
     * @return Collection<int, CommunicationNote>
     */
    public function notesForMail(int $organizationId, string ...$externalIds): Collection {
        $keys = [];
        foreach ($externalIds as $externalId) {
            $bare = ParsedMessage::bareMessageId($externalId);
            if ($bare !== null) {
                array_push($keys, $bare, '<' . $bare . '>');
            }
        }
        if ($keys === []) {
            return new Collection;
        }

        $noteIds = ExternalReference::query()
            ->forPlugin($organizationId, MailIntakeService::PLUGIN_ID, MailIntakeService::EXTERNAL_TYPE)
            ->whereIn('external_id', array_values(array_unique($keys)))
            ->forReferenceableType(CommunicationNote::class)
            ->pluck('referenceable_id');
        if ($noteIds->isEmpty()) {
            return new Collection;
        }

        return CommunicationNote::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->whereKey($noteIds->all())
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * Kopiert die beim Intake persistierten (angenommenen) Anhänge als
     * {@see \App\Models\Attachments\Attachment} an die Notiz. Die Quelle im `mail-intake/`
     * bleibt erhalten (für eine spätere DMS-Übernahme / Retention-Purge).
     */
    private function attachStoredFilesToNote(IntegrationInboxItem $item, CommunicationNote $note, User $actor): int {
        $count = 0;
        foreach ($this->store->storedAttachments($item) as $meta) {
            $disk = (string) ($meta['disk'] ?? MailAttachmentStore::DISK);
            $source = (string) ($meta['stored_path'] ?? '');
            if ($source === '' || ! Storage::disk($disk)->exists($source)) {
                continue;
            }

            // Ablage über den kanonischen FileAttacher (Vollaudit 2026-07, M46).
            $mime = trim((string) ($meta['mime'] ?? ''));
            app(\App\Services\Attachments\FileAttacher::class)->storeContent(
                $note,
                (string) Storage::disk($disk)->get($source),
                (string) ($meta['original_name'] ?? 'anhang'),
                $mime !== '' ? $mime : null,
                $actor->id,
                // Phase 209 (MVP-2108): gleichnamige Anhänge bleiben dem richtigen DMS-Dokument zugeordnet.
                ['organization_id' => $note->organization_id, 'mail_part_key' => (string) (int) ($meta['index'] ?? 0)],
            );
            $count++;
        }

        return $count;
    }
}
