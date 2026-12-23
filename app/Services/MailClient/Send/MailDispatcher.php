<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailDispatcher.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Send;

use App\Enums\MailClient\{MailAccountStatus, MailDispatchResolution, MailDispatchStatus, MailFolderRole, MailRight, MailSendOutcome, MailSentCopyStatus};
use App\Models\MailClient\{MailAccount, MailAttachment, MailDispatch, MailDraft, MailFolder, MailMessage};
use App\Models\Platform\User;
use App\Services\Concerns\AssertsStatusTransition;
use App\Services\MailClient\Compose\{MailDraftFiles, MailDraftService};
use App\Services\MailClient\Dto\{RemoteAttachment, SendResult};
use App\Services\MailClient\Exceptions\{MailProviderException, MailProviderUnavailableException, MailRateLimitedException};
use App\Services\MailClient\{MailAccountAccess, MailProviderRegistry};
use App\Services\MailClient\Reading\MailReader;
use App\Services\MailClient\Send\Exceptions\MailSendRefusedException;
use App\Services\MailClient\Team\Dto\MailHandlingSnapshot;
use App\Services\MailClient\Team\{MailMessageHandlings, MailSendGuard};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\{DB, Log, Storage};
use Throwable;

/**
 * Führt Versandaufträge aus (Feature 209, MVP-2041). Statusfolge:
 *
 * - `queued` → `sending` (Prüfung bestanden, genau ein Übergabeversuch) oder
 *   `rejected` (Recht, Konto, Anhang oder Team-Lage passen nicht mehr), auch
 *   bei geplanten Aufträgen erst zum Termin; → `cancelled` nur durch die
 *   Person vor der Übergabe (MVP-2090);
 * - `sending` → `accepted` | `rejected` | `unknown` nach dem Ergebnis des
 *   Anbieters; → `queued` nur, wenn er vor der Übergabe drosselte oder nicht
 *   erreichbar war; ein Auftrag, der beim Start schon `sending` ist, wurde
 *   unterbrochen und wird `unknown` — nie erneut gesendet;
 * - `unknown` → `accepted` (Gesendet-Ordner, Bestätigung der Person) oder
 *   `rejected` (verworfen).
 *
 * Die Gesendet-Kopie läuft getrennt: `pending` → `filed` | `failed`, und nur
 * sie wird wiederholt (`failed` → `pending`).
 */
final class MailDispatcher {
    use AssertsStatusTransition;

    /** Sekunden bis zum nächsten Versuch, wenn der Anbieter vor der Übergabe drosselt oder ausfällt. */
    private const array BACKOFF = [60, 300, 900, 1800];

    /** Ein Job, der knapp vor dem Termin anläuft (Sekundenraster der Queue), wartet nicht erst auf den Scheduler. */
    private const int EARLY_TOLERANCE_SECONDS = 2;

    public function __construct(
        private readonly MailAccountAccess $access,
        private readonly MailProviderRegistry $providers,
        private readonly MailSendGuard $guard,
        private readonly MailDraftService $drafts,
        private readonly MailMessageHandlings $handlings,
        private readonly MailReader $reader,
        private readonly SentMimeStore $mimes,
    ) {}

    /**
     * Ein Durchlauf. Rückgabe: Sekunden bis zum nächsten Versuch, wenn noch
     * nichts übergeben wurde und der Anbieter bremst; sonst null.
     */
    public function process(int $dispatchId, bool $lastAttempt = false): ?int {
        $dispatch = MailDispatch::query()->withoutGlobalScopes()->find($dispatchId);
        if (! $dispatch instanceof MailDispatch) {
            return null;
        }

        if ($dispatch->status === MailDispatchStatus::Queued) {
            // Zu früh (synchrone Queue, verlorene Verzögerung): Der Scheduler reiht den Auftrag zum Termin ein.
            if ($dispatch->scheduled_at !== null && $dispatch->scheduled_at->greaterThan(now()->addSeconds(self::EARLY_TOLERANCE_SECONDS))) {
                return null;
            }

            return $this->deliver($dispatch, $lastAttempt);
        }
        if ($dispatch->status === MailDispatchStatus::Sending) {
            $this->interrupt($dispatch, 'interrupted');
        } elseif ($dispatch->status === MailDispatchStatus::Accepted) {
            $this->fileCopy($dispatch);
        }

        return null;
    }

