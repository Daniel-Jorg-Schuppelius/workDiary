<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailCacheRetention.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Lifecycle;

use App\Enums\MailClient\{MailAccountStatus, MailHandlingStatus};
use App\Models\MailClient\{MailAccount, MailAttachment, MailDraft, MailDraftAttachment, MailFollowUpLink, MailInvitationLink, MailMessage, MailMessageBody, MailMessageHandling, MailMessageInvitation};
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Hält den Zwischenspeicher eines Kontos in den Grenzen aus
 * `config/mailclient.php` (Feature 209, MVP-2045). Entfernt wird nur, was eine
 * Grenze überschreitet:
 *
 * - getrennte Konten nach `disconnected_days`: der ganze Zwischenspeicher;
 * - beim Anbieter entfernte Zeilen nach `removed_days`;
 * - Kopfzeilen nach `message_days` (mindestens der erste Abruf des Kontos)
 *   und über `max_messages_per_account` hinaus die ältesten;
 * - Texte und Anhangslisten `body_days` nach dem Laden;
 * - Zuordnungen beantworteter Einladungen ohne Termin (abgesagt, Termin
 *   gelöscht) nach `message_days` ({@see pruneInvitationLinks()}).
 *
 * Ausgenommen bleiben Nachrichten, auf die ein Entwurf antwortet oder deren
 * Anhang ein Entwurf weiterleitet, und Nachrichten mit offener Bearbeitung im
 * Team. Der Abgleich holt Entferntes nicht zurück, solange es außerhalb seines
 * Zeitfensters liegt; ein Text kommt beim nächsten Öffnen neu.
 */
final class MailCacheRetention {
    /** Zeilen je Löschbefehl, damit kein Lauf die Tabellen lange sperrt. */
    private const int CHUNK = 500;

    public function __construct(private readonly MailAccountLifecycle $lifecycle) {}

    /** @return array{messages: int, bodies: int, attachments: int} */
    public function prune(MailAccount $account, ?CarbonImmutable $now = null): array {
        $now ??= CarbonImmutable::now();
        $result = ['messages' => 0, 'bodies' => 0, 'attachments' => 0];

        if ($account->status === MailAccountStatus::Disconnected && $account->disconnected_at !== null
            && $account->disconnected_at->lt($now->subDays(self::limit('disconnected_days')))) {
            $result['messages'] = $this->lifecycle->purgeCache($account);

            return $result;
        }

        $result['messages'] += $this->deleteMessages(fn (): Builder => $this->messages($account)
            ->where('remote_deleted_at', '<', $now->subDays(self::limit('removed_days'))));

        $keepDays = max(self::limit('message_days'), (int) $account->initial_sync_days);
        $result['messages'] += $this->deleteMessages(fn (): Builder => $this->messages($account, true)
            ->where('received_at', '<', $now->subDays($keepDays)));

        $result['messages'] += $this->trimToLimit($account);

        [$bodies, $attachments] = $this->pruneBodies($account, $now->subDays(self::limit('body_days')));
        $result['bodies'] = $bodies;
        $result['attachments'] = $attachments;

        return $result;
    }

    /** Älteste Nachrichten über der Höchstzahl; ohne Eingangsdatum zählen sie als älteste. */
    private function trimToLimit(MailAccount $account): int {
        $excess = MailMessage::query()->withoutGlobalScopes()->where('mail_account_id', $account->getKey())->count() - self::limit('max_messages_per_account');
        $deleted = 0;
        while ($excess > 0) {
            $ids = $this->messages($account, true)
                ->orderByRaw('received_at IS NULL DESC')
                ->orderBy('received_at')
                ->orderBy('id')
                ->limit(min($excess, self::CHUNK))
                ->pluck('id')
                ->all();
            if ($ids === []) {
                break;
            }
            $deleted += MailMessage::query()->withoutGlobalScopes()->whereKey($ids)->delete();
            $excess -= count($ids);
        }

        return $deleted;
    }

