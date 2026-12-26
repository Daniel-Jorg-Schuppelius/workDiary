<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMessageActions.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Actions;

use App\Enums\MailClient\{MailActionOutcome, MailFolderRole, MailMessageAction, MailRight};
use App\Jobs\MailClient\SyncMailAccountJob;
use App\Models\MailClient\{MailAccount, MailFolder, MailMessage};
use App\Models\Platform\User;
use App\Services\MailClient\Contracts\MailProviderAdapter;
use App\Services\MailClient\Dto\RemoteFolder;
use App\Services\MailClient\Exceptions\{MailCapabilityMissingException, MailMessageNotFoundException, MailProviderException};
use App\Services\MailClient\{MailAccountAccess, MailProviderRegistry};
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Merker und Ordneraktionen an Nachrichten (Feature 209, MVP-2042).
 *
 * Der Server führt: Jede Nachricht wird in ihrer Transaktion gesperrt neu
 * gelesen und gegen Recht, Ordner der Ansicht und `remote_deleted_at`
 * geprüft, dann beim Anbieter geändert und erst danach im Zwischenspeicher.
 * Scheitert der Anbieter, bleibt der Zwischenspeicher, wie er war. Gesperrt
 * wird nur die Nachricht: der Abgleich sperrt Konto und Ordner vor seinen
 * Nachrichtenzeilen, eine Aktion darf deshalb keines von beiden sperren.
 *
 * Gelesen ist der Zustand beim Anbieter, im gemeinsamen Postfach also für
 * alle Mitglieder gleich, wie bei Outlook. Ein Lesestand je Person hätte beim
 * Anbieter kein Gegenstück und liefe mit jedem anderen Mailprogramm
 * auseinander. Dafür genügt das Leserecht; alles andere verlangt Bearbeiten.
 *
 * Verschoben wird nur, was der Adapter sicher kann; endgültig gelöscht wird
 * nie. Nach dem Verschieben hängt die Zeile mit der neuen Kennung im Ziel,
 * `stable_key` und alles an der Zeile bleiben, der Abgleich des Ziels findet
 * sie über die Kennung. Ist die Kennung im Ziel unbekannt, gilt die Zeile als
 * entfernt und der angestoßene Abgleich bringt die Nachricht im Ziel; die
 * Bearbeitung hängt am stabilen Schlüssel und bleibt.
 *
 * Kein Journal: Merker und Ordnerwechsel sind beim Anbieter umkehrbar und
 * löschen nichts endgültig. Ein Eintrag je Aktion oder Auswahl sagte über das
 * Postfach wenig, über die Arbeitsweise der Mitglieder viel.
 */
final class MailMessageActions {
    /** Höchstzahl einer Auswahl; die Postfachliste zeigt 50 je Seite. */
    public const int MAX_BULK = 100;

    /** Nach diesen Fehlern träfe jeder weitere Aufruf dasselbe: die Auswahl bricht ab. */
    private const array ABORTING_ERRORS = ['auth', 'rate_limited', 'unavailable'];

    public function __construct(
        private readonly MailProviderRegistry $providers,
        private readonly MailAccountAccess $access,
    ) {}

    /**
     * @param  list<int>  $messageIds
     * @param  int|null  $expectedFolderId  Ordner der Ansicht; liegt die Nachricht inzwischen woanders, war die Ansicht veraltet
     * @param  MailFolder|null  $target  Ziel von `move`
     */
    public function apply(User $user, array $messageIds, MailMessageAction $action, ?int $expectedFolderId, ?MailFolder $target = null): MailActionReport {
        $report = new MailActionReport($action);
        $ids = array_values(array_unique($messageIds));
        /** @var array<int, MailProviderAdapter|null> $adapters ein Adapter je Konto, damit IMAP bei einer Sitzung bleibt */
        $adapters = [];
        $resync = [];

        foreach ($ids as $index => $id) {
            $result = DB::transaction(function () use ($user, $id, $action, $expectedFolderId, $target, &$adapters): MailActionResult {
                return $this->applyOne($user, $id, $action, $expectedFolderId, $target, $adapters);
            });
            $report->add($result);
            if ($result->resync && $result->accountId !== null) {
                $resync[$result->accountId] = true;
            }
            if ($result->outcome === MailActionOutcome::NotApplied && in_array($result->errorCode, self::ABORTING_ERRORS, true)) {
                $report->skip(count($ids) - $index - 1);
                break;
            }
        }

        foreach (array_keys($resync) as $accountId) {
            SyncMailAccountJob::dispatch($accountId, (int) $user->getKey());
        }

        return $report;
    }

