<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailSyncService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient;

use App\Enums\MailClient\{MailAccountEventKind, MailAccountStatus, MailFolderRole, MailRight, MailSyncOutcome};
use App\Events\MailClient\MailAccountSynced;
use App\Models\MailClient\{MailAccount, MailFolder, MailMessage};
use App\Models\Platform\{Organization, User};
use App\Services\MailClient\Contracts\MailProviderAdapter;
use App\Services\MailClient\Dto\{FolderChanges, MailAddress, MailSyncReport, RemoteFolder, RemoteMessageHeader, SyncWindow};
use App\Services\MailClient\Exceptions\{MailAuthException, MailProviderException, MailProviderUnavailableException};
use App\Services\MailClient\Organize\MailCategories;
use App\Support\OrganizationContext;
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\{CryptoHelper, StringHelper};
use Illuminate\Support\Facades\DB;

/**
 * Abgleich eines Kontos (Feature 209, Entscheidung 6): Der Adapter liefert
 * Seiten, dieser Dienst schreibt sie. Je Seite eine Transaktion, in der auch
 * der Checkpoint gespeichert wird — scheitert sie, kommt die Seite erneut.
 *
 * Neuabgleich (erste Runde, abgelaufener Checkpoint, UIDVALIDITY-Wechsel):
 * Die Runde bekommt eine neue Generation (`sync_state.generation`); jede
 * gesehene Nachricht trägt sie in `sync_generation`. Unbekannte Kennungen
 * übernehmen eine alte Zeile mit gleichem stabilem Schlüssel, so entsteht
 * keine Dublette und Zuständigkeit/Verknüpfungen bleiben. Am Rundenende gilt
 * als entfernt, was im Zeitfenster nicht mehr vorkam — nach UIDVALIDITY-Wechsel
 * alles Ungesehene, weil dessen Kennungen ungültig sind.
 *
 * Vor jeder Seite werden Kontostand und (bei angefordertem Abgleich) die
 * Mitgliedschaft frisch gelesen. Der Dienst verschiebt nie und löst keinen
 * Mail-Eingang aus.
 */
final class MailSyncService {
    private const int PAGE_SIZE = 100;

    /** Seiten je Ordner und Lauf; der nächste Lauf setzt am Checkpoint fort. */
    private const int MAX_PAGES_PER_FOLDER = 20;

    private const int SNIPPET_LENGTH = 300;

    public function __construct(
        private readonly MailProviderRegistry $providers,
        private readonly MailAccountAccess $access,
        private readonly MailCategories $categories,
    ) {}

    /**
     * @param  User|null  $requestedBy  Person, deren Aktion den Lauf ausgelöst hat; ihre Mitgliedschaft wird vor jeder Seite neu geprüft
     */
    public function syncAccount(MailAccount $account, ?User $requestedBy = null): MailSyncReport {
        $account = MailAccount::query()->withoutGlobalScopes()->whereKey($account->getKey())->first();
        $organization = $account === null ? null : Organization::query()->find($account->organization_id);
        if ($account === null || $organization === null || ! $account->status->allowsSync()) {
            return new MailSyncReport(MailSyncOutcome::Skipped);
        }

        return OrganizationContext::run($organization, function () use ($account, $requestedBy): MailSyncReport {
            $blocked = $this->blocked($account, $requestedBy);
            if ($blocked !== null) {
                return new MailSyncReport($blocked);
            }

            $adapter = $this->providers->forAccount($account);
            if ($adapter === null) {
                $this->recordProviderMissing($account);

                return new MailSyncReport(MailSyncOutcome::ProviderMissing, errorCode: 'provider_unavailable');
            }

            $totals = ['folders' => 0, 'pages' => 0, 'upserted' => 0, 'removed' => 0];
            try {
                $this->syncFolders($account, $adapter->listFolders($account));
                $folders = MailFolder::query()->withoutGlobalScopes()
                    ->where('mail_account_id', $account->getKey())
                    ->where('is_selectable', true)
                    ->orderByRaw('CASE WHEN role = ? THEN 0 ELSE 1 END', [MailFolderRole::Inbox->value])
                    ->orderBy('path')
                    ->get();

                foreach ($folders as $folder) {
                    $result = $this->syncFolder($account, $folder, $adapter, $requestedBy);
                    if ($result instanceof MailSyncOutcome) {
                        return new MailSyncReport($result, ...$totals);
                    }
                    $totals['folders']++;
                    $totals['pages'] += $result['pages'];
                    $totals['upserted'] += $result['upserted'];
                    $totals['removed'] += $result['removed'];
                }
            } catch (MailProviderException $e) {
                $this->recordFailure($account, $e);

                return new MailSyncReport(MailSyncOutcome::Failed, ...$totals, errorCode: $e->errorCode());
            }

            $this->recordSuccess($account);
            MailAccountSynced::dispatch((int) $account->getKey(), (int) $account->organization_id);

            return new MailSyncReport(MailSyncOutcome::Synced, ...$totals);
        });
    }

