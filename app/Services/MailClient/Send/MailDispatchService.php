<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailDispatchService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Send;

use App\Enums\MailClient\{MailAccountKind, MailAccountStatus, MailDispatchResolution, MailDispatchStatus, MailDraftMode, MailFolderRole, MailRight, MailSentCopyStatus};
use App\Jobs\MailClient\SendMailDispatchJob;
use App\Models\MailClient\{MailAccount, MailAttachment, MailDispatch, MailDraft, MailMessage};
use App\Models\Platform\User;
use App\Services\Concerns\AssertsStatusTransition;
use App\Services\MailClient\Compose\Exceptions\MailDraftConflictException;
use App\Services\MailClient\Compose\{MailAddressList, MailDraftFiles, MailDraftService};
use App\Services\MailClient\Dto\MailAddress;
use App\Services\MailClient\{MailAccountAccess, MailProviderRegistry};
use App\Services\MailClient\Send\Exceptions\{MailSendConfirmationRequiredException, MailSendRefusedException};
use App\Services\MailClient\Team\Dto\MailHandlingSnapshot;
use App\Services\MailClient\Team\MailSendGuard;
use App\Services\UI\RichText\PlainTextParagraphs;
use Carbon\CarbonInterface;
use CommonToolkit\Helper\Data\{CryptoHelper, EmailHelper, StringHelper};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Versandaufträge der Person (Feature 209, MVP-2041): Beauftragen aus dem
 * Entwurf, Klärfälle entscheiden, Ablage wiederholen. Den Auftrag selbst
 * führt {@see MailDispatcher} im Hintergrund aus.
 *
 * Zustellung höchstens einmal: Ein Dialog trägt einen Schlüssel
 * (Doppelklick, zwei Tabs, parallele Worker finden denselben Auftrag), und
 * solange ein Auftrag des Entwurfs wartet, läuft oder ungeklärt ist, entsteht
 * kein zweiter. Wer nach einem ungeklärten Ausgang erneut sendet, tut das
 * ausdrücklich mit einem neuen Auftrag und einer neuen Message-ID.
 *
 * Geplanter Versand (MVP-2090): `scheduled_at` am Auftrag. Bis zur Übergabe
 * bleibt er `queued` und lässt sich abbrechen ({@see self::cancel()}); die
 * kurze Rückgängig-Frist nach „Senden“ ist derselbe Weg. Was übergeben ist,
 * holt niemand zurück.
 */
final class MailDispatchService {
    use AssertsStatusTransition;

    /** Unterwegs: noch nicht oder gerade übergeben. */
    public const array IN_FLIGHT = [MailDispatchStatus::Queued, MailDispatchStatus::Sending];

    /** Nach so vielen Ablageversuchen wiederholt nur noch die Person. */
    public const int MAX_COPY_ATTEMPTS = 5;

    /** Abstand je bisherigem Ablageversuch. */
    private const int COPY_RETRY_MINUTES = 10;

    /** Rückgängig-Frist nach „Senden“: so lange wartet der Auftrag vor der Übergabe. */
    public const int UNDO_SECONDS = 10;

    /** Bis zu dieser Verzögerung wartet der Job in der Queue; spätere Termine reiht der Befehl `mailclient:send-scheduled` ein. */
    public const int MAX_QUEUE_DELAY_SECONDS = 900;

    /** Später als so lange nach dem Termin geht eine geplante Mail nicht mehr von selbst hinaus (Modul war aus, Server stand). */
    public const int MAX_LATENESS_HOURS = 24;

    public function __construct(
        private readonly MailAccountAccess $access,
        private readonly MailProviderRegistry $providers,
        private readonly MailSendGuard $guard,
        private readonly MailDraftService $drafts,
        private readonly MailDraftFiles $files,
        private readonly SentMimeStore $mimes,
        private readonly MailDispatcher $dispatcher,
    ) {}

    /** Derselbe Dialog ergibt denselben Schlüssel; der Bezug auf die Person verhindert fremde Treffer. */
    public static function idempotencyKey(User $sender, string $clientKey): string {
        return (string) CryptoHelper::hash('mail-send|' . (int) $sender->id . '|' . $clientKey);
    }

