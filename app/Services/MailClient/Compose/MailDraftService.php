<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailDraftService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Compose;

use App\Enums\Attachments\UploadPurpose;
use App\Enums\MailClient\{MailDispatchStatus, MailDraftMode, MailRight};
use App\Models\MailClient\{MailAccount, MailAttachment, MailDispatch, MailDraft, MailDraftAttachment, MailMessage};
use App\Models\Platform\User;
use App\Services\Attachments\FileAttacher;
use App\Services\Mail\MailSignature;
use App\Services\MailClient\Compose\Exceptions\MailDraftConflictException;
use App\Services\MailClient\Team\Dto\MailHandlingSnapshot;
use App\Services\MailClient\Team\MailSendGuard;
use CommonToolkit\Helper\Data\NumberHelper;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Lokale Entwürfe des Mailclients (Feature 209, MVP-2040). Ein Entwurf gehört
 * seiner verfassenden Person; Rechte prüft der Aufrufer über
 * {@see \App\Services\MailClient\MailAccountAccess}. Gespeichert wird nur als
 * Ganzes: Scheitert eine Prüfung oder die Version, bleiben Felder und Anhänge
 * des gespeicherten Stands unverändert und neue Dateien werden wieder entfernt.
 *
 * Text, der hinausgeht (MVP-2041): `body_text`, eine Leerzeile, dann
 * {@see self::appendix()} — Signatur mit Fußzeile und das Zitat.
 *
 * Solange ein Versandauftrag des Entwurfs wartet (geplant oder in der
 * Rückgängig-Frist, MVP-2090), bleibt der Entwurf stehen: Der Auftrag sendet
 * den Stand von damals und braucht dessen Dateien.
 */
final class MailDraftService {
    /** Empfänger in An, Cc und Bcc zusammen. */
    public const int MAX_RECIPIENTS = 100;

    public const int MAX_ATTACHMENTS = 20;

    /** Je Datei, zusätzlich gedeckelt durch die Upload-Grenze der Organisation. */
    public const int MAX_ATTACHMENT_BYTES = 20 * 1024 * 1024;

    /** Alle Anhänge eines Entwurfs; mit Base64 bleibt die Mail unter den üblichen 35 MB der Anbieter. */
    public const int MAX_TOTAL_BYTES = 25 * 1024 * 1024;

    public const int MAX_BODY_LENGTH = 200000;

    /** Formatierter Text (MVP-2090); Auszeichnung braucht Platz neben dem Text. */
    public const int MAX_HTML_LENGTH = 250000;

    public const int MAX_SUBJECT_LENGTH = 998;

    public function __construct(
        private readonly MailDraftFiles $files,
        private readonly MailDraftResponder $responder,
        private readonly MailSignature $signatures,
        private readonly MailSendGuard $guard,
    ) {}

    public static function maxAttachmentBytes(): int {
        return min(self::MAX_ATTACHMENT_BYTES, FileAttacher::effectiveMaxKb(UploadPurpose::Internal) * 1024);
    }

    /**
     * Eigene Entwürfe, neueste zuerst; ohne Konto über alle bearbeitbaren Postfächer.
     *
     * @return Collection<int, MailDraft>
     */
    public function openDrafts(User $user, ?MailAccount $account = null, ?int $limit = null): Collection {
        return MailDraft::query()->withoutGlobalScopes()
            ->accessibleTo($user, MailRight::Edit)
            ->when($account !== null, static fn ($query) => $query->where('mail_drafts.mail_account_id', $account?->id))
            ->with('account')
            ->orderByDesc('mail_drafts.saved_at')
            ->orderByDesc('mail_drafts.id')
            ->when($limit !== null, static fn ($query) => $query->limit((int) $limit))
            ->get();
    }

    /** Ungespeicherter Entwurf für den Dialog. */
    public function blank(User $author, MailAccount $account): MailDraft {
        return (new MailDraft)->forceFill([
            'organization_id' => $account->organization_id,
            'mail_account_id' => $account->id,
            'author_user_id' => $author->id,
            'mode' => MailDraftMode::New,
            'version' => 0,
        ])->setRelation('account', $account);
    }

    /**
     * Ungespeicherte Antwort bzw. Weiterleitung, vorbelegt aus der
     * Ausgangsnachricht. Der Bearbeitungsstand von jetzt reist mit: gegen ihn
     * prüft der Versand, was sich seither im Team getan hat (MVP-2041).
     */
    public function response(User $author, MailMessage $source, MailDraftMode $mode): MailDraft {
        $account = $source->account()->withoutGlobalScopes()->firstOrFail();

        return $this->blank($author, $account)
            ->forceFill([
                'mode' => $mode,
                'source_message_id' => $source->id,
                ...$this->responder->prefill($source, $mode),
                MailHandlingSnapshot::FIELD => $this->guard->snapshot($source)->toToken(),
            ])
            ->setRelation('sourceMessage', $source);
    }