    /**
     * Gleicht die Ordnerliste ab: anlegen, umbenennen, Eltern setzen, Fehlendes
     * entfernen (samt Nachrichten im Zwischenspeicher). Eine leere Liste gilt
     * als Störung und entfernt nichts.
     *
     * @param  list<RemoteFolder>  $remote
     */
    private function syncFolders(MailAccount $account, array $remote): void {
        DB::transaction(function () use ($account, $remote): void {
            $existing = MailFolder::query()->withoutGlobalScopes()
                ->where('mail_account_id', $account->getKey())
                ->lockForUpdate()
                ->get()
                ->keyBy('remote_id');

            $byRemote = [];
            foreach ($remote as $folder) {
                $row = $existing->get($folder->remoteId) ?? new MailFolder([
                    'organization_id' => $account->organization_id,
                    'mail_account_id' => $account->getKey(),
                    'remote_id' => $folder->remoteId,
                ]);
                $row->fill([
                    'name' => StringHelper::truncate($folder->name, 255, ''),
                    'path' => StringHelper::truncate($folder->path, 1024, ''),
                    'role' => $folder->role,
                    'is_selectable' => $folder->isSelectable,
                ]);
                $row->save();
                $byRemote[$folder->remoteId] = $row;
            }

            foreach ($remote as $folder) {
                $parentId = $folder->parentRemoteId !== null ? ($byRemote[$folder->parentRemoteId] ?? null)?->getKey() : null;
                $row = $byRemote[$folder->remoteId];
                if ($row->parent_id !== $parentId) {
                    $row->parent_id = $parentId;
                    $row->save();
                }
            }

            if ($remote !== []) {
                $existing->reject(static fn (MailFolder $f): bool => isset($byRemote[$f->remote_id]))
                    ->each(static fn (MailFolder $f): ?bool => $f->delete());
            }
        });
    }

