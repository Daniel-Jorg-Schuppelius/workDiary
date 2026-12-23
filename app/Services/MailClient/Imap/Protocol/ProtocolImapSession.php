<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ProtocolImapSession.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Imap\Protocol;

use App\Services\MailClient\Imap\Contracts\ImapSession;
use App\Services\MailClient\Imap\Dto\{ImapBodyPart, ImapCapabilities, ImapMailbox, ImapMailboxStatus, ImapMessageSummary, ImapTransfer};
use App\Services\MailClient\Imap\Exceptions\ImapFailure;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use SensitiveParameter;
use Throwable;
use Webklex\PHPIMAP\Connection\Protocols\{ImapProtocol, Response};

/**
 * IMAP-Sitzung auf der Tiefebene von webklex: `ImapProtocol` liefert nur den
 * Datenstrom (mit TLS-Kontext) und das Schreiben; Befehle, Tags, Literale und
 * Antworten führt diese Klasse selbst. Die Hochebene von webklex (Client,
 * Folder, Message) bleibt außen vor: sie sendet NOOP vor jedem Befehl, baut
 * Verbindungen still neu auf, setzt mit `RFC822.TEXT` den Merker `\Seen` und
 * fällt beim Verschieben auf ein nacktes EXPUNGE zurück (Recherche 2026-12-17).
 *
 * Fehler, nach denen der Stand des Datenstroms unklar ist, markieren die
 * Sitzung als kaputt; {@see close()} meldet sich dann nicht mehr ab.
 */
final class ProtocolImapSession implements ImapSession {
    private const int CRYPTO = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
    private const string HEADER_FIELDS = 'DATE FROM TO CC BCC REPLY-TO SUBJECT MESSAGE-ID IN-REPLY-TO REFERENCES';
    private const string SECTION_PATTERN = '/^(?:HEADER|TEXT|\d+(?:\.\d+)*(?:\.(?:MIME|HEADER|TEXT))?)$/';
    private const string FLAG_PATTERN = '/^\\\\?[A-Za-z$][A-Za-z0-9$_-]*$/';

    private int $tag = 0;

    private bool $broken = false;

    private bool $closed = false;

    private ImapCapabilities $capabilities;

    private readonly ImapResponseReader $reader;

    /** @param resource $stream offener Datenstrom von `$protocol` */
    public function __construct(private readonly ImapProtocol $protocol, private readonly mixed $stream) {
        $this->reader = new ImapResponseReader($stream);
        $this->capabilities = new ImapCapabilities([]);
    }

    public function __destruct() {
        $this->close();
    }

    /** Begrüßung, TLS (sofort oder per STARTTLS) und CAPABILITY. */
    public function start(bool $implicitTls): void {
        if ($implicitTls) {
            $this->enableTls();
        }
        $greeting = $this->guarded(fn (): ImapResponseLine => $this->reader->read());
        if ($greeting->tag !== ImapResponseLine::UNTAGGED || $greeting->status !== 'OK') {
            $this->broken = true;

            throw new ImapFailure($greeting->status === 'BYE' ? ImapFailure::CLOSED : ImapFailure::PROTOCOL);
        }
        if (! $implicitTls) {
            if (! $this->run(['STARTTLS'])->ok()) {
                $this->broken = true;

                throw new ImapFailure(ImapFailure::TLS_UNSUPPORTED);
            }
            $this->enableTls();
        }
        $this->refreshCapabilities();
    }

    public function login(string $username, #[SensitiveParameter] string $password): void {
        if ($this->capabilities->has(ImapCapabilities::LOGINDISABLED)) {
            throw new ImapFailure(ImapFailure::LOGIN_DISABLED);
        }
        $reply = $this->run(['LOGIN ', self::astring($username), ' ', self::astring($password)]);
        if (! $reply->ok()) {
            $code = $reply->tagged->code;

            throw new ImapFailure($code === 'UNAVAILABLE' ? ImapFailure::COMMAND : ImapFailure::AUTH, $reply->tagged->status, $code);
        }
        // Die Fähigkeiten ändern sich mit der Anmeldung (RFC 3501 6.2.3).
        $this->refreshCapabilities();
    }

    public function capabilities(): ImapCapabilities {
        return $this->capabilities;
    }

