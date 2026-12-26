<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAccountDiagnostics.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Diagnostics;

use App\Enums\MailClient\{MailAccountEventKind, MailDispatchStatus, MailHandlingStatus, MailSentCopyStatus};
use App\Models\MailClient\{MailAccount, MailAccountEvent, MailAttachment, MailDispatch, MailDraft, MailFolder, MailMessage, MailMessageBody, MailMessageHandling};
use App\Services\Mail\Security\{MailHostGuard, MailHostRejectedException, MailServer};
use App\Services\MailClient\Lifecycle\{MailCacheRetention, MailSyncSchedule};
use App\Services\MailClient\{MailErrorText, MailProviderRegistry};
use App\Services\MailClient\Reading\MailReader;
use App\Support\Trans;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * Diagnose je Postfach für Verwalter und Betrieb (Feature 209, MVP-2045):
 * Abgleich, Takt und Backoff, Warteschlange, Fehlercodes, Zwischenspeicher,
 * Server und Netzfreigabe. Gelesen werden nur Zähler, Zeitpunkte und Codes;
 * Fehlertexte kommen aus den Katalogen ({@see MailErrorText}), nie vom Server.
 */
final class MailAccountDiagnostics {
    /** Fehlerereignisse im Journal und ihr Katalog. */
    private const array ERROR_EVENTS = [
        MailAccountEventKind::AuthFailed->value => 'sync',
        MailAccountEventKind::SyncFailed->value => 'sync',
        MailAccountEventKind::TestFailed->value => 'test',
        MailAccountEventKind::ProviderUnavailable->value => 'sync',
    ];

    private const int RECENT_ERRORS = 10;

    /** Form eines anzeigbaren Fehlercodes; ein Zusatz nach `:` nur kurz und ohne Leerzeichen, damit kein Servertext durchrutscht. */
    private const string CODE_PATTERN = '/^[a-z][a-z0-9_]{0,47}(:[A-Za-z0-9._-]{1,16})?$/';

    public function __construct(
        private readonly MailProviderRegistry $providers,
        private readonly MailHostGuard $hostGuard,
    ) {}

    public function diagnose(MailAccount $account): MailAccountDiagnosis {
        $account->loadMissing(['owner:id,name', 'oauthUser:id,name']);
        $accountId = (int) $account->getKey();
        $messages = static fn () => MailMessage::query()->withoutGlobalScopes()->where('mail_account_id', $accountId);
        $messageIds = $messages()->select('id');

        $cache = [
            'folders' => MailFolder::query()->withoutGlobalScopes()->where('mail_account_id', $accountId)->count(),
            'messages' => $messages()->count(),
            'removed' => $messages()->whereNotNull('remote_deleted_at')->count(),
            'bodies' => MailMessageBody::query()->withoutGlobalScopes()->whereIn('mail_message_id', $messageIds)->count(),
            'body_bytes' => (int) MailMessageBody::query()->withoutGlobalScopes()->whereIn('mail_message_id', $messageIds)->sum('size_bytes'),
            'attachments' => MailAttachment::query()->withoutGlobalScopes()->whereIn('mail_message_id', $messageIds)->count(),
            'drafts' => MailDraft::query()->withoutGlobalScopes()->where('mail_account_id', $accountId)->count(),
            'open_handlings' => MailMessageHandling::query()->withoutGlobalScopes()->where('mail_account_id', $accountId)->where('handling_status', MailHandlingStatus::Open->value)->count(),
        ];
        $oldest = $messages()->min('received_at');

        return new MailAccountDiagnosis(
            account: $account,
            providerLabel: $this->providers->forAccount($account)?->label(),
            ownerName: $account->isPersonal() ? $account->owner?->name : null,
            nextRunAt: MailSyncSchedule::nextRunAt($account),
            intervalMinutes: MailSyncSchedule::intervalMinutes($account),
            lastErrorText: $account->last_sync_error !== null ? MailErrorText::forSync($account->last_sync_error) : null,
            dispatches: $this->dispatchCounts([$accountId])[$accountId],
            sentCopies: $this->sentCopyCounts([$accountId])[$accountId],
            cache: $cache,
            oldestMessageAt: $oldest !== null ? Carbon::parse((string) $oldest) : null,
            recentErrors: $this->recentErrors($account),
            servers: $this->servers($account),
            privateNetworkAllowed: (bool) $account->is_private_network_allowed,
            privateNetworkPermitted: (bool) config('plugins.allow_private_network_opt_in', true),
            tokenExpiresAt: $account->oauth_expires_at,
            grantHolderName: $account->oauthUser?->name,
            limits: [
                'message_days' => MailCacheRetention::limit('message_days'),
                'max_messages_per_account' => MailCacheRetention::limit('max_messages_per_account'),
                'body_days' => MailCacheRetention::limit('body_days'),
                'removed_days' => MailCacheRetention::limit('removed_days'),
                'disconnected_days' => MailCacheRetention::limit('disconnected_days'),
                'cache_bytes' => MailReader::MAX_CACHE_BYTES_PER_ACCOUNT,
                'attachment_bytes' => MailReader::MAX_ATTACHMENT_BYTES,
                'initial_sync_days' => (int) $account->initial_sync_days,
            ],
        );
    }