    /**
     * Liest Seiten eines Ordners bis zum Rundenende oder zur Seitengrenze.
     *
     * @return array{pages: int, upserted: int, removed: int}|MailSyncOutcome Abbruchgrund, wenn Konto oder Mitgliedschaft wegfielen
     */
    private function syncFolder(MailAccount $account, MailFolder $folder, MailProviderAdapter $adapter, ?User $requestedBy): array|MailSyncOutcome {
        $result = ['pages' => 0, 'upserted' => 0, 'removed' => 0];
        $state = $this->state($folder);
        if ($state['generation'] === 0) {
            $state = $this->startRound($account, $folder, $state, false, $folder->uid_validity);
        }

        for ($page = 0; $page < self::MAX_PAGES_PER_FOLDER; $page++) {
            $blocked = $this->blocked($account, $requestedBy);
            if ($blocked !== null) {
                return $blocked;
            }

            $since = $state['since'] !== null ? CarbonImmutable::parse($state['since']) : null;
            $changes = $adapter->syncFolder($account, $folder, new SyncWindow($state['checkpoint'], $since, self::PAGE_SIZE));

            $uidChanged = $changes->uidValidity !== null && $folder->uid_validity !== null && $changes->uidValidity !== (int) $folder->uid_validity;
            if ($changes->checkpointExpired || $uidChanged) {
                if ($state['checkpoint'] === null && ! $uidChanged) {
                    throw new MailProviderUnavailableException('Anbieter meldet einen abgelaufenen Checkpoint ohne Checkpoint.');
                }
                $state = $this->startRound($account, $folder, $state, $uidChanged, $changes->uidValidity ?? $folder->uid_validity);

                continue;
            }

            $applied = $this->applyPage($account, $folder, $state, $changes, $requestedBy);
            if ($applied === null) {
                return $this->blocked($account, $requestedBy) ?? MailSyncOutcome::Skipped;
            }
            [$state, $counts] = $applied;
            $result['pages']++;
            $result['upserted'] += $counts['upserted'];
            $result['removed'] += $counts['removed'];

            if ($changes->isComplete) {
                break;
            }
        }

        return $result;
    }

    /**
     * Schreibt eine Seite samt Checkpoint in einer Transaktion. Hat ein
     * paralleler Lauf den Ordner inzwischen weitergeschrieben, wird die Seite
     * verworfen (Stand passt nicht mehr zum gelesenen Checkpoint).
     *
     * @param  array{checkpoint: array<string, mixed>|null, generation: int, resync: bool, uid_reset: bool, since: string|null}  $state
     * @return array{0: array{checkpoint: array<string, mixed>|null, generation: int, resync: bool, uid_reset: bool, since: string|null}, 1: array{upserted: int, removed: int}}|null
     */
    private function applyPage(MailAccount $account, MailFolder $folder, array $state, FolderChanges $changes, ?User $requestedBy): ?array {
        return DB::transaction(function () use ($account, $folder, $state, $changes, $requestedBy): ?array {
            $lockedAccount = MailAccount::query()->withoutGlobalScopes()->whereKey($account->getKey())->lockForUpdate()->first();
            if ($lockedAccount === null || ! $lockedAccount->status->allowsSync() || ($requestedBy !== null && ! $this->memberAllowed($account, $requestedBy))) {
                return null;
            }
            $locked = MailFolder::query()->withoutGlobalScopes()->whereKey($folder->getKey())->lockForUpdate()->first();
            $current = $locked === null ? null : $this->state($locked);
            // Lose verglichen: der Checkpoint kommt einmal aus dem Adapter, einmal aus JSON.
            if ($current === null || $current['generation'] !== $state['generation'] || $current['checkpoint'] != $state['checkpoint']) {
                return null;
            }

            $generation = $state['generation'];
            $upserted = 0;
            /** @var array<string, list<string>> $remoteCategories */
            $remoteCategories = [];
            $rows = MailMessage::query()->withoutGlobalScopes()
                ->where('mail_folder_id', $folder->getKey())
                ->whereIn('remote_id', array_map(static fn (RemoteMessageHeader $h): string => $h->remoteId, $changes->upserts))
                ->get()
                ->keyBy('remote_id');

            foreach ($changes->upserts as $header) {
                $stableKey = $this->stableKey($header);
                $byRemote = $rows->get($header->remoteId);
                // Nach UIDVALIDITY-Wechsel zeigt eine alte Kennung womöglich auf eine andere Nachricht.
                $trusted = $byRemote !== null && (! $state['uid_reset'] || $byRemote->sync_generation >= $generation || $byRemote->stable_key === $stableKey);
                $row = $trusted ? $byRemote : null;
                if ($row === null && $state['resync']) {
                    $untrustedId = $byRemote?->getKey();
                    $row = MailMessage::query()->withoutGlobalScopes()
                        ->where('mail_folder_id', $folder->getKey())
                        ->where('stable_key', $stableKey)
                        ->where('sync_generation', '<', $generation)
                        ->when($untrustedId !== null, static fn ($q) => $q->whereKeyNot($untrustedId))
                        ->orderBy('id')
                        ->first();
                }
                if ($byRemote !== null && $row?->getKey() !== $byRemote->getKey()) {
                    // Kennung freigeben; die alte Zeile wird am Rundenende entfernt oder per Schlüssel übernommen.
                    $byRemote->forceFill(['remote_id' => '~' . $byRemote->getKey()])->save();
                }

                $row ??= new MailMessage([
                    'organization_id' => $account->organization_id,
                    'mail_account_id' => $account->getKey(),
                    'mail_folder_id' => $folder->getKey(),
                ]);
                $previousRemoteId = $row->exists ? (string) $row->remote_id : null;
                $row->fill($this->attributes($header, $stableKey) + ['remote_id' => $header->remoteId, 'sync_generation' => $generation, 'remote_deleted_at' => null]);
                $row->save();
                if ($previousRemoteId !== null && $previousRemoteId !== $header->remoteId && $rows->get($previousRemoteId)?->is($row) === true) {
                    $rows->forget($previousRemoteId);
                }
                $rows->put($header->remoteId, $row);
                $upserted++;
                if ($header->categories !== null) {
                    $remoteCategories[$stableKey] = $header->categories;
                }
            }
            // Anbieterkategorien (MVP-2088) in derselben Transaktion wie Kopf und Checkpoint.
            $this->categories->applyRemote($account, $remoteCategories);

            $removed = $changes->removedRemoteIds === [] ? 0 : MailMessage::query()->withoutGlobalScopes()
                ->where('mail_folder_id', $folder->getKey())
                ->whereIn('remote_id', $changes->removedRemoteIds)
                ->whereNull('remote_deleted_at')
                ->update(['remote_deleted_at' => now()]);

            $next = ['checkpoint' => $changes->checkpoint] + $state;
            if ($changes->isComplete && $state['resync']) {
                $removed += $this->removeUnseen($folder, $state);
                $next['resync'] = false;
                $next['uid_reset'] = false;
            }

            $locked->forceFill([
                'sync_state' => $next,
                'uid_validity' => $changes->uidValidity ?? $locked->uid_validity,
                'last_synced_at' => $changes->isComplete ? now() : $locked->last_synced_at,
            ])->save();
            $folder->setRawAttributes($locked->getAttributes())->syncOriginal();

            return [$next, ['upserted' => $upserted, 'removed' => $removed]];
        });
    }