    /** Warum jetzt nicht gesendet werden darf; null = in Ordnung. Gilt beim Beauftragen und unmittelbar vor der Übergabe. */
    public function refusal(User $sender, MailAccount $account): ?string {
        if ($account->status !== MailAccountStatus::Active) {
            return $account->status === MailAccountStatus::Disconnected ? 'account_disconnected' : 'account_inactive';
        }
        if ($this->providers->forAccount($account) === null) {
            return 'provider_unavailable';
        }

        return $this->access->allows($sender, $account, MailRight::Send) ? null : 'forbidden';
    }

    /**
     * Ablage der Gesendet-Kopie aus der gespeicherten Mail; nie ein neuer
     * Versand. Scheitert sie, bleibt der Auftrag angenommen.
     */
    public function fileCopy(MailDispatch $dispatch): void {
        $claimed = DB::transaction(function () use ($dispatch): ?MailDispatch {
            $locked = MailDispatch::query()->withoutGlobalScopes()->whereKey($dispatch->getKey())->lockForUpdate()->first();
            if (! $locked instanceof MailDispatch || $locked->status !== MailDispatchStatus::Accepted
                || ! in_array($locked->sent_copy_status, [MailSentCopyStatus::Pending, MailSentCopyStatus::Failed], true)) {
                return null;
            }
            if ($locked->sent_copy_status === MailSentCopyStatus::Failed) {
                $this->assertStatusTransition($locked->sent_copy_status, MailSentCopyStatus::Pending);
            }
            $locked->forceFill(['sent_copy_status' => MailSentCopyStatus::Pending, 'sent_copy_attempts' => (int) $locked->sent_copy_attempts + 1])->save();

            return $locked;
        });
        if ($claimed === null) {
            return;
        }

        $error = $this->fileCopyOutcome($claimed);
        $path = $claimed->sent_mime_path;
        DB::transaction(function () use ($claimed, $error): void {
            $locked = MailDispatch::query()->withoutGlobalScopes()->whereKey($claimed->getKey())->lockForUpdate()->first();
            if (! $locked instanceof MailDispatch || $locked->sent_copy_status !== MailSentCopyStatus::Pending) {
                return;
            }
            $target = $error === null ? MailSentCopyStatus::Filed : MailSentCopyStatus::Failed;
            $this->assertStatusTransition($locked->sent_copy_status, $target);
            $locked->forceFill([
                'sent_copy_status' => $target,
                'sent_copy_error' => $error,
                'sent_mime_path' => $error === null || $error === 'mime_missing' ? null : $locked->sent_mime_path,
            ])->save();
        });
        if ($error === null) {
            $this->mimes->delete($path);
        }
    }

    /**
     * Ungeklärt, aber im Gesendet-Ordner gefunden: angenommen. Die Kopie
     * liegt damit schon dort.
     */
    public function acceptFromSentFolder(MailDispatch $dispatch): bool {
        $result = DB::transaction(function () use ($dispatch): ?array {
            $locked = MailDispatch::query()->withoutGlobalScopes()->whereKey($dispatch->getKey())->lockForUpdate()->first();
            if (! $locked instanceof MailDispatch || $locked->status !== MailDispatchStatus::Unknown || $locked->resolved_at !== null) {
                return null;
            }
            $found = $this->sentCopy($locked);
            if (! $found instanceof MailMessage) {
                return null;
            }
            $this->assertStatusTransition($locked->status, MailDispatchStatus::Accepted);
            $copy = $locked->sent_copy_status;
            if ($copy === MailSentCopyStatus::Pending || $copy === MailSentCopyStatus::Failed) {
                $this->assertStatusTransition($copy, MailSentCopyStatus::Filed);
                $copy = MailSentCopyStatus::Filed;
            }
            $path = $locked->sent_mime_path;
            $locked->forceFill([
                'status' => MailDispatchStatus::Accepted,
                'accepted_at' => $found->sent_at ?? now(),
                'resolution' => MailDispatchResolution::SentFolder,
                'resolved_at' => now(),
                'sent_copy_status' => $copy,
                'sent_mime_path' => null,
            ])->save();
            $dispatch->setRawAttributes($locked->getAttributes())->syncOriginal();

            return ['path' => $path];
        });
        if ($result === null) {
            return false;
        }
        $this->mimes->delete($result['path']);
        $this->afterAccepted($dispatch);

        return true;
    }

