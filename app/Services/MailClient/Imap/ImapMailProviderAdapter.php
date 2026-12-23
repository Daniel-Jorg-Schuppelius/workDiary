<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ImapMailProviderAdapter.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Imap;

use App\Enums\MailClient\MailFolderRole;
use App\Models\MailClient\{MailAccount, MailAttachment, MailFolder, MailMessage};
use App\Services\Mail\Security\MailHostRejectedException;
use App\Services\MailClient\Contracts\MailProviderAdapter;
use App\Services\MailClient\Dto\{ConnectionTestResult, FolderChanges, MailCapabilities, MoveResult, OutgoingMail, RemoteAttachment, RemoteMessageBody, SendResult, SyncWindow};
use App\Services\MailClient\Exceptions\{MailCapabilityMissingException, MailContentTooLargeException, MailMessageNotFoundException, MailProviderUnavailableException};
use App\Services\MailClient\Imap\Contracts\{ImapConnector, ImapSession};
use App\Services\MailClient\Imap\Dto\{ImapCapabilities, ImapMailboxStatus};
use App\Services\MailClient\Imap\Exceptions\ImapFailure;
use App\Services\MailClient\Smtp\SmtpMailSender;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{Cache, Log};
use Throwable;

/**
 * Mailanbieter IMAP/SMTP (Feature 209, MVP-2037), Speicherwert `imap`.
 * Lesen, Merker und Verschieben über eine {@see ImapSession} je Konto, die
 * dieses Objekt für seine Lebensdauer (ein Abgleichslauf bzw. eine Aktion)
 * offen hält; Versand über {@see SmtpMailSender}.
 *
 * Fähigkeiten: Der Kern kennt sie aus `testConnection()` (Ergebnis trägt
 * {@see MailCapabilities}) und aus {@see capabilities()}, das die CAPABILITY
 * der letzten Sitzung des Kontos aus dem Cache liest — jeder Abgleich
 * schreibt sie neu. Unbekannt heißt: Verschieben nicht anbieten.
 * `filesSentCopy` ist immer false, die Gesendet-Kopie legt der Kern über
 * {@see fileSentCopy()} ab.
 */
final class ImapMailProviderAdapter implements MailProviderAdapter {
    public const string KEY = 'imap';

    private const string CAPABILITY_CACHE = 'mailclient:imap-capabilities:1:';
    private const int CAPABILITY_TTL_DAYS = 7;
    /** Obergrenze für Text und HTML einer Nachricht beim Lesen. */
    private const int BODY_MAX_BYTES = 10 * 1024 * 1024;
    /** Mehr Treffer einer Message-ID prüft die Dublettensuche nicht. */
    private const int DUPLICATE_CANDIDATES = 5;
    private const string SECTION_PATTERN = '/^\d+(?:\.\d+)*$/';
    /** Zeichen, die eine Message-ID für `UID SEARCH HEADER` unbrauchbar machen (wie {@see \App\Services\Mail\ImapMailboxGateway}). */
    private const string MESSAGE_ID_FORBIDDEN = '/[\s"\\\\(){}<>\x00-\x1f\x7f]/';

    /** @var array<int, ImapSession> Konto-ID → offene Sitzung */
    private array $sessions = [];

    public function __construct(
        private readonly ImapConnector $connector,
        private readonly ImapFolderMapper $folders,
        private readonly ImapFolderSync $sync,
        private readonly ImapMessageReader $reader,
        private readonly SmtpMailSender $smtp,
    ) {}

    public function __destruct() {
        foreach ($this->sessions as $session) {
            $session->close();
        }
    }

    public function key(): string {
        return self::KEY;
    }

    public function label(): string {
        return __('mailclient_sync.provider_imap');
    }

    public function capabilities(MailAccount $account): MailCapabilities {
        $names = Cache::get(self::CAPABILITY_CACHE . $account->getKey());
        $known = is_array($names) ? new ImapCapabilities(array_values($names)) : null;

        return new MailCapabilities(canMoveSafely: $known?->canMoveSafely() ?? false, filesSentCopy: false);
    }