    /**
     * Kurzstand vieler Konten für die Übersicht: nächster Lauf, Fehlertext,
     * offene Aufträge und offene Ablage.
     *
     * @param  Collection<int, MailAccount>  $accounts
     * @return array<int, array{provider: string|null, next_run_at: CarbonInterface|null, error_text: string|null, open_dispatches: int, open_copies: int}>
     */
    public function overview(Collection $accounts): array {
        $ids = array_values(array_map('intval', $accounts->modelKeys()));
        $dispatches = $this->dispatchCounts($ids);
        $copies = $this->sentCopyCounts($ids);
        $rows = [];
        foreach ($accounts as $account) {
            $id = (int) $account->getKey();
            $rows[$id] = [
                'provider' => $this->providers->forAccount($account)?->label(),
                'next_run_at' => MailSyncSchedule::nextRunAt($account),
                'error_text' => $account->last_sync_error !== null ? MailErrorText::forSync($account->last_sync_error) : null,
                'open_dispatches' => $dispatches[$id]['queued'] + $dispatches[$id]['sending'] + $dispatches[$id]['unknown'],
                'open_copies' => $copies[$id]['pending'] + $copies[$id]['failed'],
            ];
        }

        return $rows;
    }

    /** Code in Katalogform oder `unknown`; null bleibt null. */
    public static function safeCode(?string $code): ?string {
        if ($code === null) {
            return null;
        }

        return preg_match(self::CODE_PATTERN, $code) === 1 ? $code : 'unknown';
    }