    /**
     * Folgen einer Annahme: letzte Antwort an der Ausgangsnachricht (nur bei
     * Antworten — eine Weiterleitung beantwortet den Verlauf nicht), frühere
     * Abweisungen desselben Entwurfs erledigt, der Entwurf entfällt, wenn er
     * seither nicht geändert wurde und kein anderer Auftrag an ihm hängt.
     */
    public function afterAccepted(MailDispatch $dispatch): void {
        $payload = MailDispatchPayload::fromArray($dispatch->payload);
        $sender = User::query()->find($dispatch->user_id);
        if ($payload !== null && $payload->isReply() && $payload->source !== null && $sender instanceof User) {
            $this->handlings->recordReply($this->sourceMessage($dispatch, $payload->source), $sender, $dispatch->accepted_at);
        }
        if ($dispatch->mail_draft_id === null) {
            return;
        }
        MailDispatch::query()->withoutGlobalScopes()
            ->where('mail_draft_id', (int) $dispatch->mail_draft_id)
            ->whereKeyNot($dispatch->getKey())
            ->where('status', MailDispatchStatus::Rejected->value)
            ->whereNull('resolved_at')
            ->update(['resolution' => MailDispatchResolution::Superseded->value, 'resolved_at' => now()]);

        $draft = DB::transaction(function () use ($dispatch, $payload): ?MailDraft {
            $locked = MailDraft::query()->withoutGlobalScopes()->whereKey($dispatch->mail_draft_id)->lockForUpdate()->first();
            $busy = MailDispatch::query()->withoutGlobalScopes()
                ->where('mail_draft_id', (int) $dispatch->mail_draft_id)
                ->whereKeyNot($dispatch->getKey())
                ->where(static fn (Builder $q) => $q->whereIn('status', [MailDispatchStatus::Queued->value, MailDispatchStatus::Sending->value])
                    ->orWhere(static fn (Builder $u) => $u->where('status', MailDispatchStatus::Unknown->value)->whereNull('resolved_at')))
                ->exists();

            return $locked instanceof MailDraft && ! $busy && $payload !== null && (int) $locked->version === $payload->draftVersion ? $locked : null;
        });
        if ($draft !== null) {
            $this->drafts->delete($draft);
        }
    }

    /**
     * Abbruch durch die Warteschlange (alle Versuche verbraucht, Zeitlimit):
     * Was noch wartete, ging nie hinaus; was übergeben wurde, ist ungeklärt.
     */
    public function abandon(int $dispatchId): void {
        DB::transaction(function () use ($dispatchId): void {
            $locked = MailDispatch::query()->withoutGlobalScopes()->whereKey($dispatchId)->lockForUpdate()->first();
            if (! $locked instanceof MailDispatch) {
                return;
            }
            $target = match ($locked->status) {
                MailDispatchStatus::Queued => [MailDispatchStatus::Rejected, 'not_sent'],
                MailDispatchStatus::Sending => [MailDispatchStatus::Unknown, 'interrupted'],
                default => null,
            };
            if ($target === null) {
                return;
            }
            $this->assertStatusTransition($locked->status, $target[0]);
            $locked->forceFill(['status' => $target[0], 'error_code' => $target[1]])->save();
        });
    }