    /** @param  array{checkpoint: array<string, mixed>|null, generation: int, resync: bool, uid_reset: bool, since: string|null}  $state */
    private function removeUnseen(MailFolder $folder, array $state): int {
        return MailMessage::query()->withoutGlobalScopes()
            ->where('mail_folder_id', $folder->getKey())
            ->where('sync_generation', '<', $state['generation'])
            ->whereNull('remote_deleted_at')
            ->when(! $state['uid_reset'] && $state['since'] !== null, static fn ($q) => $q->where('received_at', '>=', CarbonImmutable::parse($state['since'])))
            ->update(['remote_deleted_at' => now()]);
    }

    /**
     * Beginnt eine Runde mit neuer Generation ohne Checkpoint.
     *
     * @param  array{checkpoint: array<string, mixed>|null, generation: int, resync: bool, uid_reset: bool, since: string|null}  $state
     * @return array{checkpoint: array<string, mixed>|null, generation: int, resync: bool, uid_reset: bool, since: string|null}
     */
    private function startRound(MailAccount $account, MailFolder $folder, array $state, bool $uidReset, ?int $uidValidity): array {
        $days = (int) $account->initial_sync_days;
        $next = [
            'checkpoint' => null,
            'generation' => $state['generation'] + 1,
            'resync' => true,
            // Ein laufender Neuabgleich nach UIDVALIDITY-Wechsel bleibt einer.
            'uid_reset' => $uidReset || ($state['resync'] && $state['uid_reset']),
            'since' => $days > 0 ? CarbonImmutable::now()->subDays($days)->toIso8601String() : null,
        ];

        DB::transaction(function () use ($account, $folder, $next, $uidValidity): void {
            $locked = MailFolder::query()->withoutGlobalScopes()->whereKey($folder->getKey())->lockForUpdate()->firstOrFail();
            $locked->forceFill(['sync_state' => $next, 'uid_validity' => $uidValidity])->save();
            $folder->setRawAttributes($locked->getAttributes())->syncOriginal();
            if ($next['generation'] > 1) {
                $account->record(MailAccountEventKind::ResyncStarted, ['folder_id' => (int) $folder->getKey(), 'uid_reset' => $next['uid_reset']]);
            }
        });

        return $next;
    }