    /** Angebot der Oberfläche; Recht, Kontostand und Fähigkeit wie beim Ausführen. */
    public function options(User $user, MailAccount $account): MailActionOptions {
        if (! $this->access->allows($user, $account, MailRight::Read)) {
            return new MailActionOptions;
        }
        if (! $account->status->allowsSync()) {
            return new MailActionOptions(notice: 'inactive');
        }
        $adapter = $this->providers->forAccount($account);
        if ($adapter === null) {
            return new MailActionOptions(notice: 'provider_unavailable');
        }
        if (! $this->access->allows($user, $account, MailRight::Edit)) {
            return new MailActionOptions(canMarkRead: true);
        }
        if (! $adapter->capabilities($account)->canMoveSafely) {
            return new MailActionOptions(canMarkRead: true, canFlag: true, notice: 'move_unsupported');
        }

        return new MailActionOptions(
            canMarkRead: true,
            canFlag: true,
            canMove: true,
            archive: $this->roleFolder($account, MailFolderRole::Archive),
            trash: $this->roleFolder($account, MailFolderRole::Trash),
        );
    }

    /**
     * Mögliche Ziele: wählbare Ordner desselben Kontos, Sonderordner vorn.
     *
     * @return Collection<int, MailFolder>
     */
    public function moveTargets(MailFolder $current): Collection {
        $rank = array_flip(array_map(static fn (MailFolderRole $role): string => $role->value, MailFolderRole::cases()));

        return MailFolder::query()->withoutGlobalScopes()
            ->where('mail_account_id', $current->mail_account_id)
            ->where('is_selectable', true)
            ->whereKeyNot($current->getKey())
            ->get()
            ->sort(static fn (MailFolder $a, MailFolder $b): int => [$rank[$a->role->value], mb_strtolower($a->path)] <=> [$rank[$b->role->value], mb_strtolower($b->path)])
            ->values();
    }

    /** @param  array<int, MailProviderAdapter|null>  $adapters */
    private function applyOne(User $user, int $id, MailMessageAction $action, ?int $expectedFolderId, ?MailFolder $target, array &$adapters): MailActionResult {
        $message = MailMessage::query()->withoutGlobalScopes()->whereKey($id)->lockForUpdate()->first();
        if ($message === null) {
            return new MailActionResult(MailActionOutcome::Stale);
        }
        $accountId = (int) $message->mail_account_id;
        if (! $this->access->allowsMessage($user, $message, $action->right())) {
            return new MailActionResult(MailActionOutcome::Forbidden, accountId: $accountId);
        }
        if ($message->remote_deleted_at !== null || ($expectedFolderId !== null && (int) $message->mail_folder_id !== $expectedFolderId)) {
            return new MailActionResult(MailActionOutcome::Stale, accountId: $accountId);
        }
        $account = MailAccount::query()->withoutGlobalScopes()->find($accountId);
        if ($account === null || ! $account->status->allowsSync()) {
            return new MailActionResult(MailActionOutcome::Unavailable, 'inactive', $accountId);
        }
        if (! array_key_exists($accountId, $adapters)) {
            $adapters[$accountId] = $this->providers->forAccount($account);
        }
        $adapter = $adapters[$accountId];
        if ($adapter === null) {
            return new MailActionResult(MailActionOutcome::Unavailable, 'provider_unavailable', $accountId);
        }

        try {
            return $action->movesMessage()
                ? $this->move($account, $adapter, $message, $action, $target)
                : $this->setFlags($account, $adapter, $message, $action);
        } catch (MailCapabilityMissingException $e) {
            return new MailActionResult(MailActionOutcome::Unsupported, $e->capability, $accountId);
        } catch (MailProviderException $e) {
            return new MailActionResult(MailActionOutcome::NotApplied, $e->errorCode(), $accountId);
        }
    }

    private function setFlags(MailAccount $account, MailProviderAdapter $adapter, MailMessage $message, MailMessageAction $action): MailActionResult {
        $accountId = (int) $account->getKey();
        $flags = $action->flags();
        $pending = array_filter(
            ['is_read' => $flags['read'], 'is_flagged' => $flags['flagged']],
            static fn (?bool $value, string $column): bool => $value !== null && (bool) $message->getAttribute($column) !== $value,
            ARRAY_FILTER_USE_BOTH,
        );
        if ($pending === []) {
            return new MailActionResult(MailActionOutcome::Unchanged, accountId: $accountId);
        }

        try {
            $adapter->setFlags($account, $message, $flags['read'], $flags['flagged']);
        } catch (MailMessageNotFoundException) {
            $message->forceFill(['remote_deleted_at' => now()])->save();

            return new MailActionResult(MailActionOutcome::Gone, accountId: $accountId, resync: true);
        }
        $message->forceFill($pending)->save();

        return new MailActionResult(MailActionOutcome::Applied, accountId: $accountId);
    }