    /**
     * Legt den Entwurf an. Bei Antwort und Weiterleitung kommen Zitat und
     * Thread-Kopfzeilen aus der Ausgangsnachricht, nie aus der Eingabe.
     *
     * @param  array<string, mixed>  $attributes  gesendete Felder (`to_addresses`, `cc_addresses`, `bcc_addresses`, `subject`, `body_text`)
     * @param  list<UploadedFile>  $uploads
     * @param  list<int>  $sourceAttachmentIds  weiterzuleitende Anhänge der Ausgangsnachricht
     */
    public function create(User $author, MailAccount $account, array $attributes, array $uploads = [], ?MailMessage $source = null, MailDraftMode $mode = MailDraftMode::New, array $sourceAttachmentIds = []): MailDraft {
        $draft = $source !== null ? $this->response($author, $source, $mode) : $this->blank($author, $account);
        $draft->unsetRelations();
        $draft->forceFill([...$attributes, 'version' => 1, 'saved_at' => now()]);

        $forwarded = $source !== null && $mode === MailDraftMode::Forward && $sourceAttachmentIds !== []
            ? MailAttachment::query()->withoutGlobalScopes()
                ->where('mail_message_id', $source->id)
                ->where('is_inline', false)
                ->whereIn('id', $sourceAttachmentIds)
                ->orderBy('id')
                ->get()
            : new Collection;

        return $this->persist(function () use ($draft, $uploads, $forwarded): MailDraft {
            $this->assertAttachmentLimits($draft, $uploads, $forwarded);
            $draft->save();
            foreach ($forwarded as $attachment) {
                $draft->attachments()->forceCreate([
                    'organization_id' => $draft->organization_id,
                    'filename' => $attachment->filename,
                    'mime' => $attachment->mime,
                    'size_bytes' => $attachment->size_bytes,
                    'storage_path' => null,
                    'source_attachment_id' => $attachment->id,
                ]);
            }

            return $draft;
        }, $uploads);
    }

    /**
     * Speichert einen Stand. Passt `$expectedVersion` nicht mehr, wurde der
     * Entwurf inzwischen anderswo gespeichert: nichts wird überschrieben.
     *
     * @param  array<string, mixed>  $attributes  nur gesendete Felder; fehlende bleiben
     * @param  list<UploadedFile>  $uploads
     * @param  MailAccount|null  $account  neues Postfach, nur für neue Nachrichten (Recht prüft der Aufrufer)
     *
     * @throws MailDraftConflictException
     */
    public function update(MailDraft $draft, int $expectedVersion, array $attributes, array $uploads = [], ?MailAccount $account = null): MailDraft {
        return $this->persist(function () use ($draft, $expectedVersion, $attributes, $uploads, $account): MailDraft {
            $locked = MailDraft::query()->withoutGlobalScopes()->whereKey($draft->getKey())->lockForUpdate()->firstOrFail();
            if ((int) $locked->version !== $expectedVersion) {
                throw new MailDraftConflictException((int) $locked->version);
            }
            self::assertNotWaiting($locked);
            if ($account !== null && $locked->mode === MailDraftMode::New) {
                $attributes['mail_account_id'] = $account->id;
            }
            $locked->forceFill([...$attributes, 'version' => (int) $locked->version + 1, 'saved_at' => now()]);
            $this->assertAttachmentLimits($locked, $uploads, new Collection);
            $locked->save();

            return $locked;
        }, $uploads);
    }

    /**
     * Hängt Kopien von Vorlagendateien an (MVP-2090) — als neuer Stand mit
     * denselben Grenzen wie ein Upload. Scheitert etwas, entfernt der
     * Aufrufer die Kopien wieder.
     *
     * @param  list<array{filename: string, mime: string|null, size_bytes: int, storage_path: string}>  $copies
     *
     * @throws MailDraftConflictException
     * @throws ValidationException
     */
    public function attachCopies(MailDraft $draft, int $expectedVersion, array $copies): MailDraft {
        return DB::transaction(function () use ($draft, $expectedVersion, $copies): MailDraft {
            $locked = MailDraft::query()->withoutGlobalScopes()->whereKey($draft->getKey())->lockForUpdate()->firstOrFail();
            if ((int) $locked->version !== $expectedVersion) {
                throw new MailDraftConflictException((int) $locked->version);
            }
            self::assertNotWaiting($locked);
            $bytes = array_sum(array_map(static fn (array $copy): int => $copy['size_bytes'], $copies));
            $this->assertLimits($locked, count($copies), $bytes, $bytes);
            $locked->forceFill(['version' => (int) $locked->version + 1, 'saved_at' => now()])->save();
            foreach ($copies as $copy) {
                $locked->attachments()->forceCreate([...$copy, 'organization_id' => $locked->organization_id]);
            }

            return $locked;
        });
    }

    /**
     * Ein Upload verschwindet samt Datei; ein Anhang der Ausgangsnachricht nur vom Entwurf.
     *
     * @throws ValidationException
     */
    public function removeAttachment(MailDraftAttachment $attachment): void {
        $path = $attachment->storage_path;
        DB::transaction(static function () use ($attachment): void {
            self::assertNotWaiting(MailDraft::query()->withoutGlobalScopes()->whereKey($attachment->mail_draft_id)->lockForUpdate()->firstOrFail());
            $attachment->delete();
        });
        $this->files->delete([$path]);
    }