    /** Ein Auftrag, den beim Start schon jemand übergab, ist ungeklärt — nie zweimal senden. */
    public function interrupt(MailDispatch $dispatch, string $code): void {
        DB::transaction(function () use ($dispatch, $code): void {
            $locked = MailDispatch::query()->withoutGlobalScopes()->whereKey($dispatch->getKey())->lockForUpdate()->first();
            if (! $locked instanceof MailDispatch || $locked->status !== MailDispatchStatus::Sending) {
                return;
            }
            $this->assertStatusTransition($locked->status, MailDispatchStatus::Unknown);
            $locked->forceFill(['status' => MailDispatchStatus::Unknown, 'error_code' => $code])->save();
        });
    }

    private function deliver(MailDispatch $dispatch, bool $lastAttempt): ?int {
        $payload = MailDispatchPayload::fromArray($dispatch->payload);
        $account = MailAccount::query()->withoutGlobalScopes()->find($dispatch->mail_account_id);
        $sender = User::query()->find($dispatch->user_id);
        if ($payload === null || ! $account instanceof MailAccount || ! $sender instanceof User) {
            return $this->refuse($dispatch, $payload === null ? 'payload_invalid' : ($account === null ? 'account_missing' : 'forbidden'));
        }
        $adapter = $this->providers->forAccount($account);
        if ($adapter === null) {
            return $this->refuse($dispatch, 'provider_unavailable');
        }

        // Inhalte vorher holen: zwischen der Prüfung und der Übergabe soll kein Abruf beim Anbieter liegen.
        try {
            $attachments = $this->attachmentContents($sender, $account, $payload);
        } catch (MailRateLimitedException|MailProviderUnavailableException $e) {
            return $lastAttempt ? $this->refuse($dispatch, $e->errorCode()) : $this->delay($dispatch, $e);
        } catch (MailSendRefusedException $e) {
            return $this->refuse($dispatch, $e->errorCode);
        } catch (MailProviderException $e) {
            return $this->refuse($dispatch, $e->errorCode() === 'too_large' ? 'attachment_too_large' : 'attachment_missing');
        }
        $mail = $payload->toOutgoingMail(trim((string) $dispatch->internet_message_id, '<>'), $attachments, $payload->isReply() ? $this->sourceRemoteId($account, $payload) : null);

        if (! $this->claim($dispatch, $sender, $payload)) {
            return null;
        }
        try {
            $result = $adapter->send($account, $mail);
        } catch (MailRateLimitedException|MailProviderUnavailableException $e) {
            return $this->backOff($dispatch, $e, $lastAttempt);
        } catch (MailProviderException $e) {
            $this->finish($dispatch, new SendResult(MailSendOutcome::Rejected, errorCode: $e->errorCode()));

            return null;
        } catch (Throwable $e) {
            // Ob der Anbieter schon etwas angenommen hat, ist offen.
            Log::warning('Mailversand: unerwarteter Fehler bei der Übergabe.', ['dispatch_id' => $dispatch->id, 'exception' => $e::class]);
            $this->finish($dispatch, new SendResult(MailSendOutcome::Unknown, errorCode: 'unexpected'));

            return null;
        }
        $this->finish($dispatch, $result);
        if ($dispatch->status === MailDispatchStatus::Accepted && $dispatch->sent_copy_status === MailSentCopyStatus::Pending) {
            $this->fileCopy($dispatch);
        }

        return null;
    }