    public function existing(User $sender, string $clientKey): ?MailDispatch {
        return MailDispatch::query()->withoutGlobalScopes()
            ->where('idempotency_key', self::idempotencyKey($sender, $clientKey))
            ->where('user_id', (int) $sender->id)
            ->first();
    }

    /**
     * Beauftragt den Versand des Entwurfs in genau dieser Version. Liegt
     * schon ein Auftrag zum Schlüssel oder ein offener zum Entwurf vor,
     * kommt dieser zurück (`wasRecentlyCreated` = false).
     *
     * @param  string|null  $snapshotToken  Bearbeitungsstand aus dem Formular (beim Öffnen der Antwort)
     * @param  string|null  $acknowledged  bestätigter Fingerabdruck der Team-Konflikte
     * @param  CarbonInterface|null  $scheduledAt  frühester Zeitpunkt der Übergabe; null oder vergangen = sofort
     *
     * @throws MailSendRefusedException
     * @throws MailSendConfirmationRequiredException
     * @throws MailDraftConflictException
     */
    public function send(User $sender, MailDraft $draft, int $expectedVersion, string $clientKey, ?string $snapshotToken = null, ?string $acknowledged = null, ?CarbonInterface $scheduledAt = null): MailDispatch {
        $existing = $this->existing($sender, $clientKey);
        if ($existing !== null) {
            return $existing;
        }
        if (! $this->access->allowsDraft($sender, $draft)) {
            throw new MailSendRefusedException('forbidden');
        }
        $account = MailAccount::query()->withoutGlobalScopes()->find($draft->mail_account_id);
        if (! $account instanceof MailAccount) {
            throw new MailSendRefusedException('account_missing');
        }
        $refusal = $this->dispatcher->refusal($sender, $account);
        if ($refusal !== null) {
            throw new MailSendRefusedException($refusal);
        }
        $snapshot = $this->snapshot($draft, $snapshotToken);
        $check = $this->guard->check($sender, $account, $snapshot);
        if (! $check->allowed) {
            throw new MailSendRefusedException('forbidden');
        }
        if (! $check->mayProceed($acknowledged)) {
            throw new MailSendConfirmationRequiredException($check);
        }
        $ack = $check->requiresConfirmation() ? $check->fingerprint() : null;
        $filesCopy = (bool) $this->providers->forAccount($account)?->capabilities($account)->filesSentCopy;

        try {
            $planned = $scheduledAt !== null && $scheduledAt->isFuture() ? $scheduledAt->copy()->utc() : null;
            $dispatch = DB::transaction(function () use ($sender, $draft, $account, $expectedVersion, $clientKey, $snapshot, $ack, $filesCopy, $planned): MailDispatch {
                $locked = MailDraft::query()->withoutGlobalScopes()->whereKey($draft->getKey())->lockForUpdate()->first();
                if (! $locked instanceof MailDraft) {
                    throw new MailSendRefusedException('draft_missing');
                }
                $known = $this->existing($sender, $clientKey) ?? $this->openFor($locked);
                if ($known !== null) {
                    return $known;
                }
                if ((int) $locked->version !== $expectedVersion) {
                    throw new MailDraftConflictException((int) $locked->version);
                }
                $payload = $this->payload($sender, $locked, $account, $snapshot, $ack);

                return MailDispatch::query()->withoutGlobalScopes()->create([
                    'organization_id' => (int) $account->organization_id,
                    'mail_account_id' => (int) $account->id,
                    'mail_draft_id' => (int) $locked->id,
                    'user_id' => (int) $sender->id,
                    'idempotency_key' => self::idempotencyKey($sender, $clientKey),
                    'status' => MailDispatchStatus::Queued,
                    // Gilt erst ab der Annahme; vorher ist die Ablage nur vorgemerkt.
                    'sent_copy_status' => $filesCopy ? MailSentCopyStatus::NotNeeded : MailSentCopyStatus::Pending,
                    'internet_message_id' => '<' . self::messageId($account) . '>',
                    'payload' => $payload->toArray(),
                    'attempts' => 0,
                    'scheduled_at' => $planned,
                ]);
            });
        } catch (UniqueConstraintViolationException $e) {
            $dispatch = $this->existing($sender, $clientKey) ?? throw $e;
        }

        if ($dispatch->wasRecentlyCreated) {
            $this->enqueue($dispatch);
            // Eine synchrone Queue hat den Auftrag schon ausgeführt.
            $dispatch->refresh();
        }

        return $dispatch;
    }