    /**
     * Journaltext eines Eintrags: übersetzter Fehlercode, Ursache und Anzahl
     * abgebrochener Aufträge; sonst nichts aus der Nutzlast.
     */
    public static function journalNote(MailAccountEvent $entry): ?string {
        $payload = $entry->payloadData();
        $parts = [];
        $error = $payload['error'] ?? null;
        if (is_string($error) && $error !== '') {
            $parts[] = $entry->event === MailAccountEventKind::TestFailed ? MailErrorText::forTest($error) : MailErrorText::forSync($error);
        }
        $cause = $payload['cause'] ?? null;
        if (is_string($cause) && preg_match('/^[a-z_]+$/', $cause) === 1) {
            $parts[] = Trans::or('mailclient_lifecycle.cause.' . $cause, '');
        }
        $cancelled = (int) ($payload['cancelled_dispatches'] ?? 0);
        if ($cancelled > 0) {
            $parts[] = trans_choice('mailclient_lifecycle.diagnostics.cancelled_dispatches', $cancelled, ['count' => $cancelled]);
        }
        $parts = array_values(array_filter($parts, static fn (string $part): bool => $part !== ''));

        return $parts === [] ? null : implode(' · ', $parts);
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array{queued: int, sending: int, unknown: int, rejected: int, cancelled: int}>
     */
    private function dispatchCounts(array $ids): array {
        $found = [];
        $rows = $ids === [] ? [] : MailDispatch::query()->withoutGlobalScopes()
            ->whereIn('mail_account_id', $ids)
            ->whereIn('status', [MailDispatchStatus::Queued->value, MailDispatchStatus::Sending->value, MailDispatchStatus::Unknown->value, MailDispatchStatus::Rejected->value, MailDispatchStatus::Cancelled->value])
            ->toBase()
            ->selectRaw('mail_account_id, status, COUNT(*) AS aggregate')
            ->groupBy('mail_account_id', 'status')
            ->get();
        foreach ($rows as $row) {
            $found[(int) $row->mail_account_id][(string) $row->status] = (int) $row->aggregate;
        }
        $counts = [];
        foreach ($ids as $id) {
            $counts[$id] = [
                'queued' => $found[$id][MailDispatchStatus::Queued->value] ?? 0,
                'sending' => $found[$id][MailDispatchStatus::Sending->value] ?? 0,
                'unknown' => $found[$id][MailDispatchStatus::Unknown->value] ?? 0,
                'rejected' => $found[$id][MailDispatchStatus::Rejected->value] ?? 0,
                'cancelled' => $found[$id][MailDispatchStatus::Cancelled->value] ?? 0,
            ];
        }

        return $counts;
    }

    /**
     * Gesendete Mails, deren Kopie im Ordner „Gesendet“ noch fehlt.
     *
     * @param  list<int>  $ids
     * @return array<int, array{pending: int, failed: int}>
     */
    private function sentCopyCounts(array $ids): array {
        $found = [];
        $rows = $ids === [] ? [] : MailDispatch::query()->withoutGlobalScopes()
            ->whereIn('mail_account_id', $ids)
            ->where('status', MailDispatchStatus::Accepted->value)
            ->whereIn('sent_copy_status', [MailSentCopyStatus::Pending->value, MailSentCopyStatus::Failed->value])
            ->toBase()
            ->selectRaw('mail_account_id, sent_copy_status, COUNT(*) AS aggregate')
            ->groupBy('mail_account_id', 'sent_copy_status')
            ->get();
        foreach ($rows as $row) {
            $found[(int) $row->mail_account_id][(string) $row->sent_copy_status] = (int) $row->aggregate;
        }
        $counts = [];
        foreach ($ids as $id) {
            $counts[$id] = [
                'pending' => $found[$id][MailSentCopyStatus::Pending->value] ?? 0,
                'failed' => $found[$id][MailSentCopyStatus::Failed->value] ?? 0,
            ];
        }

        return $counts;
    }

    /** @return list<array{source: string, code: string, text: string, at: CarbonInterface|null}> */
    private function recentErrors(MailAccount $account): array {
        $errors = [];
        $events = MailAccountEvent::query()->withoutGlobalScopes()
            ->where('mail_account_id', $account->getKey())
            ->whereIn('event', array_keys(self::ERROR_EVENTS))
            ->orderByDesc('occurred_at')->orderByDesc('id')
            ->limit(self::RECENT_ERRORS)
            ->get();
        foreach ($events as $event) {
            $source = self::ERROR_EVENTS[$event->eventKey()];
            $code = $event->event === MailAccountEventKind::ProviderUnavailable ? 'provider_unavailable' : (string) ($event->payloadData()['error'] ?? 'unknown');
            $code = (string) self::safeCode($code);
            $errors[] = ['source' => $source, 'code' => $code, 'text' => $source === 'test' ? MailErrorText::forTest($code) : MailErrorText::forSync($code), 'at' => $event->occurredAt()];
        }

        $dispatches = MailDispatch::query()->withoutGlobalScopes()
            ->where('mail_account_id', $account->getKey())
            ->whereNotNull('error_code')
            ->orderByDesc('updated_at')->orderByDesc('id')
            ->limit(self::RECENT_ERRORS)
            ->get(['id', 'error_code', 'updated_at']);
        foreach ($dispatches as $dispatch) {
            $code = (string) self::safeCode($dispatch->error_code);
            $errors[] = ['source' => 'send', 'code' => $code, 'text' => MailErrorText::forSend($code), 'at' => $dispatch->updated_at];
        }

        usort($errors, static fn (array $a, array $b): int => ($b['at']?->getTimestamp() ?? 0) <=> ($a['at']?->getTimestamp() ?? 0));

        return array_slice($errors, 0, self::RECENT_ERRORS);
    }

    /**
     * IMAP und SMTP mit dem Ergebnis des Netzschutzes ohne DNS; Anbieter mit
     * Anmeldung beim Anbieter haben keine eigenen Server.
     *
     * @return list<array{role: string, host: string, port: int, encryption: string, problem: string|null}>
     */
    private function servers(MailAccount $account): array {
        $servers = [];
        foreach (['imap', 'smtp'] as $role) {
            $host = (string) $account->getAttribute($role . '_host');
            if ($host === '') {
                continue;
            }
            $server = new MailServer($host, (int) $account->getAttribute($role . '_port'), (string) $account->getAttribute($role . '_encryption'), $account->allowsPrivateNetwork());
            $problem = null;
            try {
                $this->hostGuard->assertStorable($server);
            } catch (MailHostRejectedException $e) {
                $problem = $e->getMessage();
            }
            $servers[] = ['role' => $role, 'host' => $server->host, 'port' => $server->port, 'encryption' => $server->encryption, 'problem' => $problem];
        }

        return $servers;
    }
}