    /**
     * Frisch geprüft unmittelbar vor der Übergabe: Recht am Postfach und am
     * Auftrag, Kontozustand, Team-Lage gegen die bestätigte. Danach genau ein
     * Übergabeversuch.
     */
    private function claim(MailDispatch $dispatch, User $sender, MailDispatchPayload $payload): bool {
        return DB::transaction(function () use ($dispatch, $sender, $payload): bool {
            // Sperrfolge Konto → Auftrag wie beim Trennen: sonst ginge eine Mail hinaus, während das Konto getrennt wird.
            $account = MailAccount::query()->withoutGlobalScopes()->whereKey($dispatch->mail_account_id)->lockForUpdate()->first();
            $locked = MailDispatch::query()->withoutGlobalScopes()->whereKey($dispatch->getKey())->lockForUpdate()->first();
            if (! $locked instanceof MailDispatch || $locked->status !== MailDispatchStatus::Queued) {
                return false;
            }
            $refusal = $account instanceof MailAccount ? $this->refusal($sender, $account) : 'account_missing';
            if ($refusal === null && ! $this->access->allowsDispatch($sender, $locked)) {
                $refusal = 'forbidden';
            }
            if ($refusal === null && $account instanceof MailAccount) {
                $check = $this->guard->check($sender, $account, MailHandlingSnapshot::fromToken($payload->snapshot));
                $refusal = ! $check->allowed ? 'forbidden' : (! $check->mayProceed($payload->acknowledged) ? 'send_conflict' : null);
            }
            $target = $refusal === null ? MailDispatchStatus::Sending : MailDispatchStatus::Rejected;
            $this->assertStatusTransition($locked->status, $target);
            $locked->forceFill([
                'status' => $target,
                'attempts' => (int) $locked->attempts + ($refusal === null ? 1 : 0),
                'error_code' => $refusal,
            ])->save();
            $dispatch->setRawAttributes($locked->getAttributes())->syncOriginal();

            return $refusal === null;
        });
    }

    /** Ergebnis des Anbieters festhalten; die gesendete Mail wird vorher gesichert, damit nichts davon verloren geht. */
    private function finish(MailDispatch $dispatch, SendResult $result): void {
        $keep = $result->sentMime !== null && $result->outcome !== MailSendOutcome::Rejected && $dispatch->sent_copy_status === MailSentCopyStatus::Pending;
        $path = null;
        if ($keep) {
            try {
                $path = $this->mimes->put((int) $dispatch->organization_id, (string) $result->sentMime);
            } catch (Throwable $e) {
                Log::warning('Mailversand: gesendete Mail nicht gesichert.', ['dispatch_id' => $dispatch->id, 'exception' => $e::class]);
            }
        }

        $written = DB::transaction(function () use ($dispatch, $result, $path): bool {
            $locked = MailDispatch::query()->withoutGlobalScopes()->whereKey($dispatch->getKey())->lockForUpdate()->first();
            if (! $locked instanceof MailDispatch || $locked->status !== MailDispatchStatus::Sending) {
                return false;
            }
            $target = match ($result->outcome) {
                MailSendOutcome::Accepted => MailDispatchStatus::Accepted,
                MailSendOutcome::Rejected => MailDispatchStatus::Rejected,
                MailSendOutcome::Unknown => MailDispatchStatus::Unknown,
            };
            $this->assertStatusTransition($locked->status, $target);
            $attributes = [
                'status' => $target,
                'error_code' => $target === MailDispatchStatus::Accepted ? null : ($result->errorCode ?? ($target === MailDispatchStatus::Unknown ? 'unknown_outcome' : 'request_rejected')),
                'provider_message_id' => $result->providerMessageId ?? $locked->provider_message_id,
                'sent_mime_path' => $path,
            ];
            $messageId = trim((string) $result->internetMessageId, " \t<>");
            if ($messageId !== '' && $target !== MailDispatchStatus::Rejected) {
                $attributes['internet_message_id'] = '<' . $messageId . '>';
            }
            if ($target === MailDispatchStatus::Accepted) {
                $attributes['accepted_at'] = now();
                if ($locked->sent_copy_status === MailSentCopyStatus::Pending && $path === null) {
                    // Ohne gesicherte Mail gibt es nichts abzulegen; die Zustellung bleibt davon unberührt.
                    $this->assertStatusTransition($locked->sent_copy_status, MailSentCopyStatus::Failed);
                    $attributes['sent_copy_status'] = MailSentCopyStatus::Failed;
                    $attributes['sent_copy_error'] = 'mime_missing';
                }
            }
            $locked->forceFill($attributes)->save();
            $dispatch->setRawAttributes($locked->getAttributes())->syncOriginal();

            return true;
        });
        if (! $written) {
            $this->mimes->delete($path);

            return;
        }
        if ($dispatch->status === MailDispatchStatus::Accepted) {
            $this->afterAccepted($dispatch);
        }
    }