    public function testConnection(MailAccount $account): ConnectionTestResult {
        try {
            $session = $this->connector->open($account);
        } catch (MailHostRejectedException) {
            return new ConnectionTestResult(false, 'host_rejected');
        } catch (ImapFailure $e) {
            return new ConnectionTestResult(false, self::testCode($e));
        } catch (Throwable $e) {
            Log::warning('IMAP-Verbindungstest gescheitert', ['exception' => $e::class]);

            return new ConnectionTestResult(false, 'unavailable');
        }
        try {
            $session->listMailboxes();
            $capabilities = $session->capabilities();
        } catch (ImapFailure $e) {
            return new ConnectionTestResult(false, self::testCode($e));
        } finally {
            $session->close();
        }
        $this->remember($account, $capabilities);
        $result = new MailCapabilities(canMoveSafely: $capabilities->canMoveSafely(), filesSentCopy: false);
        $smtp = $this->smtp->check($account);

        return new ConnectionTestResult($smtp === null, $smtp, $result);
    }

    public function listFolders(MailAccount $account): array {
        return $this->call($account, fn (ImapSession $session): array => $this->folders->map($session->listMailboxes()));
    }

    public function syncFolder(MailAccount $account, MailFolder $folder, SyncWindow $window): FolderChanges {
        return $this->call($account, fn (ImapSession $session): FolderChanges => $this->sync->page($session, $account, $folder, $window));
    }

    public function fetchBody(MailAccount $account, MailMessage $message): RemoteMessageBody {
        [$folder, $uid] = $this->locate($account, $message);

        return $this->call($account, function (ImapSession $session) use ($folder, $uid): RemoteMessageBody {
            $this->open($session, $folder, true);
            $structure = ($session->fetchSummaries([$uid])[0] ?? throw new MailMessageNotFoundException('IMAP message not found.'))->structure
                ?? throw new MailProviderUnavailableException('IMAP server sent no BODYSTRUCTURE.');
            $layout = $structure->layout();
            $parts = [...$layout['text'], ...$layout['html']];
            if (array_sum(array_map(static fn ($part): int => (int) $part->size, $parts)) > self::BODY_MAX_BYTES) {
                throw new MailContentTooLargeException('IMAP message body too large.');
            }
            $sections = array_map(static fn ($part): string => $part->contentSection(), $parts);
            $contents = $sections === [] ? [] : $session->fetchSections($uid, $sections, self::BODY_MAX_BYTES);
            if ($sections !== [] && $contents === []) {
                throw new MailMessageNotFoundException('IMAP message not found.');
            }

            return $this->reader->body($structure, $contents, self::BODY_MAX_BYTES);
        });
    }

    public function fetchAttachment(MailAccount $account, MailMessage $message, MailAttachment $attachment, int $maxBytes): RemoteAttachment {
        [$folder, $uid] = $this->locate($account, $message);
        $section = (string) $attachment->remote_id;
        if (preg_match(self::SECTION_PATTERN, $section) !== 1) {
            throw new MailMessageNotFoundException('IMAP attachment section unknown.');
        }

        return $this->call($account, function (ImapSession $session) use ($folder, $uid, $section, $attachment, $maxBytes): RemoteAttachment {
            $this->open($session, $folder, true);
            $part = ($session->fetchSummaries([$uid])[0] ?? throw new MailMessageNotFoundException('IMAP message not found.'))->structure?->find($section)
                ?? throw new MailMessageNotFoundException('IMAP attachment not found.');
            $estimate = $part->decodedSize();
            if ($estimate !== null && $estimate > $maxBytes) {
                throw new MailContentTooLargeException('IMAP attachment too large.');
            }
            // Transferkodierung bläht auf: Base64 um ein Drittel, Quoted-Printable bis zum Dreifachen.
            $transfer = match ($part->encoding) {
                'base64' => intdiv($maxBytes * 4, 3),
                'quoted-printable' => $maxBytes * 3,
                default => $maxBytes,
            } + 65536;
            $raw = $session->fetchSections($uid, [$part->contentSection()], $transfer)[strtoupper($part->contentSection())]
                ?? throw new MailMessageNotFoundException('IMAP attachment not found.');
            $content = $this->reader->attachmentContent($part, $raw, $maxBytes);
            if (strlen($content) > $maxBytes) {
                throw new MailContentTooLargeException('IMAP attachment too large.');
            }

            return new RemoteAttachment(
                (string) $attachment->filename,
                $section,
                $attachment->mime ?? $part->mimeType(),
                strlen($content),
                $attachment->content_id ?? $part->contentId,
                (bool) $attachment->is_inline,
                $content,
            );
        });
    }

