<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ImapFolderSync.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Imap;

use App\Models\MailClient\{MailAccount, MailFolder, MailMessage};
use App\Services\MailClient\Dto\{FolderChanges, RemoteMessageHeader, SyncWindow};
use App\Services\MailClient\Exceptions\MailCapabilityMissingException;
use App\Services\MailClient\Imap\Contracts\ImapSession;
use App\Services\MailClient\Imap\Dto\{ImapCapabilities, ImapMailboxStatus, ImapMessageSummary};
use Carbon\CarbonImmutable;

/**
 * Eine Seite des Abgleichs eines IMAP-Ordners (Feature 209, MVP-2037).
 *
 * Checkpoint: `uid_validity`, `last_uid` (höchste bekannte UID), `modseq`
 * (HIGHESTMODSEQ beim letzten Rundenende, nur mit CONDSTORE) und
 * `initial` (Erstabgleich läuft, dann ist `last_uid` der Lesezeiger bis `top`).
 *
 * - Erstabgleich: `UID SEARCH UID n:* SINCE` (einen Tag Spielraum, weil der
 *   Server das Datum in seiner Zone vergleicht) bis zur UIDNEXT der ersten
 *   Seite, aufsteigend in Seiten.
 * - Fortlauf: neue UIDs über `last_uid`; danach im Rest der Seite
 *   verschwundene UIDs (`UID SEARCH`) und Merker — mit CONDSTORE über
 *   `CHANGEDSINCE`, sonst durch Neulesen im Fenster von `initial_sync_days`.
 *   Geänderte Nachrichten kommen als vollständiger Kopf.
 * - Andere UIDVALIDITY ⇒ abgelaufener Checkpoint (`checkpointExpired`).
 *
 * Für Merker und Löschungen liest der Dienst den Zwischenspeicher des Ordners
 * (UID, gelesen, markiert, Empfang) — nur lesend; ohne QRESYNC kennt IMAP
 * keine Liste entfernter Nachrichten, und die Merker müssen gegen den Stand
 * des Kerns verglichen werden. Jede Seite rechnet aus Server und
 * Zwischenspeicher neu, eine wiederholte Seite ist daher unschädlich.
 */
final class ImapFolderSync {
    public function __construct(private readonly ImapMessageReader $reader) {}

    public function page(ImapSession $session, MailAccount $account, MailFolder $folder, SyncWindow $window): FolderChanges {
        $status = $session->select((string) $folder->remote_id, true);
        if ($status === null) {
            // Der Server verweigert den Ordner (etwa ohne Leserecht): nichts ändern, die Ordnerliste klärt es.
            return new FolderChanges(checkpoint: $window->checkpoint);
        }
        if ($status->uidValidity === null) {
            throw new MailCapabilityMissingException('uidvalidity');
        }
        $checkpoint = $window->checkpoint;
        if ($checkpoint !== null && (int) ($checkpoint['uid_validity'] ?? 0) !== $status->uidValidity) {
            return new FolderChanges(checkpointExpired: true, uidValidity: $status->uidValidity);
        }
        if ($checkpoint === null || ($checkpoint['initial'] ?? false) === true) {
            return $this->initialPage($session, $status, $window, $checkpoint);
        }

        return $this->followUp($session, $account, $folder, $status, $window, $checkpoint);
    }

    /** @param array<string, mixed>|null $checkpoint */
    private function initialPage(ImapSession $session, ImapMailboxStatus $status, SyncWindow $window, ?array $checkpoint): FolderChanges {
        $since = $window->since?->subDay();
        $cursor = (int) ($checkpoint['last_uid'] ?? 0);
        $uids = $session->searchUids($cursor + 1, $since);
        $top = isset($checkpoint['top']) ? (int) $checkpoint['top'] : max(($status->uidNext ?? 1) - 1, $uids !== [] ? max($uids) : 0);
        $modseq = $checkpoint !== null ? self::intOrNull($checkpoint['modseq'] ?? null) : $status->highestModseq;
        $uids = array_values(array_filter($uids, static fn (int $uid): bool => $uid <= $top));
        $page = array_slice($uids, 0, max(1, $window->pageSize));
        $upserts = $this->headers($session, $page);
        $base = ['uid_validity' => $status->uidValidity, 'modseq' => $modseq];

        if (count($uids) > count($page)) {
            return new FolderChanges($upserts, [], $base + ['last_uid' => (int) end($page), 'initial' => true, 'top' => $top], false, uidValidity: $status->uidValidity);
        }

        return new FolderChanges($upserts, [], $base + ['last_uid' => $top, 'initial' => false], true, uidValidity: $status->uidValidity);
    }