    /** Vor der Übergabe gescheitert: sicher nicht gesendet. */
    private function refuse(MailDispatch $dispatch, string $code): null {
        DB::transaction(function () use ($dispatch, $code): void {
            $locked = MailDispatch::query()->withoutGlobalScopes()->whereKey($dispatch->getKey())->lockForUpdate()->first();
            if (! $locked instanceof MailDispatch || $locked->status !== MailDispatchStatus::Queued) {
                return;
            }
            $this->assertStatusTransition($locked->status, MailDispatchStatus::Rejected);
            $locked->forceFill(['status' => MailDispatchStatus::Rejected, 'error_code' => $code])->save();
        });

        return null;
    }

    /** Wartend bleiben und später erneut versuchen; der Grund steht am Auftrag. */
    private function delay(MailDispatch $dispatch, MailProviderException $e): int {
        MailDispatch::query()->withoutGlobalScopes()->whereKey($dispatch->getKey())
            ->where('status', MailDispatchStatus::Queued->value)
            ->update(['error_code' => $e->errorCode(), 'updated_at' => now()]);

        return $this->delaySeconds($dispatch, $e);
    }

    /**
     * Drosselung oder Ausfall vor der Übergabe (Anbieter-Vertrag: Ausnahme =
     * nicht gesendet): zurück in die Warteschlange, beim letzten Versuch abgewiesen.
     */
    private function backOff(MailDispatch $dispatch, MailProviderException $e, bool $lastAttempt): ?int {
        $requeued = DB::transaction(function () use ($dispatch, $e, $lastAttempt): bool {
            $locked = MailDispatch::query()->withoutGlobalScopes()->whereKey($dispatch->getKey())->lockForUpdate()->first();
            if (! $locked instanceof MailDispatch || $locked->status !== MailDispatchStatus::Sending) {
                return false;
            }
            $target = $lastAttempt ? MailDispatchStatus::Rejected : MailDispatchStatus::Queued;
            $this->assertStatusTransition($locked->status, $target);
            $locked->forceFill(['status' => $target, 'error_code' => $e->errorCode()])->save();

            return ! $lastAttempt;
        });

        return $requeued ? $this->delaySeconds($dispatch, $e) : null;
    }

    private function delaySeconds(MailDispatch $dispatch, MailProviderException $e): int {
        $fallback = self::BACKOFF[min(max(0, (int) $dispatch->attempts - 1), count(self::BACKOFF) - 1)];

        return $e instanceof MailRateLimitedException && $e->retryAfterSeconds !== null ? max(1, min($e->retryAfterSeconds, 3600)) : $fallback;
    }

    /**
     * Anhänge mit Inhalt: Uploads von der privaten Platte, Anhänge der
     * Ausgangsnachricht beim Anbieter — nur, solange die Person sie lesen darf.
     *
     * @return list<RemoteAttachment>
     *
     * @throws MailSendRefusedException
     * @throws MailProviderException
     */
    private function attachmentContents(User $sender, MailAccount $account, MailDispatchPayload $payload): array {
        $result = [];
        foreach ($payload->attachments as $entry) {
            if ($entry['kind'] === MailDispatchPayload::KIND_UPLOAD) {
                $path = (string) ($entry['path'] ?? '');
                $content = $path !== '' && Storage::disk(MailDraftFiles::DISK)->exists($path) ? Storage::disk(MailDraftFiles::DISK)->get($path) : null;
                if (! is_string($content)) {
                    throw new MailSendRefusedException('attachment_missing');
                }
                $result[] = new RemoteAttachment($entry['filename'], mimeType: $entry['mime'] ?? 'application/octet-stream', sizeBytes: strlen($content), content: $content);

                continue;
            }
            $original = MailAttachment::query()->withoutGlobalScopes()->find($entry['source_attachment_id'] ?? 0);
            $message = $original instanceof MailAttachment ? MailMessage::query()->withoutGlobalScopes()->find($original->mail_message_id) : null;
            if (! $original instanceof MailAttachment || ! $message instanceof MailMessage || (int) $message->mail_account_id !== (int) $account->id
                || ! $this->access->allowsAttachment($sender, $original)) {
                throw new MailSendRefusedException('attachment_missing');
            }
            $part = $this->reader->attachment($message, $original);
            $result[] = new RemoteAttachment($entry['filename'] !== '' ? $entry['filename'] : $part->name, mimeType: $part->mime, sizeBytes: $part->size, content: $part->content);
        }

        return $result;
    }