    /**
     * Einzige Übergabe an die Warteschlange. Ein geplanter Auftrag wartet
     * dort bis zu seinem Termin; liegt der zu weit vorn, reiht ihn erst
     * {@see self::dueScheduled()} über den Scheduler ein. Ein zweites
     * Einreihen, solange der Job noch wartet, verhindert dessen Eindeutigkeit.
     */
    public function enqueue(MailDispatch $dispatch): void {
        $wait = $dispatch->status === MailDispatchStatus::Queued && $dispatch->scheduled_at !== null
            ? (int) ceil(now()->diffInSeconds($dispatch->scheduled_at, false))
            : 0;
        if ($wait > self::MAX_QUEUE_DELAY_SECONDS) {
            return;
        }
        $job = SendMailDispatchJob::dispatch((int) $dispatch->id, (int) $dispatch->organization_id);
        if ($wait > 0) {
            $job->delay($wait);
        }
    }

    /**
     * Abbrechen vor der Übergabe (Rückgängig, geplanter Versand). Läuft die
     * Übergabe schon oder ist sie vorbei, bleibt alles, wie es ist.
     */
    public function cancel(MailDispatch $dispatch): bool {
        return DB::transaction(function () use ($dispatch): bool {
            $locked = $this->lockAndRefresh($dispatch);
            if ($locked === null || $locked->status !== MailDispatchStatus::Queued) {
                return false;
            }
            $this->assertStatusTransition($locked->status, MailDispatchStatus::Cancelled);
            $locked->forceFill(['status' => MailDispatchStatus::Cancelled, 'cancelled_at' => now(), 'error_code' => null])->save();
            $dispatch->setRawAttributes($locked->getAttributes())->syncOriginal();

            return true;
        });
    }

