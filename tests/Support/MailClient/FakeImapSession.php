<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : FakeImapSession.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Support\MailClient;

use App\Models\MailClient\MailAccount;
use App\Services\MailClient\Imap\Contracts\{ImapConnector, ImapSession};
use App\Services\MailClient\Imap\Dto\{ImapBodyPart, ImapCapabilities, ImapMailbox, ImapMailboxStatus, ImapMessageSummary, ImapTransfer};
use App\Services\MailClient\Imap\Exceptions\ImapFailure;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeInterface;
use LogicException;

/**
 * IMAP-Server im Speicher für Tests: Sitzung und Verbindungsaufbau zugleich.
 * Postfächer tragen Rohnamen (modifiziertes UTF-7), Trennzeichen, Attribute,
 * UIDVALIDITY und Nachrichten mit Merkern und MODSEQ. Jeder Befehl landet in
 * {@see $log}; {@see $beforeCommand} kann ihn mit einer {@see ImapFailure}
 * abbrechen (Verbindungsabbruch). Änderungen „von außen“ über die Helfer.
 */
final class FakeImapSession implements ImapConnector, ImapSession {
    /** @var list<string> */
    public array $capabilityNames = ['IMAP4REV1', 'UIDPLUS', 'MOVE', 'SPECIAL-USE'];

    /** @var array<string, array{delimiter: string|null, attributes: list<string>, uid_validity: int, uid_next: int, messages: array<int, array{mime: string, flags: list<string>, date: CarbonImmutable, modseq: int, structure: ImapBodyPart|null, sections: array<int|string, string>}>}> */
    public array $mailboxes = [];

    /** @var list<string> */
    public array $log = [];

    /** @var list<int> Konto-IDs je Verbindungsaufbau */
    public array $opened = [];

    /** Wird vor jedem Befehl mit dem Befehl aufgerufen; darf werfen. */
    public ?Closure $beforeCommand = null;

    public ?ImapFailure $openFailure = null;

    public bool $omitCopyUid = false;

    /** @var list<string>|null PERMANENTFLAGS; null = keine Angabe */
    public ?array $permanentFlags = ['\\Seen', '\\Flagged', '\\Deleted', '\\*'];

    private int $modseq = 1;

    private ?string $selected = null;

    public static function register(): self {
        $fake = new self;
        app()->instance(ImapConnector::class, $fake);

        return $fake;
    }

    /** @param list<string> $attributes */
    public function mailbox(string $name, ?string $delimiter = '/', array $attributes = [], int $uidValidity = 1): self {
        $this->mailboxes[$name] = ['delimiter' => $delimiter, 'attributes' => $attributes, 'uid_validity' => $uidValidity, 'uid_next' => 1, 'messages' => []];

        return $this;
    }

    /**
     * @param list<string> $flags
     * @param array<int|string, string> $sections Abschnitt → Rohinhalt
     */
    public function deliver(string $mailbox, string $mime, array $flags = [], ?string $date = null, ?ImapBodyPart $structure = null, array $sections = []): int {
        if (! isset($this->mailboxes[$mailbox])) {
            throw new LogicException('Unbekanntes Postfach: ' . $mailbox);
        }
        $uid = $this->mailboxes[$mailbox]['uid_next']++;
        $this->mailboxes[$mailbox]['messages'][$uid] = [
            'mime' => str_replace(["\r\n", "\n"], ["\n", "\r\n"], $mime),
            'flags' => $flags,
            'date' => CarbonImmutable::parse($date ?? '2026-12-16 09:00:00', 'UTC'),
            'modseq' => ++$this->modseq,
            'structure' => $structure,
            'sections' => $sections,
        ];

        return $uid;
    }

    public static function mime(string $messageId, string $subject = 'Hallo', string $body = 'Text', string $date = 'Wed, 16 Dec 2026 10:00:00 +0100'): string {
        return "Date: {$date}\r\nFrom: Erika Beispiel <erika@example.test>\r\nTo: team@example.test\r\nSubject: {$subject}\r\nMessage-ID: <{$messageId}>\r\nContent-Type: text/plain; charset=utf-8\r\n\r\n{$body}\r\n";
    }

    /** @param list<string> $flags */
    public function changeFlags(string $mailbox, int $uid, array $flags): void {
        if (! isset($this->mailboxes[$mailbox]['messages'][$uid])) {
            throw new LogicException('Unbekannte Nachricht: ' . $uid);
        }
        $this->mailboxes[$mailbox]['messages'][$uid]['flags'] = $flags;
        $this->mailboxes[$mailbox]['messages'][$uid]['modseq'] = ++$this->modseq;
    }

    public function expungeExternally(string $mailbox, int $uid): void {
        unset($this->mailboxes[$mailbox]['messages'][$uid]);
    }

    public function moveExternally(string $from, int $uid, string $to): int {
        $message = $this->mailboxes[$from]['messages'][$uid];
        unset($this->mailboxes[$from]['messages'][$uid]);

        return $this->place($to, $message);
    }