    /** Kennung der Ausgangsnachricht beim Anbieter, auch nach dem Verschieben über den stabilen Schlüssel. */
    private function sourceRemoteId(MailAccount $account, MailDispatchPayload $payload): ?string {
        if ($payload->source === null) {
            return null;
        }
        $message = MailMessage::query()->withoutGlobalScopes()
            ->where('mail_account_id', (int) $account->id)
            ->where('stable_key', $payload->source['stable_key'])
            ->present()
            ->orderByDesc('id')
            ->first();

        return $message instanceof MailMessage && $message->remote_id !== '' ? $message->remote_id : null;
    }

    /**
     * Ausgangsnachricht für die Bearbeitung; ist die Zeile weg, genügt ihr
     * stabiler Schlüssel im Konto.
     *
     * @param  array{message_id: int, stable_key: string}  $source
     */
    private function sourceMessage(MailDispatch $dispatch, array $source): MailMessage {
        $message = MailMessage::query()->withoutGlobalScopes()->find($source['message_id']);
        if ($message instanceof MailMessage && (int) $message->mail_account_id === (int) $dispatch->mail_account_id) {
            return $message;
        }

        return (new MailMessage)->forceFill([
            'organization_id' => (int) $dispatch->organization_id,
            'mail_account_id' => (int) $dispatch->mail_account_id,
            'stable_key' => $source['stable_key'],
        ]);
    }

    private function sentCopy(MailDispatch $dispatch): ?MailMessage {
        return MailMessage::query()->withoutGlobalScopes()
            ->where('mail_account_id', (int) $dispatch->mail_account_id)
            ->where('internet_message_id', (string) $dispatch->internet_message_id)
            ->present()
            ->whereIn('mail_folder_id', MailFolder::query()->withoutGlobalScopes()
                ->where('mail_account_id', (int) $dispatch->mail_account_id)
                ->where('role', MailFolderRole::Sent->value)
                ->select('id'))
            ->first();
    }

    /** @return string|null Fehlercode, null = abgelegt */
    private function fileCopyOutcome(MailDispatch $dispatch): ?string {
        $account = MailAccount::query()->withoutGlobalScopes()->find($dispatch->mail_account_id);
        if (! $account instanceof MailAccount || $account->status !== MailAccountStatus::Active) {
            return $account?->status === MailAccountStatus::Disconnected ? 'account_disconnected' : 'account_inactive';
        }
        $adapter = $this->providers->forAccount($account);
        $payload = MailDispatchPayload::fromArray($dispatch->payload);
        $mime = $this->mimes->get($dispatch->sent_mime_path);
        if ($adapter === null) {
            return 'provider_unavailable';
        }
        if ($payload === null || $mime === null) {
            return 'mime_missing';
        }
        try {
            $adapter->fileSentCopy($account, $payload->toOutgoingMail(trim((string) $dispatch->internet_message_id, '<>')), $mime);
        } catch (MailProviderException $e) {
            return $e->errorCode();
        } catch (Throwable $e) {
            Log::warning('Mailversand: Ablage der Gesendet-Kopie gescheitert.', ['dispatch_id' => $dispatch->id, 'exception' => $e::class]);

            return 'unexpected';
        }

        return null;
    }
}
