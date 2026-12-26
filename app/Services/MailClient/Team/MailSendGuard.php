<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailSendGuard.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Team;

use App\Enums\MailClient\{MailFolderRole, MailHandlingStatus, MailRight, MailSendConflictKind};
use App\Models\MailClient\{MailAccount, MailDispatch, MailFolder, MailMessage, MailMessageHandling};
use App\Models\Platform\User;
use App\Services\MailClient\MailAccountAccess;
use App\Services\MailClient\Team\Dto\{MailHandlingSnapshot, MailSendCheck, MailSendConflict};
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Prüfung vor dem Senden (Feature 209, MVP-2043): Zwei Personen dürfen
 * dieselbe Nachricht öffnen; wer antwortet, erfährt vor dem Senden, was sich
 * seither geändert hat — Antwort einer anderen Person, Antwort aus einem
 * anderen Mailprogramm, neue Nachricht im Verlauf, neue Zuständigkeit,
 * erledigt. Statt einer stillen Doppelantwort verlangt die Oberfläche eine
 * ausdrückliche Bestätigung.
 *
 * Ablauf: beim Öffnen {@see snapshot()}, unmittelbar vor dem Senden
 * {@see check()} mit demselben Stand. Eigene Änderungen gelten nicht als
 * Konflikt. Das Senderecht prüft die Methode mit, frisch aus der Datenbank.
 */
final class MailSendGuard {
    /** Neue Nachrichten in diesen Ordnern ändern die Lage nicht (Entwurf, Papierkorb, Spam). */
    private const array IGNORED_ROLES = [MailFolderRole::Drafts, MailFolderRole::Trash, MailFolderRole::Junk];

    public function __construct(private readonly MailAccountAccess $access) {}

    public function snapshot(MailMessage $message): MailHandlingSnapshot {
        $handling = $this->handling($message);

        return new MailHandlingSnapshot(
            messageId: (int) $message->id,
            threadWatermark: max((int) $message->id, (int) $this->thread($message)->max('mail_messages.id')),
            assigneeId: $handling?->assigned_user_id !== null ? (int) $handling->assigned_user_id : null,
            status: $handling?->handling_status,
            lastReplyAt: $handling?->last_reply_at !== null ? CarbonImmutable::instance($handling->last_reply_at) : null,
            openedAt: CarbonImmutable::now(),
        );
    }

    /**
     * `$snapshot` null: neue Mail ohne Bezug — nur das Senderecht zählt.
     * Ist die Ausgangsnachricht aus dem Cache verschwunden, gibt es nichts zu vergleichen.
     */
    public function check(User $sender, MailAccount $account, ?MailHandlingSnapshot $snapshot = null): MailSendCheck {
        if (! $this->access->allows($sender, $account, MailRight::Send)) {
            return new MailSendCheck(false);
        }
        $source = $snapshot !== null ? MailMessage::query()->withoutGlobalScopes()->find($snapshot->messageId) : null;
        if ($snapshot === null || ! $source instanceof MailMessage) {
            return new MailSendCheck(true);
        }
        if (! $this->access->allowsMessage($sender, $source, MailRight::Read)) {
            return new MailSendCheck(false);
        }

        return new MailSendCheck(true, [...$this->handlingConflicts($sender, $source, $snapshot), ...$this->threadConflicts($source, $snapshot)]);
    }

    /** @return list<MailSendConflict> */
    private function handlingConflicts(User $sender, MailMessage $source, MailHandlingSnapshot $snapshot): array {
        $handling = $this->handling($source);
        if ($handling === null) {
            return [];
        }
        $handling->loadMissing(['assignee:id,name', 'lastReplier:id,name', 'handler:id,name']);
        $senderId = (int) $sender->id;
        $conflicts = [];

        $replyAt = $handling->last_reply_at;
        if ($replyAt !== null && $replyAt->getTimestamp() > ($snapshot->lastReplyAt?->getTimestamp() ?? 0) && (int) $handling->last_reply_user_id !== $senderId) {
            $conflicts[] = new MailSendConflict(MailSendConflictKind::Replied, $this->id($handling->last_reply_user_id), $handling->lastReplier?->name, CarbonImmutable::instance($replyAt));
        }

        $assignee = $this->id($handling->assigned_user_id);
        if ($assignee !== null && $assignee !== $senderId && $assignee !== $snapshot->assigneeId && $this->id($handling->assigner_user_id) !== $senderId) {
            $conflicts[] = new MailSendConflict(MailSendConflictKind::Reassigned, $assignee, $handling->assignee?->name, $handling->assigned_at !== null ? CarbonImmutable::instance($handling->assigned_at) : null);
        }

        if ($handling->handling_status === MailHandlingStatus::Done && $snapshot->status !== MailHandlingStatus::Done && $this->id($handling->handled_by) !== $senderId) {
            $conflicts[] = new MailSendConflict(MailSendConflictKind::Completed, $this->id($handling->handled_by), $handling->handler?->name, $handling->handled_at !== null ? CarbonImmutable::instance($handling->handled_at) : null);
        }

        return $conflicts;
    }