    /**
     * Texte nach Ladezeit samt Anhangsliste der Nachricht; dazu Anhangslisten,
     * deren Text die Größengrenze des Lesens schon verdrängt hat.
     *
     * @return array{0: int, 1: int}
     */
    private function pruneBodies(MailAccount $account, CarbonImmutable $cutoff): array {
        $bodies = 0;
        $attachments = 0;
        do {
            $rows = MailMessageBody::query()->withoutGlobalScopes()
                ->whereIn('mail_message_id', $this->messages($account, true)->select('id'))
                ->where(static fn (Builder $q) => $q->where('fetched_at', '<', $cutoff)->orWhereNull('fetched_at'))
                ->orderBy('id')
                ->limit(self::CHUNK)
                ->get(['id', 'mail_message_id']);
            if ($rows->isEmpty()) {
                break;
            }
            $attachments += MailAttachment::query()->withoutGlobalScopes()->whereIn('mail_message_id', $rows->pluck('mail_message_id')->all())->delete();
            // Der Kalenderteil einer Einladung ist Inhalt wie der Text und fällt mit ihm.
            MailMessageInvitation::query()->withoutGlobalScopes()->whereIn('mail_message_id', $rows->pluck('mail_message_id')->all())->delete();
            $bodies += MailMessageBody::query()->withoutGlobalScopes()->whereKey($rows->modelKeys())->delete();
        } while ($rows->count() === self::CHUNK);

        do {
            $ids = MailAttachment::query()->withoutGlobalScopes()
                ->whereIn('mail_message_id', $this->messages($account, true)->whereDoesntHave('body')->select('id'))
                ->where('updated_at', '<', $cutoff)
                ->orderBy('id')
                ->limit(self::CHUNK)
                ->pluck('id')
                ->all();
            $attachments += $ids === [] ? 0 : MailAttachment::query()->withoutGlobalScopes()->whereKey($ids)->delete();
        } while (count($ids) === self::CHUNK);

        return [$bodies, $attachments];
    }

    /** @param  callable(): Builder<MailMessage>  $query */
    private function deleteMessages(callable $query): int {
        $deleted = 0;
        do {
            $ids = $query()->orderBy('id')->limit(self::CHUNK)->pluck('id')->all();
            $deleted += $ids === [] ? 0 : MailMessage::query()->withoutGlobalScopes()->whereKey($ids)->delete();
        } while (count($ids) === self::CHUNK);

        return $deleted;
    }

    /**
     * Nachrichten des Kontos ohne die, auf die ein Entwurf verweist; mit
     * `$keepOpenWork` auch ohne die mit offener Bearbeitung im Team oder
     * offener Nachverfolgung.
     *
     * @return Builder<MailMessage>
     */
    private function messages(MailAccount $account, bool $keepOpenWork = false): Builder {
        $accountId = (int) $account->getKey();

        return MailMessage::query()->withoutGlobalScopes()
            ->where('mail_messages.mail_account_id', $accountId)
            ->whereNotIn('mail_messages.id', MailDraft::query()->withoutGlobalScopes()
                ->where('mail_account_id', $accountId)
                ->whereNotNull('source_message_id')
                ->select('source_message_id'))
            ->whereNotIn('mail_messages.id', MailAttachment::query()->withoutGlobalScopes()
                ->whereIn('id', MailDraftAttachment::query()->withoutGlobalScopes()->whereNotNull('source_attachment_id')->select('source_attachment_id'))
                ->select('mail_message_id'))
            ->when($keepOpenWork, static fn (Builder $q) => $q
                ->whereNotIn('mail_messages.stable_key', MailMessageHandling::query()->withoutGlobalScopes()
                    ->where('mail_account_id', $accountId)
                    ->where('handling_status', MailHandlingStatus::Open->value)
                    ->select('stable_key'))
                // Offene Aufgabe oder Wiedervorlage aus der Mail (MVP-2087): der Rückweg zur Mail bleibt.
                ->whereNotIn('mail_messages.stable_key', MailFollowUpLink::query()->withoutGlobalScopes()
                    ->where('mail_account_id', $accountId)
                    ->open()
                    ->select('stable_key')));
    }

    /**
     * Zuordnungen ohne Termin dienen nur noch dazu, eine spätere Fassung
     * desselben Organisators zu erkennen; so lange wie die Kopfzeilen.
     */
    public function pruneInvitationLinks(?int $organizationId, CarbonImmutable $now): int {
        $deleted = 0;
        do {
            $ids = MailInvitationLink::query()->withoutGlobalScopes()
                ->when($organizationId !== null, static fn (Builder $q) => $q->where('organization_id', $organizationId))
                ->whereNull('event_id')
                ->where('updated_at', '<', $now->subDays(self::limit('message_days')))
                ->orderBy('id')
                ->limit(self::CHUNK)
                ->pluck('id')
                ->all();
            $deleted += $ids === [] ? 0 : MailInvitationLink::query()->withoutGlobalScopes()->whereKey($ids)->delete();
        } while (count($ids) === self::CHUNK);

        return $deleted;
    }

    /** Grenze aus `config/mailclient.php`; Werte unter 1 gelten als 1. */
    public static function limit(string $key): int {
        return max(1, (int) config('mailclient.cache.' . $key));
    }
}