    /** Neue UIDVALIDITY, alle Nachrichten bekommen neue UIDs (wie nach einer Wiederherstellung). */
    public function renumber(string $mailbox, int $uidValidity, int $firstUid): void {
        if (! isset($this->mailboxes[$mailbox])) {
            throw new LogicException('Unbekanntes Postfach: ' . $mailbox);
        }
        $messages = $this->mailboxes[$mailbox]['messages'];
        $this->mailboxes[$mailbox]['uid_validity'] = $uidValidity;
        $this->mailboxes[$mailbox]['uid_next'] = $firstUid;
        $this->mailboxes[$mailbox]['messages'] = [];
        foreach ($messages as $message) {
            $this->place($mailbox, $message);
        }
    }

    /** @return list<int> */
    public function uids(string $mailbox): array {
        return array_keys($this->mailboxes[$mailbox]['messages']);
    }

    /** @return list<string> */
    public function flagsOf(string $mailbox, int $uid): array {
        return $this->mailboxes[$mailbox]['messages'][$uid]['flags'] ?? [];
    }

    public function open(MailAccount $account): ImapSession {
        if ($this->openFailure !== null) {
            throw $this->openFailure;
        }
        $this->opened[] = (int) $account->getKey();
        $this->selected = null;

        return $this;
    }

    public function capabilities(): ImapCapabilities {
        return new ImapCapabilities($this->capabilityNames);
    }

    public function listMailboxes(): array {
        $this->command('LIST "" "*"');

        return array_map(
            fn (string $name): ImapMailbox => new ImapMailbox($name, $this->mailboxes[$name]['delimiter'], $this->mailboxes[$name]['attributes']),
            array_map('strval', array_keys($this->mailboxes)),
        );
    }

    public function select(string $mailbox, bool $readOnly): ?ImapMailboxStatus {
        $this->command(($readOnly ? 'EXAMINE ' : 'SELECT ') . $mailbox);
        if (! isset($this->mailboxes[$mailbox]) || in_array('\\Noselect', $this->mailboxes[$mailbox]['attributes'], true)) {
            $this->selected = null;

            return null;
        }
        $this->selected = $mailbox;
        $box = $this->mailboxes[$mailbox];
        $condstore = in_array('CONDSTORE', $this->capabilityNames, true);

        return new ImapMailboxStatus($box['uid_validity'], $box['uid_next'], $condstore ? $this->modseq : null, $this->permanentFlags);
    }

    public function searchUids(int $fromUid, ?DateTimeInterface $since = null): array {
        $this->command('UID SEARCH UID ' . $fromUid . ':*' . ($since !== null ? ' SINCE ' . $since->format('j-M-Y') : ''));
        $uids = [];
        foreach ($this->messages() as $uid => $message) {
            if ($uid >= $fromUid && ($since === null || $message['date']->startOfDay()->greaterThanOrEqualTo(CarbonImmutable::instance($since)->startOfDay()))) {
                $uids[] = $uid;
            }
        }
        sort($uids);

        return $uids;
    }

    public function searchMessageId(string $messageId): array {
        $this->command('UID SEARCH HEADER Message-ID ' . $messageId);
        $uids = [];
        foreach ($this->messages() as $uid => $message) {
            if (str_contains($message['mime'], $messageId)) {
                $uids[] = $uid;
            }
        }

        return $uids;
    }

    public function fetchSummaries(array $uids): array {
        sort($uids);
        $this->command('UID FETCH ' . implode(',', $uids) . ' (UID FLAGS INTERNALDATE RFC822.SIZE BODY.PEEK[HEADER.FIELDS (…)] BODYSTRUCTURE)');
        $messages = $this->messages();
        $summaries = [];
        foreach ($uids as $uid) {
            if (! isset($messages[$uid])) {
                continue;
            }
            $message = $messages[$uid];
            $headerEnd = strpos($message['mime'], "\r\n\r\n");
            $summaries[] = new ImapMessageSummary(
                $uid,
                $message['flags'],
                $message['date'],
                strlen($message['mime']),
                $headerEnd === false ? $message['mime'] : substr($message['mime'], 0, $headerEnd + 4),
                $message['structure'] ?? new ImapBodyPart('text', 'plain', '1', ['charset' => 'utf-8'], encoding: '7bit', size: strlen($message['mime']) - (int) $headerEnd - 4, isRoot: true),
                $message['modseq'],
            );
        }

        return $summaries;
    }

    public function fetchFlags(int $fromUid, int $toUid, ?int $changedSince = null): array {
        $this->command('UID FETCH ' . $fromUid . ':' . $toUid . ' (UID FLAGS)' . ($changedSince !== null ? ' (CHANGEDSINCE ' . $changedSince . ')' : ''));
        $summaries = [];
        foreach ($this->messages() as $uid => $message) {
            if ($uid >= $fromUid && $uid <= $toUid && ($changedSince === null || $message['modseq'] > $changedSince)) {
                $summaries[] = new ImapMessageSummary($uid, $message['flags'], modseq: $message['modseq']);
            }
        }

        return $summaries;
    }