    /** @return array{checkpoint: array<string, mixed>|null, generation: int, resync: bool, uid_reset: bool, since: string|null} */
    private function state(MailFolder $folder): array {
        $raw = is_array($folder->sync_state) ? $folder->sync_state : [];

        return [
            'checkpoint' => is_array($raw['checkpoint'] ?? null) ? $raw['checkpoint'] : null,
            'generation' => (int) ($raw['generation'] ?? 0),
            'resync' => (bool) ($raw['resync'] ?? false),
            'uid_reset' => (bool) ($raw['uid_reset'] ?? false),
            'since' => is_string($raw['since'] ?? null) ? $raw['since'] : null,
        ];
    }

    /** @return array<string, mixed> */
    private function attributes(RemoteMessageHeader $header, string $stableKey): array {
        $messageId = $this->normalizeMessageId($header->internetMessageId);
        $references = array_values(array_filter(array_map($this->normalizeMessageId(...), $header->references)));
        $inReplyTo = $this->normalizeMessageId($header->inReplyTo);
        $threadSource = $header->threadKey ?? $references[0] ?? $inReplyTo ?? $messageId ?? $stableKey;

        return [
            'stable_key' => $stableKey,
            'internet_message_id' => $messageId,
            'in_reply_to' => $inReplyTo,
            'reference_ids' => $references,
            'thread_key' => CryptoHelper::hash($threadSource),
            'subject' => StringHelper::trimToNull(StringHelper::truncate($header->subject, 1000, '')),
            'from_address' => StringHelper::trimToNull(StringHelper::truncate($header->from?->address, 320, '')),
            'from_name' => StringHelper::trimToNull(StringHelper::truncate($header->from?->name, 255, '')),
            'reply_to_addresses' => $this->addresses($header->replyTo),
            'to_addresses' => $this->addresses($header->to),
            'cc_addresses' => $this->addresses($header->cc),
            'bcc_addresses' => $this->addresses($header->bcc),
            'sent_at' => $header->sentAt?->utc(),
            'received_at' => ($header->receivedAt ?? $header->sentAt)?->utc(),
            'snippet' => StringHelper::trimToNull(StringHelper::truncate($header->snippet, self::SNIPPET_LENGTH, '')),
            'is_read' => $header->isRead,
            'is_flagged' => $header->isFlagged,
            'has_attachments' => $header->hasAttachments,
            'size_bytes' => $header->sizeBytes,
        ];
    }

    /**
     * Schlüssel, der Verschieben übersteht (Entscheidung 5): vom Anbieter
     * (Graph: unveränderliche ID), sonst Hash der Message-ID, ohne sie Hash
     * aus Datum, Absender, Betreff und Größe.
     */
    private function stableKey(RemoteMessageHeader $header): string {
        if ($header->stableKey !== null && $header->stableKey !== '') {
            return strlen($header->stableKey) <= 255 ? $header->stableKey : (string) CryptoHelper::hash($header->stableKey);
        }
        $messageId = $this->normalizeMessageId($header->internetMessageId);
        if ($messageId !== null) {
            return (string) CryptoHelper::hash($messageId);
        }
        $date = $header->sentAt ?? $header->receivedAt;

        return (string) CryptoHelper::hash(implode('|', [
            $date?->utc()->format('Y-m-d\TH:i:s') ?? '',
            mb_strtolower(trim((string) $header->from?->address)),
            trim((string) $header->subject),
            (string) ($header->sizeBytes ?? ''),
        ]));
    }