    /**
     * Entwurf löschen räumt seine Dateien gleich mit ab. Die Person löscht nur
     * ohne wartenden Auftrag (`$unlessWaiting`); Abbau und Austritt löschen immer.
     *
     * @throws ValidationException
     */
    public function delete(MailDraft $draft, bool $unlessWaiting = false): void {
        $paths = $draft->attachments()->withoutGlobalScopes()->pluck('storage_path')->all();
        DB::transaction(static function () use ($draft, $unlessWaiting): void {
            if ($unlessWaiting) {
                self::assertNotWaiting(MailDraft::query()->withoutGlobalScopes()->whereKey($draft->getKey())->lockForUpdate()->firstOrFail());
            }
            $draft->delete();
        });
        $this->files->delete($paths);
    }

    /** Wartet ein Auftrag des (gesperrten) Entwurfs auf die Übergabe oder läuft sie, ändert sich am Entwurf nichts. */
    public static function isWaiting(MailDraft $draft): bool {
        return MailDispatch::query()->withoutGlobalScopes()
            ->where('mail_draft_id', (int) $draft->id)
            ->whereIn('status', [MailDispatchStatus::Queued->value, MailDispatchStatus::Sending->value])
            ->exists();
    }

    /** Was unter dem eigenen Text hinausgeht: Signatur und Fußzeile der Person, darunter das Zitat. */
    public function appendix(MailDraft $draft): string {
        $author = User::query()->find($draft->author_user_id);
        $account = $draft->relationLoaded('account') ? $draft->account : $draft->account()->withoutGlobalScopes()->first();
        $signature = $author !== null ? $this->signatures->blockFor($author, $account?->organization()->first()) : '';
        $quote = trim((string) $draft->quoted_text);

        return trim($signature . ($quote !== '' ? "\n\n" . $quote : ''));
    }

    /**
     * Schreibt in einer Transaktion und lädt die Uploads darin hoch; scheitert
     * irgendetwas, verschwinden die neuen Dateien wieder.
     *
     * @param  callable(): MailDraft  $write
     * @param  list<UploadedFile>  $uploads
     */
    private function persist(callable $write, array $uploads): MailDraft {
        $stored = [];
        try {
            return DB::transaction(function () use ($write, $uploads, &$stored): MailDraft {
                $saved = $write();
                foreach ($uploads as $file) {
                    $meta = $this->files->store((int) $saved->organization_id, $file);
                    $stored[] = $meta['storage_path'];
                    $saved->attachments()->forceCreate([...$meta, 'organization_id' => $saved->organization_id]);
                }

                return $saved;
            });
        } catch (Throwable $e) {
            $this->files->delete($stored);

            throw $e;
        }
    }

    /** @throws ValidationException */
    private static function assertNotWaiting(MailDraft $locked): void {
        if (self::isWaiting($locked)) {
            throw ValidationException::withMessages(['draft' => (string) __('mailclient_send.error.planned_locked')]);
        }
    }

    /**
     * Anzahl und Gesamtgröße unter der Sperre, damit zwei gleichzeitige Uploads
     * die Grenze nicht gemeinsam überschreiten; dazu das Speicherkontingent.
     *
     * @param  list<UploadedFile>  $uploads
     * @param  Collection<int, MailAttachment>  $forwarded
     *
     * @throws ValidationException
     */
    private function assertAttachmentLimits(MailDraft $draft, array $uploads, Collection $forwarded): void {
        if ($uploads === [] && $forwarded->isEmpty()) {
            return;
        }
        $uploadBytes = array_sum(array_map(static fn (UploadedFile $file): int => (int) $file->getSize(), $uploads));
        $this->assertLimits($draft, count($uploads) + $forwarded->count(), $uploadBytes + (int) $forwarded->sum('size_bytes'), $uploadBytes);
    }

    /**
     * @param  int  $storedBytes  davon neu auf der eigenen Platte (Speicherkontingent)
     *
     * @throws ValidationException
     */
    private function assertLimits(MailDraft $draft, int $count, int $bytes, int $storedBytes): void {
        $existing = $draft->exists
            ? MailDraftAttachment::query()->withoutGlobalScopes()->where('mail_draft_id', $draft->id)->pluck('size_bytes')->map(static fn (mixed $size): int => (int) $size)
            : collect();

        if ($existing->count() + $count > self::MAX_ATTACHMENTS) {
            throw ValidationException::withMessages(['attachments' => (string) __('mailclient_compose.error.too_many_attachments', ['max' => self::MAX_ATTACHMENTS])]);
        }
        if ($existing->sum() + $bytes > self::MAX_TOTAL_BYTES) {
            throw ValidationException::withMessages(['attachments' => (string) __('mailclient_compose.error.attachments_total', ['size' => NumberHelper::formatBytes(self::MAX_TOTAL_BYTES, 0)])]);
        }
        FileAttacher::ensureQuota($storedBytes, 'attachments', (int) $draft->organization_id);
    }
}