    public function setFlags(MailAccount $account, MailMessage $message, ?bool $read, ?bool $flagged): void {
        $wanted = array_filter(['\\Seen' => $read, '\\Flagged' => $flagged], static fn (?bool $value): bool => $value !== null);
        if ($wanted === []) {
            return;
        }
        [$folder, $uid] = $this->locate($account, $message);

        $this->call($account, function (ImapSession $session) use ($folder, $uid, $wanted): void {
            $status = $this->open($session, $folder, false);
            foreach (array_keys($wanted) as $flag) {
                if (! $status->storesFlag($flag)) {
                    throw new MailCapabilityMissingException('flags');
                }
            }
            if ($session->fetchFlags($uid, $uid) === []) {
                throw new MailMessageNotFoundException('IMAP message not found.');
            }
            $add = array_keys(array_filter($wanted));
            $remove = array_keys(array_filter($wanted, static fn (bool $value): bool => ! $value));
            if ($add !== []) {
                $session->storeFlags($uid, $add, true);
            }
            if ($remove !== []) {
                $session->storeFlags($uid, $remove, false);
            }
            $check = $session->fetchFlags($uid, $uid)[0] ?? throw new MailMessageNotFoundException('IMAP message not found.');
            foreach ($wanted as $flag => $value) {
                if ($check->hasFlag($flag) !== $value) {
                    throw new MailCapabilityMissingException('flags');
                }
            }
        });
    }

    /**
     * MOVE (RFC 6851), sonst COPY mit COPYUID, `\Deleted` nur an der
     * Quell-UID und `UID EXPUNGE` dieser UID (RFC 4315). Ohne beides oder ohne
     * COPYUID bleibt die Quelle unberührt. Nie ein EXPUNGE ohne UID, nie
     * endgültig löschen. Nennt der Server die Ziel-UID nach MOVE nicht, wird
     * sie über die Message-ID im Ziel gesucht; bleibt sie unbekannt, ist
     * `remoteId` null und der nächste Abgleich des Ziels liefert sie.
     */
    public function move(MailAccount $account, MailMessage $message, MailFolder $target): MoveResult {
        [$folder, $uid] = $this->locate($account, $message);
        if ((int) $target->mail_account_id !== (int) $account->getKey() || (int) $target->getKey() === (int) $folder->getKey()) {
            throw new MailMessageNotFoundException('IMAP target folder not in this account.');
        }
        $targetName = (string) $target->remote_id;

        return $this->call($account, function (ImapSession $session) use ($folder, $uid, $targetName, $message): MoveResult {
            $capabilities = $session->capabilities();
            if (! $capabilities->canMoveSafely()) {
                throw new MailCapabilityMissingException('move');
            }
            $this->open($session, $folder, false);
            if ($session->fetchFlags($uid, $uid) === []) {
                throw new MailMessageNotFoundException('IMAP message not found.');
            }

            if ($capabilities->has(ImapCapabilities::MOVE)) {
                $transfer = $session->moveUid($uid, $targetName);
                if ($transfer->targetUid !== null) {
                    return new MoveResult((string) $transfer->targetUid);
                }
                $found = $this->findByMessageId($session, $targetName, (string) $message->internet_message_id);

                return new MoveResult($found !== null ? (string) $found : null);
            }

            $transfer = $session->copyUid($uid, $targetName);
            if ($transfer->targetUid === null) {
                throw new MailCapabilityMissingException('copyuid');
            }
            $session->storeFlags($uid, ['\\Deleted'], true);
            try {
                $session->expungeUid($uid);
            } catch (ImapFailure $e) {
                if (! $e->breaksSession()) {
                    $session->storeFlags($uid, ['\\Deleted'], false);
                }

                throw $e;
            }

            return new MoveResult((string) $transfer->targetUid);
        });
    }

    public function send(MailAccount $account, OutgoingMail $mail): SendResult {
        return $this->smtp->send($account, $mail);
    }

    /**
     * APPEND mit `\Seen` in den Ordner der Rolle „Gesendet“; nie einen Ordner
     * anlegen. Liegt die Message-ID dort schon (frühere Ablage, Kopie des
     * SMTP-Dienstes), passiert nichts — so erzeugt eine Wiederholung keine Dublette.
     */
    public function fileSentCopy(MailAccount $account, OutgoingMail $mail, string $mime): void {
        $sent = MailFolder::query()->withoutGlobalScopes()
            ->where('mail_account_id', $account->getKey())
            ->where('role', MailFolderRole::Sent->value)
            ->where('is_selectable', true)
            ->orderBy('id')
            ->first() ?? throw new MailCapabilityMissingException('sent_folder');
        $mime = (string) preg_replace('/\r\n|\r|\n/', "\r\n", $mime);
        $messageId = trim($mail->messageId, " \t<>");
        $date = $this->reader->mimeDate($mime);

        $this->call($account, function (ImapSession $session) use ($sent, $mime, $messageId, $date): void {
            $mailbox = (string) $sent->remote_id;
            if ($session->select($mailbox, true) === null) {
                throw new MailCapabilityMissingException('sent_folder');
            }
            if ($this->findByMessageId($session, $mailbox, $messageId, false) !== null) {
                return;
            }
            try {
                $session->append($mailbox, $mime, ['\\Seen'], $date);
            } catch (ImapFailure $e) {
                if ($e->responseCode === 'TRYCREATE') {
                    throw new MailCapabilityMissingException('sent_folder');
                }

                throw $e;
            }
        });
    }