    /**
     * Neue Nachrichten im Verlauf: Zeilen nach der Marke, deren stabiler
     * Schlüssel beim Öffnen noch nicht im Verlauf stand — verschobene Mails
     * zählen so nicht doppelt. Was workDiary selbst versendet hat, meldet
     * schon die letzte Antwort.
     *
     * @return list<MailSendConflict>
     */
    private function threadConflicts(MailMessage $source, MailHandlingSnapshot $snapshot): array {
        $accountId = (int) $source->mail_account_id;
        $known = $this->thread($source)->where('mail_messages.id', '<=', $snapshot->threadWatermark)->select('mail_messages.stable_key');
        $ignoredFolders = MailFolder::query()->withoutGlobalScopes()->where('mail_account_id', $accountId)
            ->whereIn('role', array_map(static fn (MailFolderRole $role): string => $role->value, self::IGNORED_ROLES))
            ->select('id');
        $dispatched = MailDispatch::query()->withoutGlobalScopes()->where('mail_account_id', $accountId)
            ->whereNotNull('internet_message_id')
            ->select('internet_message_id');

        $fresh = $this->thread($source)->present()
            ->where('mail_messages.id', '>', $snapshot->threadWatermark)
            ->whereNotIn('mail_messages.stable_key', $known)
            ->whereNotIn('mail_messages.mail_folder_id', $ignoredFolders)
            ->where(static fn (Builder $q) => $q->whereNull('mail_messages.internet_message_id')->orWhereNotIn('mail_messages.internet_message_id', $dispatched))
            ->with('folder:id,role')
            ->get(['id', 'mail_folder_id', 'stable_key', 'from_address', 'sent_at', 'received_at'])
            ->unique('stable_key');
        if ($fresh->isEmpty()) {
            return [];
        }

        $account = MailAccount::query()->withoutGlobalScopes()->find($accountId);
        $own = array_values(array_filter(array_map(
            static fn (?string $address): ?string => $address !== null && $address !== '' ? mb_strtolower($address) : null,
            [$account?->email_address, $account?->graph_mailbox_address],
        )));
        [$replies, $incoming] = $fresh->partition(static fn (MailMessage $m): bool => $m->folder?->role === MailFolderRole::Sent
            || ($m->from_address !== null && in_array(mb_strtolower($m->from_address), $own, true)));

        $conflicts = [];
        foreach ([[MailSendConflictKind::RepliedElsewhere, $replies], [MailSendConflictKind::NewMessage, $incoming]] as [$kind, $messages]) {
            if ($messages->isEmpty()) {
                continue;
            }
            $latest = $messages->map(static fn (MailMessage $m) => $m->sent_at ?? $m->received_at)->filter()->max();
            $conflicts[] = new MailSendConflict($kind, at: $latest !== null ? CarbonImmutable::instance($latest) : null, count: $messages->count());
        }

        return $conflicts;
    }

    /** @return Builder<MailMessage> Alle Zeilen des Verlaufs im selben Postfach, auch verschobene. */
    private function thread(MailMessage $message): Builder {
        return MailMessage::query()->withoutGlobalScopes()
            ->where('mail_messages.mail_account_id', $message->mail_account_id)
            ->where($message->thread_key !== null ? 'mail_messages.thread_key' : 'mail_messages.stable_key', $message->thread_key ?? $message->stable_key);
    }

    private function handling(MailMessage $message): ?MailMessageHandling {
        return MailMessageHandling::query()->withoutGlobalScopes()
            ->where('mail_account_id', $message->mail_account_id)
            ->where('stable_key', $message->stable_key)
            ->first();
    }

    private function id(mixed $value): ?int {
        return $value !== null ? (int) $value : null;
    }
}