    /** @param array<string, mixed> $checkpoint */
    private function followUp(ImapSession $session, MailAccount $account, MailFolder $folder, ImapMailboxStatus $status, SyncWindow $window, array $checkpoint): FolderChanges {
        $last = (int) ($checkpoint['last_uid'] ?? 0);
        $budget = max(1, $window->pageSize);
        $base = ['uid_validity' => $status->uidValidity, 'initial' => false];

        $new = $session->searchUids($last + 1);
        if (count($new) > $budget) {
            $page = array_slice($new, 0, $budget);

            return new FolderChanges($this->headers($session, $page), [], $base + ['last_uid' => (int) end($page), 'modseq' => $checkpoint['modseq'] ?? null], false, uidValidity: $status->uidValidity);
        }
        $upserts = $this->headers($session, $new);
        $budget -= count($new);
        $newLast = max($last, $new !== [] ? max($new) : 0, ($status->uidNext ?? 1) - 1);

        $cached = $this->cached($folder, $last);
        $removed = [];
        if ($cached !== []) {
            $present = array_flip($session->searchUids((int) min(array_keys($cached))));
            foreach (array_keys($cached) as $uid) {
                if (! isset($present[$uid])) {
                    $removed[] = (string) $uid;
                    unset($cached[$uid]);
                }
            }
        }

        $changed = [];
        $oldModseq = self::intOrNull($checkpoint['modseq'] ?? null);
        $condstore = $session->capabilities()->has(ImapCapabilities::CONDSTORE) && $status->highestModseq !== null && $oldModseq !== null;
        if ($cached !== [] && (! $condstore || $status->highestModseq !== $oldModseq)) {
            $from = $condstore ? (int) min(array_keys($cached)) : $this->windowStart($account, $cached);
            $flags = $from === null ? [] : $session->fetchFlags($from, $last, $condstore ? $oldModseq : null);
            foreach ($flags as $summary) {
                $row = $cached[$summary->uid] ?? null;
                if ($row !== null && ($row['read'] !== $summary->hasFlag('\\Seen') || $row['flagged'] !== $summary->hasFlag('\\Flagged'))) {
                    $changed[] = $summary->uid;
                }
            }
        }
        $refresh = array_slice($changed, 0, $budget);
        $upserts = [...$upserts, ...$this->headers($session, $refresh)];
        $complete = count($refresh) === count($changed);

        return new FolderChanges(
            $upserts,
            $removed,
            // Unvollständig: die nächste Seite vergleicht erneut gegen den inzwischen geschriebenen Stand.
            $base + ['last_uid' => $newLast, 'modseq' => $complete ? ($status->highestModseq ?? $oldModseq) : $oldModseq],
            $complete,
            uidValidity: $status->uidValidity,
        );
    }

    /**
     * @param list<int> $uids
     * @return list<RemoteMessageHeader>
     */
    private function headers(ImapSession $session, array $uids): array {
        if ($uids === []) {
            return [];
        }

        return array_map($this->reader->header(...), array_values(array_filter(
            $session->fetchSummaries($uids),
            static fn (ImapMessageSummary $summary): bool => in_array($summary->uid, $uids, true),
        )));
    }

    /**
     * Bekannte, nicht entfernte Nachrichten bis `$last`, nach UID.
     *
     * @return array<int, array{read: bool, flagged: bool, received: CarbonImmutable|null}>
     */
    private function cached(MailFolder $folder, int $last): array {
        $rows = [];
        $messages = MailMessage::query()->withoutGlobalScopes()
            ->where('mail_folder_id', $folder->getKey())
            ->whereNull('remote_deleted_at')
            ->select(['id', 'remote_id', 'is_read', 'is_flagged', 'received_at'])
            ->lazyById(1000);
        foreach ($messages as $message) {
            $uid = (string) $message->remote_id;
            if ($uid === '' || ! ctype_digit($uid) || (int) $uid > $last || (int) $uid < 1) {
                continue;
            }
            $rows[(int) $uid] = [
                'read' => (bool) $message->is_read,
                'flagged' => (bool) $message->is_flagged,
                'received' => $message->received_at !== null ? CarbonImmutable::instance($message->received_at) : null,
            ];
        }
        ksort($rows);

        return $rows;
    }

    /**
     * Kleinste UID im Fenster von `initial_sync_days` (ohne CONDSTORE werden nur
     * dort die Merker neu gelesen); 0 Tage = alles.
     *
     * @param array<int, array{read: bool, flagged: bool, received: CarbonImmutable|null}> $cached
     */
    private function windowStart(MailAccount $account, array $cached): ?int {
        $days = (int) $account->initial_sync_days;
        $since = $days > 0 ? CarbonImmutable::now()->subDays($days) : null;
        foreach ($cached as $uid => $row) {
            if ($since === null || ($row['received'] !== null && $row['received']->greaterThanOrEqualTo($since))) {
                return $uid;
            }
        }

        return null;
    }

    private static function intOrNull(mixed $value): ?int {
        return is_int($value) || (is_string($value) && ctype_digit($value)) ? (int) $value : null;
    }
}