    /**
     * Führt einen Schritt mit der Sitzung des Kontos aus und übersetzt Fehler in
     * den Vertrag; eine Sitzung mit unklarem Datenstrom wird verworfen.
     *
     * @template T
     * @param callable(ImapSession): T $step
     * @return T
     */
    private function call(MailAccount $account, callable $step): mixed {
        $id = (int) $account->getKey();
        try {
            if (! isset($this->sessions[$id])) {
                $session = $this->connector->open($account);
                $this->remember($account, $session->capabilities());
                $this->sessions[$id] = $session;
            }

            return $step($this->sessions[$id]);
        } catch (ImapFailure $e) {
            if ($e->breaksSession() && isset($this->sessions[$id])) {
                $this->sessions[$id]->close();
                unset($this->sessions[$id]);
            }

            throw $e->toProviderException();
        } catch (MailHostRejectedException) {
            throw new MailProviderUnavailableException('IMAP host rejected.');
        }
    }

    /**
     * Ordner und UID einer Nachricht dieses Kontos.
     *
     * @return array{0: MailFolder, 1: int}
     */
    private function locate(MailAccount $account, MailMessage $message): array {
        $uid = (string) $message->remote_id;
        $folder = MailFolder::query()->withoutGlobalScopes()->whereKey($message->mail_folder_id)->first();
        if ($folder === null || (int) $folder->mail_account_id !== (int) $account->getKey() || ! ctype_digit($uid) || (int) $uid < 1) {
            throw new MailMessageNotFoundException('IMAP message not found.');
        }

        return [$folder, (int) $uid];
    }

    /** Ordner wählen und UIDVALIDITY gegen den Zwischenspeicher prüfen: sonst zeigte die UID auf eine andere Nachricht. */
    private function open(ImapSession $session, MailFolder $folder, bool $readOnly): ImapMailboxStatus {
        $status = $session->select((string) $folder->remote_id, $readOnly) ?? throw new MailMessageNotFoundException('IMAP folder not selectable.');
        if ($folder->uid_validity !== null && $status->uidValidity !== (int) $folder->uid_validity) {
            throw new MailMessageNotFoundException('IMAP UIDVALIDITY changed.');
        }

        return $status;
    }

    /**
     * UID einer Nachricht mit genau dieser Message-ID im Ordner; die Suche ist
     * eine Teilzeichenfolge (RFC 3501 6.4.4), daher wird der Kopf verglichen.
     */
    private function findByMessageId(ImapSession $session, string $mailbox, string $messageId, bool $select = true): ?int {
        $messageId = trim($messageId, " \t<>");
        if ($messageId === '' || preg_match(self::MESSAGE_ID_FORBIDDEN, $messageId) === 1) {
            return null;
        }
        if ($select && $session->select($mailbox, true) === null) {
            return null;
        }
        $candidates = array_slice(array_reverse($session->searchMessageId('<' . $messageId . '>')), 0, self::DUPLICATE_CANDIDATES);
        foreach ($session->fetchSummaries($candidates) as $summary) {
            if (strcasecmp((string) $this->reader->messageId((string) $summary->headers), $messageId) === 0) {
                return $summary->uid;
            }
        }

        return null;
    }

    private function remember(MailAccount $account, ImapCapabilities $capabilities): void {
        Cache::put(self::CAPABILITY_CACHE . $account->getKey(), $capabilities->names, CarbonImmutable::now()->addDays(self::CAPABILITY_TTL_DAYS));
    }

    /** Codes wie im Kontodialog (`mailclient_accounts.test_error.*`). */
    private static function testCode(ImapFailure $e): string {
        return match ($e->reason) {
            ImapFailure::TLS => 'certificate',
            ImapFailure::TIMEOUT => 'timeout',
            default => $e->toProviderException()->errorCode(),
        };
    }
}