    public function listMailboxes(): array {
        $reply = $this->capabilities->has(ImapCapabilities::SPECIAL_USE) ? $this->run(['LIST "" "*" RETURN (SPECIAL-USE)']) : null;
        if ($reply === null || ! $reply->ok()) {
            $reply = $this->run(['LIST "" "*"'])->assertOk();
        }
        $mailboxes = [];
        foreach ($reply->data('LIST') as $row) {
            if (! is_string($row[2] ?? null)) {
                continue;
            }
            $attributes = array_values(array_filter(is_array($row[0] ?? null) ? $row[0] : [], is_string(...)));
            $mailboxes[] = new ImapMailbox($row[2], is_string($row[1] ?? null) && $row[1] !== '' ? $row[1] : null, $attributes);
        }

        return $mailboxes;
    }

    public function select(string $mailbox, bool $readOnly): ?ImapMailboxStatus {
        $condstore = $this->capabilities->has(ImapCapabilities::CONDSTORE) ? ' (CONDSTORE)' : '';
        $reply = $this->run([$readOnly ? 'EXAMINE ' : 'SELECT ', self::astring($mailbox), $condstore]);
        if ($reply->tagged->status === 'NO') {
            return null;
        }
        $codes = $reply->assertOk()->codes();
        $flags = $codes['PERMANENTFLAGS'][0] ?? null;

        return new ImapMailboxStatus(
            self::number($codes['UIDVALIDITY'][0] ?? null),
            self::number($codes['UIDNEXT'][0] ?? null),
            isset($codes['NOMODSEQ']) ? null : self::number($codes['HIGHESTMODSEQ'][0] ?? null),
            is_array($flags) ? array_values(array_filter($flags, is_string(...))) : null,
        );
    }

    public function searchUids(int $fromUid, ?DateTimeInterface $since = null): array {
        $fromUid = max(1, $fromUid);
        $reply = $this->run(['UID SEARCH UID ' . $fromUid . ':*' . ($since !== null ? ' SINCE ' . $since->format('j-M-Y') : '')])->assertOk();

        return array_values(array_filter(self::searchResult($reply), static fn (int $uid): bool => $uid >= $fromUid));
    }

    public function searchMessageId(string $messageId): array {
        return self::searchResult($this->run(['UID SEARCH HEADER Message-ID ', self::astring($messageId)])->assertOk());
    }

    public function fetchSummaries(array $uids): array {
        if ($uids === []) {
            return [];
        }
        $reply = $this->run(['UID FETCH ' . self::uidSet($uids) . ' (UID FLAGS INTERNALDATE RFC822.SIZE BODY.PEEK[HEADER.FIELDS (' . self::HEADER_FIELDS . ')] BODYSTRUCTURE)'])->assertOk();

        return $this->summaries($reply, static fn (int $uid): bool => in_array($uid, $uids, true));
    }

    public function fetchFlags(int $fromUid, int $toUid, ?int $changedSince = null): array {
        if ($toUid < $fromUid || $toUid < 1) {
            return [];
        }
        $modifier = $changedSince !== null && $this->capabilities->has(ImapCapabilities::CONDSTORE) ? ' (CHANGEDSINCE ' . $changedSince . ')' : '';
        $reply = $this->run(['UID FETCH ' . max(1, $fromUid) . ':' . $toUid . ' (UID FLAGS)' . $modifier])->assertOk();

        return $this->summaries($reply, static fn (int $uid): bool => $uid >= $fromUid && $uid <= $toUid);
    }

    public function fetchSections(int $uid, array $sections, int $maxBytes): array {
        $items = [];
        foreach ($sections as $section) {
            $section = strtoupper($section);
            if (preg_match(self::SECTION_PATTERN, $section) !== 1) {
                throw new ImapFailure(ImapFailure::PROTOCOL);
            }
            $items[] = 'BODY.PEEK[' . $section . ']';
        }
        if ($items === []) {
            return [];
        }
        $this->reader->limitLiterals($maxBytes);
        try {
            $reply = $this->run(['UID FETCH ' . $uid . ' (UID ' . implode(' ', $items) . ')'])->assertOk();
        } finally {
            $this->reader->limitLiterals(null);
        }
        $contents = [];
        foreach ($this->fetchItems($reply) as $found => $values) {
            if ($found !== $uid) {
                continue;
            }
            foreach ($values as $key => $value) {
                if (is_string($value) && preg_match('/^BODY\[([^\]]*)\]/', $key, $match) === 1) {
                    $contents[strtoupper($match[1])] = $value;
                }
            }
        }

        return $contents;
    }

    public function storeFlags(int $uid, array $flags, bool $add): void {
        foreach ($flags as $flag) {
            if (preg_match(self::FLAG_PATTERN, $flag) !== 1) {
                throw new ImapFailure(ImapFailure::PROTOCOL);
            }
        }
        $this->run(['UID STORE ' . $uid . ' ' . ($add ? '+' : '-') . 'FLAGS.SILENT (' . implode(' ', $flags) . ')'])->assertOk();
    }