    public function fetchSections(int $uid, array $sections, int $maxBytes): array {
        $this->command('UID FETCH ' . $uid . ' (UID ' . implode(' ', array_map(static fn (string $s): string => 'BODY.PEEK[' . $s . ']', $sections)) . ')');
        $message = $this->messages()[$uid] ?? null;
        if ($message === null) {
            return [];
        }
        $headerEnd = (int) strpos($message['mime'], "\r\n\r\n");
        $available = $message['sections'] + ['HEADER' => substr($message['mime'], 0, $headerEnd + 4), 'TEXT' => substr($message['mime'], $headerEnd + 4)];
        $contents = [];
        foreach ($sections as $section) {
            $section = strtoupper($section);
            if (isset($available[$section])) {
                if (strlen($available[$section]) > $maxBytes) {
                    throw new ImapFailure(ImapFailure::TOO_LARGE);
                }
                $contents[$section] = $available[$section];
            }
        }

        return $contents;
    }

    public function storeFlags(int $uid, array $flags, bool $add): void {
        $this->command('UID STORE ' . $uid . ' ' . ($add ? '+' : '-') . 'FLAGS.SILENT (' . implode(' ', $flags) . ')');
        if (! isset($this->mailboxes[(string) $this->selected]['messages'][$uid])) {
            return;
        }
        $current = $this->mailboxes[(string) $this->selected]['messages'][$uid]['flags'];
        $next = $add ? array_values(array_unique([...$current, ...$flags])) : array_values(array_diff($current, $flags));
        $this->changeFlags((string) $this->selected, $uid, $next);
    }

    public function moveUid(int $uid, string $target): ImapTransfer {
        $this->command('UID MOVE ' . $uid . ' ' . $target);
        $message = $this->messages()[$uid] ?? null;
        if ($message === null) {
            return new ImapTransfer(null);
        }
        unset($this->mailboxes[(string) $this->selected]['messages'][$uid]);
        $newUid = $this->place($target, $message);

        return new ImapTransfer($this->omitCopyUid ? null : $newUid, true);
    }

    public function copyUid(int $uid, string $target): ImapTransfer {
        $this->command('UID COPY ' . $uid . ' ' . $target);
        $message = $this->messages()[$uid] ?? null;
        if ($message === null) {
            return new ImapTransfer(null);
        }
        $newUid = $this->place($target, $message);

        return new ImapTransfer($this->omitCopyUid ? null : $newUid);
    }

    public function expungeUid(int $uid): void {
        $this->command('UID EXPUNGE ' . $uid);
        if (in_array('\\Deleted', $this->messages()[$uid]['flags'] ?? [], true)) {
            unset($this->mailboxes[(string) $this->selected]['messages'][$uid]);
        }
    }

    public function append(string $mailbox, string $message, array $flags, ?DateTimeInterface $internalDate): int {
        $this->command('APPEND ' . $mailbox . ' (' . implode(' ', $flags) . ')');
        if (! isset($this->mailboxes[$mailbox])) {
            throw new ImapFailure(ImapFailure::COMMAND, 'NO', 'TRYCREATE');
        }

        return $this->deliver($mailbox, $message, $flags, $internalDate !== null ? CarbonImmutable::instance($internalDate)->toIso8601String() : null);
    }

    public function close(): void {
        $this->log[] = 'LOGOUT';
        $this->selected = null;
    }

    /** @return list<string> Befehle, die mit dem Präfix beginnen */
    public function commands(string $prefix): array {
        return array_values(array_filter($this->log, static fn (string $line): bool => str_starts_with($line, $prefix)));
    }

    /** @return array<int, array{mime: string, flags: list<string>, date: CarbonImmutable, modseq: int, structure: ImapBodyPart|null, sections: array<int|string, string>}> */
    private function messages(): array {
        return $this->selected !== null ? $this->mailboxes[$this->selected]['messages'] : [];
    }

    /** @param array{mime: string, flags: list<string>, date: CarbonImmutable, modseq: int, structure: ImapBodyPart|null, sections: array<int|string, string>} $message */
    private function place(string $mailbox, array $message): int {
        if (! isset($this->mailboxes[$mailbox])) {
            throw new LogicException('Unbekanntes Postfach: ' . $mailbox);
        }
        $uid = $this->mailboxes[$mailbox]['uid_next']++;
        $message['modseq'] = ++$this->modseq;
        $this->mailboxes[$mailbox]['messages'][$uid] = $message;

        return $uid;
    }

    private function command(string $command): void {
        $this->log[] = $command;
        if ($this->beforeCommand !== null) {
            ($this->beforeCommand)($command);
        }
    }
}