    /** Wartender Auftrag des Entwurfs (geplant oder in der Rückgängig-Frist); solange er wartet, bleiben Entwurf und Dateien stehen. */
    public function waitingFor(MailDraft $draft): ?MailDispatch {
        return MailDispatch::query()->withoutGlobalScopes()
            ->where('mail_draft_id', (int) $draft->id)
            ->where('status', MailDispatchStatus::Queued->value)
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Geplante Aufträge einer Organisation, deren Termin gekommen ist. Was
     * länger als {@see self::MAX_LATENESS_HOURS} überfällig ist, geht nicht
     * mehr von selbst hinaus; das meldet der Lauf für hängende Aufträge.
     *
     * @return list<MailDispatch>
     */
    public function dueScheduled(int $organizationId, CarbonInterface $now): array {
        return array_values(MailDispatch::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('status', MailDispatchStatus::Queued->value)
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', $now)
            ->where('scheduled_at', '>=', $now->copy()->subHours(self::MAX_LATENESS_HOURS))
            ->orderBy('scheduled_at')
            ->orderBy('id')
            ->limit(500)
            ->get()
            ->all());
    }

    /**
     * Ungeklärt: Die Person bestätigt, dass die Mail hinausging. Die
     * Gesendet-Kopie folgt dann wie nach einer Annahme.
     */
    public function confirm(MailDispatch $dispatch): bool {
        $confirmed = DB::transaction(function () use ($dispatch): bool {
            $locked = $this->lockAndRefresh($dispatch);
            if ($locked === null || $locked->status !== MailDispatchStatus::Unknown || $locked->resolved_at !== null) {
                return false;
            }
            $this->assertStatusTransition($locked->status, MailDispatchStatus::Accepted);
            $locked->forceFill([
                'status' => MailDispatchStatus::Accepted,
                'accepted_at' => now(),
                'resolution' => MailDispatchResolution::Confirmed,
                'resolved_at' => now(),
            ])->save();

            return true;
        });
        if ($confirmed) {
            $this->dispatcher->afterAccepted($dispatch->refresh());
            if ($dispatch->sent_copy_status === MailSentCopyStatus::Pending) {
                $this->enqueue($dispatch);
            }
        }

        return $confirmed;
    }

    /**
     * Ungeklärt: Die Person sendet ausdrücklich erneut — neuer Auftrag mit
     * neuer Message-ID aus demselben Inhalt. Der alte bleibt als erledigter
     * Klärfall stehen. Ein zweiter Klick findet denselben neuen Auftrag.
     *
     * @throws MailSendRefusedException
     */
    public function resend(User $sender, MailDispatch $dispatch): MailDispatch {
        $account = MailAccount::query()->withoutGlobalScopes()->find($dispatch->mail_account_id);
        if (! $account instanceof MailAccount) {
            throw new MailSendRefusedException('account_missing');
        }
        $refusal = $this->dispatcher->refusal($sender, $account);
        if ($refusal !== null) {
            throw new MailSendRefusedException($refusal);
        }
        $key = (string) CryptoHelper::hash('mail-resend|' . (int) $dispatch->id);

        $fresh = DB::transaction(function () use ($dispatch, $key, $account): ?MailDispatch {
            $locked = $this->lockAndRefresh($dispatch);
            $again = MailDispatch::query()->withoutGlobalScopes()->where('idempotency_key', $key)->first();
            if ($again !== null) {
                return $again;
            }
            if ($locked === null || $locked->status !== MailDispatchStatus::Unknown || $locked->resolved_at !== null || ! is_array($locked->payload)) {
                return null;
            }
            $locked->forceFill(['resolution' => MailDispatchResolution::Resent, 'resolved_at' => now()])->save();
            $this->mimes->delete($locked->sent_mime_path);
            $locked->forceFill(['sent_mime_path' => null])->save();

            return MailDispatch::query()->withoutGlobalScopes()->create([
                'organization_id' => (int) $locked->organization_id,
                'mail_account_id' => (int) $locked->mail_account_id,
                'mail_draft_id' => $locked->mail_draft_id,
                'user_id' => (int) $locked->user_id,
                'idempotency_key' => $key,
                'status' => MailDispatchStatus::Queued,
                'sent_copy_status' => $locked->sent_copy_status === MailSentCopyStatus::NotNeeded ? MailSentCopyStatus::NotNeeded : MailSentCopyStatus::Pending,
                'internet_message_id' => '<' . self::messageId($account) . '>',
                'payload' => $locked->payload,
                'attempts' => 0,
            ]);
        });
        if ($fresh === null) {
            throw new MailSendRefusedException('not_open');
        }
        if ($fresh->wasRecentlyCreated) {
            $this->enqueue($fresh);
            $fresh->refresh();
        }

        return $fresh;
    }

    /**
     * Klärfall schließen: abgewiesen und erledigt, oder ungeklärt und nach
     * Prüfung im Gesendet-Ordner nicht hinausgegangen. Der Entwurf bleibt.
     */
    public function dismiss(MailDispatch $dispatch): bool {
        return DB::transaction(function () use ($dispatch): bool {
            $locked = $this->lockAndRefresh($dispatch);
            if ($locked === null || $locked->resolved_at !== null || ! in_array($locked->status, [MailDispatchStatus::Rejected, MailDispatchStatus::Unknown], true)) {
                return false;
            }
            if ($locked->status === MailDispatchStatus::Unknown) {
                $this->assertStatusTransition($locked->status, MailDispatchStatus::Rejected);
                $locked->status = MailDispatchStatus::Rejected;
            }
            $this->mimes->delete($locked->sent_mime_path);
            $locked->forceFill(['resolution' => MailDispatchResolution::Dismissed, 'resolved_at' => now(), 'sent_mime_path' => null])->save();

            return true;
        });
    }

    /** Gescheiterte Ablage der Gesendet-Kopie erneut versuchen — nie die Zustellung. */
    public function retryCopy(MailDispatch $dispatch): bool {
        $fresh = MailDispatch::query()->withoutGlobalScopes()->find($dispatch->getKey());
        if (! $fresh instanceof MailDispatch || $fresh->status !== MailDispatchStatus::Accepted || $fresh->sent_copy_status !== MailSentCopyStatus::Failed || $fresh->sent_mime_path === null) {
            return false;
        }
        $this->enqueue($fresh);

        return true;
    }

    /**
     * Ungeklärte Aufträge, deren Message-ID der Abgleich im Gesendet-Ordner
     * gefunden hat, gelten als angenommen. Ohne Konto über alle.
     *
     * @return int Anzahl geklärter Aufträge
     */
    public function resolveFromSentFolder(?MailAccount $account = null, ?int $organizationId = null): int {
        $candidates = MailDispatch::query()->withoutGlobalScopes()
            ->where('status', MailDispatchStatus::Unknown->value)
            ->whereNull('resolved_at')
            ->whereNotNull('internet_message_id')
            ->when($account !== null, static fn (Builder $q) => $q->where('mail_account_id', (int) $account?->id))
            ->when($organizationId !== null, static fn (Builder $q) => $q->where('organization_id', (int) $organizationId))
            ->whereExists(static function (QueryBuilder $query): void {
                $query->selectRaw('1')->from('mail_messages')
                    ->join('mail_folders', 'mail_folders.id', '=', 'mail_messages.mail_folder_id')
                    ->whereColumn('mail_messages.mail_account_id', 'mail_dispatches.mail_account_id')
                    ->whereColumn('mail_messages.internet_message_id', 'mail_dispatches.internet_message_id')
                    ->where('mail_folders.role', MailFolderRole::Sent->value)
                    ->whereNull('mail_messages.remote_deleted_at');
            })
            ->orderBy('id')
            ->limit(500)
            ->get();

        $resolved = 0;
        foreach ($candidates as $candidate) {
            if ($this->dispatcher->acceptFromSentFolder($candidate)) {
                $resolved++;
            }
        }

        return $resolved;
    }

    /**
     * Fällige Ablagen einer Organisation: gescheiterte mit wachsendem Abstand
     * und angenommene, deren Ablage nie lief (Worker endete nach der Annahme).
     * Nur aktive Konten; die gesicherte Mail muss noch da sein.
     *
     * @return list<MailDispatch>
     */
    public function dueCopies(int $organizationId, CarbonInterface $now): array {
        $due = MailDispatch::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('status', MailDispatchStatus::Accepted->value)
            ->whereIn('sent_copy_status', [MailSentCopyStatus::Pending->value, MailSentCopyStatus::Failed->value])
            ->whereNotNull('sent_mime_path')
            ->where('sent_copy_attempts', '<', self::MAX_COPY_ATTEMPTS)
            ->whereIn('mail_account_id', MailAccount::query()->withoutGlobalScopes()->where('status', MailAccountStatus::Active->value)->select('id'))
            ->orderBy('id')
            ->limit(200)
            ->get()
            ->filter(static fn (MailDispatch $d): bool => $d->updated_at === null
                || $d->updated_at->lessThanOrEqualTo($now->copy()->subMinutes(self::COPY_RETRY_MINUTES * max(1, (int) $d->sent_copy_attempts))))
            ->all();

        return array_values($due);
    }

    /**
     * Gesicherte Mails, die seit `$before` niemand abgelegt hat, werden
     * gelöscht; eine offene Ablage gilt dann als gescheitert.
     *
     * @return int Anzahl gelöschter Mails
     */
    public function expireStoredMail(CarbonInterface $before): int {
        $ids = MailDispatch::query()->withoutGlobalScopes()
            ->whereNotNull('sent_mime_path')
            ->where('updated_at', '<', $before)
            ->where('status', '!=', MailDispatchStatus::Sending->value)
            ->orderBy('id')
            ->pluck('id');
        $expired = 0;
        foreach ($ids as $id) {
            $path = DB::transaction(function () use ($id, $before): ?string {
                $locked = MailDispatch::query()->withoutGlobalScopes()->whereKey($id)->lockForUpdate()->first();
                if (! $locked instanceof MailDispatch || $locked->sent_mime_path === null || $locked->updated_at === null || ! $locked->updated_at->lessThan($before)) {
                    return null;
                }
                if ($locked->status === MailDispatchStatus::Accepted && $locked->sent_copy_status === MailSentCopyStatus::Pending) {
                    $this->assertStatusTransition($locked->sent_copy_status, MailSentCopyStatus::Failed);
                    $locked->sent_copy_status = MailSentCopyStatus::Failed;
                }
                if ($locked->status === MailDispatchStatus::Accepted && $locked->sent_copy_status === MailSentCopyStatus::Failed) {
                    $locked->sent_copy_error = 'expired';
                }
                $path = $locked->sent_mime_path;
                $locked->sent_mime_path = null;
                $locked->save();

                return $path;
            });
            if ($path !== null) {
                $this->mimes->delete($path);
                $expired++;
            }
        }

        return $expired;
    }

    /**
     * Für das Trennen eines Kontos (MVP-2042), nach dem Abbrechen der
     * wartenden Aufträge: Eine noch offene Ablage wird aufgegeben und jede
     * gespeicherte Mail des Kontos gelöscht. Was gerade übergeben wird,
     * schreibt sein Ergebnis selbst; Ungeklärtes bleibt Klärfall der Person.
     *
     * @return int Anzahl geänderter Aufträge
     */
    public function closeForAccount(MailAccount $account, string $reason = 'account_disconnected'): int {
        $ids = MailDispatch::query()->withoutGlobalScopes()
            ->where('mail_account_id', (int) $account->id)
            ->where(static fn (Builder $q) => $q->whereNotNull('sent_mime_path')
                ->orWhereIn('sent_copy_status', [MailSentCopyStatus::Pending->value, MailSentCopyStatus::Failed->value]))
            ->pluck('id');
        $changed = 0;
        foreach ($ids as $id) {
            $result = DB::transaction(function () use ($id, $reason): ?array {
                $locked = MailDispatch::query()->withoutGlobalScopes()->whereKey($id)->lockForUpdate()->first();
                if (! $locked instanceof MailDispatch || $locked->status === MailDispatchStatus::Sending) {
                    return null;
                }
                if ($locked->status === MailDispatchStatus::Accepted && $locked->sent_copy_status === MailSentCopyStatus::Pending) {
                    $this->assertStatusTransition($locked->sent_copy_status, MailSentCopyStatus::Failed);
                    $locked->sent_copy_status = MailSentCopyStatus::Failed;
                }
                if ($locked->status === MailDispatchStatus::Accepted && $locked->sent_copy_status === MailSentCopyStatus::Failed) {
                    $locked->sent_copy_error = $reason;
                }
                $path = $locked->sent_mime_path;
                $locked->sent_mime_path = null;
                $dirty = $locked->isDirty();
                $locked->save();

                return ['path' => $path, 'changed' => $dirty];
            });
            if ($result !== null) {
                $this->mimes->delete($result['path']);
                $changed += $result['changed'] ? 1 : 0;
            }
        }

        return $changed;
    }

    /**
     * Zahlen für den Hinweis im Postfach: was die Person klären muss und was
     * noch unterwegs ist.
     *
     * @return array{attention: int, pending: int}
     */
    public function openCounts(User $user): array {
        $rows = MailDispatch::query()->withoutGlobalScopes()
            ->accessibleTo($user, MailRight::Send)
            ->where(static fn (Builder $q) => self::whereOpen($q))
            ->selectRaw('status, sent_copy_status, count(*) as total')
            ->groupBy('status', 'sent_copy_status')
            ->toBase()
            ->get();

        $counts = ['attention' => 0, 'pending' => 0];
        foreach ($rows as $row) {
            $status = MailDispatchStatus::tryFrom((string) $row->status);
            $counts[in_array($status, self::IN_FLIGHT, true) ? 'pending' : 'attention'] += (int) $row->total;
        }

        return $counts;
    }

    /**
     * Offen im Postausgang: unterwegs, Klärfall ohne Erledigung oder
     * angenommen mit gescheiterter Ablage.
     *
     * @param  Builder<MailDispatch>  $query
     * @return Builder<MailDispatch>
     */
    public static function whereOpen(Builder $query): Builder {
        return $query
            ->whereIn('mail_dispatches.status', array_map(static fn (MailDispatchStatus $s): string => $s->value, self::IN_FLIGHT))
            ->orWhere(static fn (Builder $q) => $q->whereIn('mail_dispatches.status', [MailDispatchStatus::Unknown->value, MailDispatchStatus::Rejected->value])
                ->whereNull('mail_dispatches.resolved_at'))
            // Ohne gespeicherte Mail ist keine Ablage mehr möglich; der Auftrag zählt dann als erledigt.
            ->orWhere(static fn (Builder $q) => $q->where('mail_dispatches.status', MailDispatchStatus::Accepted->value)
                ->where('mail_dispatches.sent_copy_status', MailSentCopyStatus::Failed->value)
                ->whereNotNull('mail_dispatches.sent_mime_path'));
    }

    /** Neue Message-ID ohne Klammern; die Domain ist die des Postfachs, damit Filter sie als eigene erkennen. */
    public static function messageId(MailAccount $account): string {
        $domain = Str::after(mb_strtolower(trim((string) self::fromAddress($account)->address)), '@');

        return Str::uuid()->toString() . '@' . (preg_match('/^[a-z0-9.-]+$/', $domain) === 1 ? $domain : 'mail.invalid');
    }

    /** Absender ist immer das Postfach selbst. */
    public static function fromAddress(MailAccount $account): MailAddress {
        $address = $account->kind === MailAccountKind::Shared
            ? (StringHelper::trimToNull($account->graph_mailbox_address) ?? (string) $account->email_address)
            : (StringHelper::trimToNull($account->email_address) ?? (string) $account->graph_mailbox_address);

        return new MailAddress(trim($address), StringHelper::trimToNull($account->display_name));
    }

    /** Wartender, laufender oder ungeklärter Auftrag desselben Entwurfs. */
    private function openFor(MailDraft $draft): ?MailDispatch {
        return MailDispatch::query()->withoutGlobalScopes()
            ->where('mail_draft_id', (int) $draft->id)
            ->where(static fn (Builder $q) => $q->whereIn('status', [MailDispatchStatus::Queued->value, MailDispatchStatus::Sending->value])
                ->orWhere(static fn (Builder $u) => $u->where('status', MailDispatchStatus::Unknown->value)->whereNull('resolved_at')))
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Ältester gültiger Stand zur Ausgangsnachricht: der beim Öffnen im
     * Formular oder der am Entwurf. Fehlt beides, gilt der Stand von jetzt.
     */
    private function snapshot(MailDraft $draft, ?string $formToken): ?MailHandlingSnapshot {
        $sourceId = $draft->source_message_id !== null ? (int) $draft->source_message_id : null;
        if ($sourceId === null) {
            return null;
        }
        $candidates = array_values(array_filter(
            [MailHandlingSnapshot::fromToken($draft->handling_snapshot), MailHandlingSnapshot::fromToken($formToken)],
            static fn (?MailHandlingSnapshot $s): bool => $s !== null && $s->messageId === $sourceId,
        ));
        usort($candidates, static fn (MailHandlingSnapshot $a, MailHandlingSnapshot $b): int => $a->openedAt <=> $b->openedAt);
        if ($candidates !== []) {
            return $candidates[0];
        }
        $source = MailMessage::query()->withoutGlobalScopes()->find($sourceId);

        return $source instanceof MailMessage ? $this->guard->snapshot($source) : null;
    }

    /** @throws MailSendRefusedException */
    private function payload(User $sender, MailDraft $draft, MailAccount $account, ?MailHandlingSnapshot $snapshot, ?string $ack): MailDispatchPayload {
        $mode = $draft->mode;
        $reply = $mode === MailDraftMode::Reply || $mode === MailDraftMode::ReplyAll;
        // Antworten gehen nie an das eigene Postfach; Bcc kommt nur aus dem Entwurf, nie aus der eingehenden Mail.
        $own = $reply ? array_fill_keys(array_filter([
            EmailHelper::normalize((string) $account->email_address),
            EmailHelper::normalize((string) $account->graph_mailbox_address),
        ]), true) : [];
        $to = $this->recipients($draft->to_addresses, $own);
        $cc = $this->recipients($draft->cc_addresses, $own + $this->keys($to));
        $bcc = $this->recipients($draft->bcc_addresses, $this->keys($to) + $this->keys($cc));
        $count = count($to) + count($cc) + count($bcc);
        if ($count === 0) {
            throw new MailSendRefusedException('no_recipients');
        }
        if ($count > MailDraftService::MAX_RECIPIENTS) {
            throw new MailSendRefusedException('too_many_recipients');
        }

        $appendix = $this->drafts->appendix($draft);
        $text = trim((string) $draft->body_text);
        $html = trim((string) $draft->body_html);
        $source = $draft->source_message_id !== null ? MailMessage::query()->withoutGlobalScopes()->find($draft->source_message_id) : null;

        return new MailDispatchPayload(
            mode: $mode,
            draftVersion: (int) $draft->version,
            from: self::fromAddress($account),
            to: $to,
            cc: $cc,
            bcc: $bcc,
            subject: StringHelper::normalizeWhitespace((string) $draft->subject, true),
            text: $appendix !== '' ? $text . "\n\n" . $appendix : $text,
            inReplyTo: $reply ? StringHelper::trimToNull(trim((string) $draft->in_reply_to, " \t<>")) : null,
            references: $reply ? array_values(array_filter(array_map(static fn (mixed $id): string => trim((string) $id, " \t<>"), $draft->reference_ids ?? []))) : [],
            source: $source instanceof MailMessage ? ['message_id' => (int) $source->id, 'stable_key' => (string) $source->stable_key] : null,
            attachments: $this->attachments($sender, $draft),
            snapshot: $snapshot?->toToken(),
            acknowledged: $ack,
            html: $html !== '' ? $html . PlainTextParagraphs::toHtml($appendix) : null,
            priority: $draft->priority,
            readReceipt: $draft->is_read_receipt_requested,
        );
    }

    /**
     * @param  list<array{address?: string, name?: string|null}>|null  $entries
     * @param  array<string, true>  $exclude
     * @return list<MailAddress>
     *
     * @throws MailSendRefusedException
     */
    private function recipients(?array $entries, array $exclude): array {
        $result = [];
        foreach ($entries ?? [] as $entry) {
            $address = EmailHelper::normalize((string) ($entry['address'] ?? ''));
            if ($address === '' || isset($exclude[$address]) || isset($result[$address])) {
                continue;
            }
            if (! MailAddressList::isAcceptable($address)) {
                throw new MailSendRefusedException('invalid_recipient');
            }
            $name = StringHelper::trimToNull(StringHelper::normalizeWhitespace((string) ($entry['name'] ?? ''), true));
            $result[$address] = new MailAddress($address, $name);
        }

        return array_values($result);
    }

    /**
     * @param  list<MailAddress>  $addresses
     * @return array<string, true>
     */
    private function keys(array $addresses): array {
        return array_fill_keys(array_map(static fn (MailAddress $a): string => $a->address, $addresses), true);
    }

    /**
     * Verweise auf die Anhänge; was jetzt schon fehlt, verhindert den Auftrag.
     *
     * @return list<array{kind: string, filename: string, mime: string|null, size: int|null, path?: string, source_attachment_id?: int}>
     *
     * @throws MailSendRefusedException
     */
    private function attachments(User $sender, MailDraft $draft): array {
        $list = [];
        foreach ($draft->attachments()->withoutGlobalScopes()->orderBy('id')->get() as $attachment) {
            $entry = ['kind' => '', 'filename' => (string) $attachment->filename, 'mime' => $attachment->mime, 'size' => $attachment->size_bytes !== null ? (int) $attachment->size_bytes : null];
            if ($attachment->storage_path !== null) {
                if (! $this->files->exists($attachment)) {
                    throw new MailSendRefusedException('attachment_missing');
                }
                $list[] = [...$entry, 'kind' => MailDispatchPayload::KIND_UPLOAD, 'path' => (string) $attachment->storage_path];

                continue;
            }
            $original = $attachment->source_attachment_id !== null ? MailAttachment::query()->withoutGlobalScopes()->find($attachment->source_attachment_id) : null;
            if (! $original instanceof MailAttachment || ! $this->access->allowsAttachment($sender, $original)) {
                throw new MailSendRefusedException('attachment_missing');
            }
            $list[] = [...$entry, 'kind' => MailDispatchPayload::KIND_SOURCE, 'source_attachment_id' => (int) $original->id];
        }

        return $list;
    }

    private function lockAndRefresh(MailDispatch $dispatch): ?MailDispatch {
        return MailDispatch::query()->withoutGlobalScopes()->whereKey($dispatch->getKey())->lockForUpdate()->first();
    }
}