    public function moveUid(int $uid, string $target): ImapTransfer {
        return self::transfer($this->run(['UID MOVE ' . $uid . ' ', self::astring($target)])->assertOk());
    }

    public function copyUid(int $uid, string $target): ImapTransfer {
        return self::transfer($this->run(['UID COPY ' . $uid . ' ', self::astring($target)])->assertOk());
    }

    public function expungeUid(int $uid): void {
        $this->run(['UID EXPUNGE ' . $uid])->assertOk();
    }

    public function append(string $mailbox, string $message, array $flags, ?DateTimeInterface $internalDate): ?int {
        foreach ($flags as $flag) {
            if (preg_match(self::FLAG_PATTERN, $flag) !== 1) {
                throw new ImapFailure(ImapFailure::PROTOCOL);
            }
        }
        $date = $internalDate !== null ? ' "' . $internalDate->format('d-M-Y H:i:s O') . '"' : '';
        $reply = $this->run(['APPEND ', self::astring($mailbox), ' (' . implode(' ', $flags) . ')' . $date . ' ', [$message]])->assertOk();

        return self::number($reply->codes()['APPENDUID'][1] ?? null);
    }

    public function close(): void {
        if ($this->closed) {
            return;
        }
        $this->closed = true;
        if (! $this->broken) {
            try {
                $this->run(['LOGOUT']);
            } catch (Throwable) {
                // Die Verbindung ist ohnehin am Ende.
            }
        }
        try {
            fclose($this->stream);
        } catch (Throwable) {
            // bereits geschlossen
        }
        $this->protocol->reset();
    }

    /**
     * Sendet einen Befehl und liest bis zur getaggten Antwort. `$parts` ist
     * Befehlstext; ein Element als Liste `[$daten]` geht als Literal (RFC 3501
     * 4.3) — der Server muss es mit `+` anfordern, sonst gilt seine Antwort.
     *
     * @param list<string|array{0: string}> $parts
     */
    private function run(array $parts): ImapReply {
        if ($this->closed && $parts !== ['LOGOUT']) {
            throw new ImapFailure(ImapFailure::CLOSED);
        }
        $tag = 'W' . ++$this->tag;

        return $this->guarded(function () use ($tag, $parts): ImapReply {
            $line = $tag . ' ';
            $untagged = [];
            foreach ($parts as $part) {
                if (is_string($part)) {
                    $line .= $part;

                    continue;
                }
                $this->send($line . '{' . strlen($part[0]) . '}');
                while (true) {
                    $response = $this->reader->read();
                    if ($response->tag === ImapResponseLine::CONTINUATION) {
                        break;
                    }
                    if ($response->tag === $tag) {
                        return new ImapReply($response, $untagged);
                    }
                    $untagged[] = $this->untagged($response);
                }
                $line = $part[0];
            }
            $this->send($line);
            while (true) {
                $response = $this->reader->read();
                if ($response->tag === $tag) {
                    return new ImapReply($response, $untagged);
                }
                $untagged[] = $this->untagged($response);
            }
        });
    }

    /**
     * @template T
     * @param callable(): T $step
     * @return T
     */
    private function guarded(callable $step): mixed {
        try {
            return $step();
        } catch (ImapFailure $e) {
            $this->broken = $this->broken || $e->breaksSession();

            throw $e;
        }
    }

    private function untagged(ImapResponseLine $response): ImapResponseLine {
        if ($response->tag !== ImapResponseLine::UNTAGGED) {
            throw new ImapFailure(ImapFailure::PROTOCOL);
        }
        if (isset($response->data[0]) && is_string($response->data[0]) && strcasecmp($response->data[0], 'CAPABILITY') === 0) {
            $this->capabilities = new ImapCapabilities(array_slice($response->data, 1));
        }

        return $response;
    }

    private function send(string $line): void {
        try {
            $this->protocol->write(new Response(0), $line);
        } catch (Throwable) {
            // Ohne Vorgänger: der Stack der Schreibmethode trüge Befehl samt Passwort oder Mailinhalt.
            throw new ImapFailure(ImapFailure::CLOSED);
        }
    }

    private function enableTls(): void {
        try {
            $enabled = stream_socket_enable_crypto($this->stream, true, self::CRYPTO);
        } catch (Throwable) {
            $enabled = false;
        }
        if ($enabled !== true) {
            $this->broken = true;

            throw new ImapFailure(ImapFailure::TLS);
        }
    }