    private function move(MailAccount $account, MailProviderAdapter $adapter, MailMessage $message, MailMessageAction $action, ?MailFolder $target): MailActionResult {
        $accountId = (int) $account->getKey();
        $role = $action->targetRole();
        $chosen = $role !== null ? $this->roleFolder($account, $role) : $target;
        // Frisch gelesen: die Ordnerliste kann sich seit der Ansicht geändert haben.
        $folder = $chosen === null ? null : MailFolder::query()->withoutGlobalScopes()->whereKey($chosen->getKey())->first();
        if ($folder === null || (int) $folder->mail_account_id !== $accountId || ! $folder->is_selectable) {
            return new MailActionResult(MailActionOutcome::NoFolder, $role !== null ? $role->value : 'target', $accountId);
        }
        if ((int) $folder->getKey() === (int) $message->mail_folder_id) {
            return new MailActionResult(MailActionOutcome::Unchanged, accountId: $accountId);
        }

        try {
            $moved = $adapter->move($account, $message, $folder);
        } catch (MailMessageNotFoundException) {
            return $this->notFoundOnMove($account, $adapter, $message, $folder);
        }
        if ($moved->remoteId === null || $moved->remoteId === '') {
            $message->forceFill(['remote_deleted_at' => now()])->save();

            return new MailActionResult(MailActionOutcome::AppliedAwaitingSync, accountId: $accountId, resync: true);
        }
        $this->relocate($message, $folder, $moved->remoteId);

        return new MailActionResult(MailActionOutcome::Applied, accountId: $accountId);
    }

    /**
     * „Nicht gefunden“ meldet der Anbieter beim Verschieben für die Nachricht
     * wie für das Ziel (IMAP `TRYCREATE`). Nur wenn das Ziel noch besteht,
     * fehlt die Nachricht; sonst bleibt sie, und der Abgleich zieht die
     * Ordnerliste nach.
     */
    private function notFoundOnMove(MailAccount $account, MailProviderAdapter $adapter, MailMessage $message, MailFolder $target): MailActionResult {
        $accountId = (int) $account->getKey();
        try {
            $remote = array_map(static fn (RemoteFolder $folder): string => $folder->remoteId, $adapter->listFolders($account));
        } catch (MailProviderException) {
            return new MailActionResult(MailActionOutcome::NotApplied, 'not_found', $accountId, true);
        }
        if (! in_array((string) $target->remote_id, $remote, true)) {
            return new MailActionResult(MailActionOutcome::NoFolder, 'target', $accountId, true);
        }
        $message->forceFill(['remote_deleted_at' => now()])->save();

        return new MailActionResult(MailActionOutcome::Gone, accountId: $accountId, resync: true);
    }

    private function relocate(MailMessage $message, MailFolder $target, string $remoteId): void {
        $occupant = MailMessage::query()->withoutGlobalScopes()
            ->where('mail_folder_id', $target->getKey())
            ->where('remote_id', $remoteId)
            ->whereKeyNot($message->getKey())
            ->lockForUpdate()
            ->first();
        // Der Abgleich des Ziels war schneller: seine Zeile gibt die Kennung frei, die bearbeitete bleibt.
        $occupant?->forceFill(['remote_id' => '~' . $occupant->getKey(), 'remote_deleted_at' => now()])->save();

        $state = is_array($target->sync_state) ? $target->sync_state : [];
        $message->forceFill([
            'mail_folder_id' => $target->getKey(),
            'remote_id' => $remoteId,
            // Gilt als gesehen in der laufenden Runde des Ziels, sonst entfernte deren Ende die Zeile bis zum nächsten Abgleich.
            'sync_generation' => (int) ($state['generation'] ?? 0),
            'remote_deleted_at' => null,
        ])->save();
    }

    private function roleFolder(MailAccount $account, MailFolderRole $role): ?MailFolder {
        return MailFolder::query()->withoutGlobalScopes()
            ->where('mail_account_id', $account->getKey())
            ->where('role', $role->value)
            ->where('is_selectable', true)
            ->orderBy('id')
            ->first();
    }
}