    /** Einheitlich `<id>`, damit Anbieter mit und ohne Klammern denselben Schlüssel ergeben. */
    private function normalizeMessageId(?string $id): ?string {
        $core = trim(trim((string) $id), '<>');
        if ($core === '') {
            return null;
        }

        return StringHelper::truncate('<' . $core . '>', 255, '');
    }

    /**
     * @param  list<MailAddress>  $addresses
     * @return list<array{address: string, name: string|null}>
     */
    private function addresses(array $addresses): array {
        return array_map(static fn (MailAddress $a): array => $a->toArray(), $addresses);
    }

    /** Frisch gelesen: null = weiter; sonst der Grund, warum nichts mehr geschrieben wird. */
    private function blocked(MailAccount $account, ?User $requestedBy): ?MailSyncOutcome {
        $fresh = MailAccount::query()->withoutGlobalScopes()->whereKey($account->getKey())->first(['id', 'status']);
        if ($fresh === null || ! $fresh->status->allowsSync()) {
            return MailSyncOutcome::Skipped;
        }

        return $requestedBy === null || $this->memberAllowed($account, $requestedBy) ? null : MailSyncOutcome::Forbidden;
    }

    private function memberAllowed(MailAccount $account, User $user): bool {
        $fresh = User::query()->withoutGlobalScopes()->whereKey($user->getKey())->first();

        return $fresh !== null && $this->access->allows($fresh, $account, MailRight::Read);
    }

    private function recordProviderMissing(MailAccount $account): void {
        DB::transaction(function () use ($account): void {
            $locked = MailAccount::query()->withoutGlobalScopes()->whereKey($account->getKey())->lockForUpdate()->first();
            if ($locked === null || $locked->last_sync_error === 'provider_unavailable') {
                return;
            }
            $locked->forceFill(['last_sync_error' => 'provider_unavailable'])->save();
            $locked->record(MailAccountEventKind::ProviderUnavailable, ['provider' => (string) $locked->provider]);
        });
    }

    private function recordFailure(MailAccount $account, MailProviderException $e): void {
        DB::transaction(function () use ($account, $e): void {
            $locked = MailAccount::query()->withoutGlobalScopes()->whereKey($account->getKey())->lockForUpdate()->first();
            if ($locked === null) {
                return;
            }
            $first = (int) $locked->consecutive_failures === 0;
            $locked->forceFill([
                'consecutive_failures' => (int) $locked->consecutive_failures + 1,
                'last_sync_error' => $e->errorCode(),
            ]);
            if ($e instanceof MailAuthException && $locked->status->canTransitionTo(MailAccountStatus::AuthFailed)) {
                $locked->status = MailAccountStatus::AuthFailed;
                $locked->save();
                $locked->record(MailAccountEventKind::AuthFailed, ['error' => $e->errorCode()]);

                return;
            }
            $locked->save();
            if ($first) {
                $locked->record(MailAccountEventKind::SyncFailed, ['error' => $e->errorCode()]);
            }
        });
    }

    private function recordSuccess(MailAccount $account): void {
        DB::transaction(function () use ($account): void {
            $locked = MailAccount::query()->withoutGlobalScopes()->whereKey($account->getKey())->lockForUpdate()->first();
            if ($locked === null) {
                return;
            }
            $recovered = (int) $locked->consecutive_failures > 0 || $locked->last_sync_error !== null;
            $locked->forceFill(['consecutive_failures' => 0, 'last_sync_error' => null, 'last_synced_at' => now()])->save();
            if ($recovered) {
                $locked->record(MailAccountEventKind::SyncRecovered);
            }
        });
    }
}