    private function refreshCapabilities(): void {
        $this->run(['CAPABILITY'])->assertOk();
    }

    /**
     * @param callable(int): bool $wanted
     * @return list<ImapMessageSummary>
     */
    private function summaries(ImapReply $reply, callable $wanted): array {
        $summaries = [];
        foreach ($this->fetchItems($reply) as $uid => $items) {
            if (! $wanted($uid)) {
                continue;
            }
            $headers = null;
            foreach ($items as $key => $value) {
                if (str_starts_with($key, 'BODY[HEADER') && is_string($value)) {
                    $headers = $value;
                }
            }
            $flags = $items['FLAGS'] ?? [];
            $structure = $items['BODYSTRUCTURE'] ?? null;
            $modseq = $items['MODSEQ'] ?? null;
            $summaries[] = new ImapMessageSummary(
                $uid,
                is_array($flags) ? array_values(array_filter($flags, is_string(...))) : [],
                self::internalDate($items['INTERNALDATE'] ?? null),
                self::number($items['RFC822.SIZE'] ?? null),
                $headers,
                is_array($structure) && $structure !== [] ? ImapBodyPart::fromTokens(array_values($structure)) : null,
                self::number(is_array($modseq) ? ($modseq[0] ?? null) : null),
            );
        }
        usort($summaries, static fn (ImapMessageSummary $a, ImapMessageSummary $b): int => $a->uid <=> $b->uid);

        return $summaries;
    }

    /**
     * FETCH-Daten je UID; mehrere Zeilen derselben UID (auch unaufgefordert) werden zusammengeführt.
     *
     * @return array<int, array<string, mixed>>
     */
    private function fetchItems(ImapReply $reply): array {
        $byUid = [];
        foreach ($reply->data('FETCH') as $row) {
            $list = $row[1] ?? null;
            if (! is_array($list)) {
                continue;
            }
            $items = [];
            for ($i = 0; $i + 1 < count($list); $i += 2) {
                if (is_string($list[$i])) {
                    $items[strtoupper($list[$i])] = $list[$i + 1];
                }
            }
            $uid = self::number($items['UID'] ?? null);
            if ($uid !== null) {
                $byUid[$uid] = $items + ($byUid[$uid] ?? []);
            }
        }

        return $byUid;
    }

    /** @return list<int> */
    private static function searchResult(ImapReply $reply): array {
        $uids = [];
        foreach ($reply->data('SEARCH') as $row) {
            foreach ($row as $token) {
                $uid = self::number($token);
                if ($uid !== null) {
                    $uids[] = $uid;
                }
            }
        }
        $uids = array_values(array_unique($uids));
        sort($uids);

        return $uids;
    }

    private static function transfer(ImapReply $reply): ImapTransfer {
        $copy = $reply->codes()['COPYUID'] ?? [];

        return new ImapTransfer(
            self::number($copy[2] ?? null),
            $reply->data('EXPUNGE') !== [] || $reply->data('VANISHED') !== [],
        );
    }

    /**
     * Quoted String, wenn möglich; sonst (8 Bit, CR/LF) Literal.
     *
     * @return string|array{0: string}
     */
    private static function astring(#[SensitiveParameter] string $value): string|array {
        if (preg_match('/^[\x01-\x09\x0b\x0c\x0e-\x7f]*$/', $value) === 1) {
            return '"' . addcslashes($value, '"\\') . '"';
        }

        return [$value];
    }

    /** @param list<int> $uids */
    private static function uidSet(array $uids): string {
        $uids = array_values(array_unique($uids));
        sort($uids);
        $ranges = [];
        $start = $end = null;
        foreach ($uids as $uid) {
            if ($end !== null && $uid === $end + 1) {
                $end = $uid;

                continue;
            }
            if ($start !== null) {
                $ranges[] = $start === $end ? (string) $start : $start . ':' . $end;
            }
            $start = $end = $uid;
        }
        if ($start !== null) {
            $ranges[] = $start === $end ? (string) $start : $start . ':' . $end;
        }

        return implode(',', $ranges);
    }

    private static function number(mixed $token): ?int {
        return is_string($token) && $token !== '' && ctype_digit($token) && strlen($token) <= 19 ? (int) $token : null;
    }

    private static function internalDate(mixed $token): ?CarbonImmutable {
        if (! is_string($token) || trim($token) === '') {
            return null;
        }
        try {
            return CarbonImmutable::parse(trim($token))->utc();
        } catch (Throwable) {
            return null;
        }
    }
}
