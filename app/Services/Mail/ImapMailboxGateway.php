<?php
/*
 * Created on   : Sun Jul 05 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ImapMailboxGateway.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Mail;

use App\Exceptions\MailboxFolderMissingException;
use App\Models\Communication\MailFiling;
use App\Models\Mail\EmailConnection;
use App\Services\Mail\Contracts\RelocatesMailboxMessages;
use App\Services\Mail\Dto\MailboxLocation;
use App\Services\Mail\Security\{MailHostGuard, MailServer};
use CommonToolkit\Helper\Data\{EmailHelper, StringHelper};
use Generator;
use Illuminate\Support\Carbon;
use Throwable;
use Webklex\PHPIMAP\{Address, Client, ClientManager, Folder, IMAP, Message};
use Webklex\PHPIMAP\Exceptions\{MessageHeaderFetchingException, MessageNotFoundException};

/**
 * IMAP-Transport über `webklex/php-imap` (Feature 056, MVP-117) — reine
 * PHP-Implementierung, kein `ext-imap` nötig. Abgerufen wird nach Stand
 * (MVP-1139): UIDVALIDITY plus höchste verarbeitete UID, im ersten Durchgang
 * ab `SINCE` des Startpunkts; der Lesestatus spielt keine Rolle. Verarbeitete
 * Nachrichten werden als gelesen gekennzeichnet bzw. verschoben (nie gelöscht).
 * Vor jedem Verbindungsaufbau prüft der {@see MailHostGuard} den Server.
 * Seit Phase 209 liest er auch den Gesendet-Ordner (Stand mit eigenem Ordner)
 * und verschiebt abgelegte Mails in den Ordner der zuständigen Person.
 */
class ImapMailboxGateway implements MailboxGateway, RelocatesMailboxMessages {
    /** @var array<int, Client> verbundene Clients je Postfach während eines Abrufs */
    private array $clients = [];

    /** @var array<int, list<Folder>> Ordnerliste je Client, einmal je Abruf geladen */
    private array $folderLists = [];

    private readonly MailHostGuard $hostGuard;

    /** Ohne Argument aus dem Container: ein Standardwert im Parameter verdeckte dort eine Test-Bindung des Resolvers. */
    public function __construct(?MailHostGuard $hostGuard = null) {
        $this->hostGuard = $hostGuard ?? app(MailHostGuard::class);
    }

    public function fetch(EmailConnection $connection, MailboxCursor $cursor, int $limit): Generator {
        $client = $this->connect($connection);
        $this->clients[(int) $connection->id] = $client;

        try {
            $path = $cursor->folder ?? (string) $connection->folder;
            $folder = $this->resolveFolder($client, $path) ?? throw new MailboxFolderMissingException($path);

            $uidValidity = (int) ($folder->examine()['uidvalidity'] ?? 0);
            if ($cursor->uidValidity !== null && $cursor->uidValidity !== $uidValidity) {
                $cursor = $cursor->restarted($connection);
            }
            $cursor = $cursor->with(['uidValidity' => $uidValidity]);

            $uids = $this->pendingUids($client, $folder, $cursor, $connection);
            foreach (array_slice($uids, 0, max(1, $limit)) as $uid) {
                try {
                    $message = $folder->query()->leaveUnread()->getMessageByUid($uid);
                } catch (MessageHeaderFetchingException|MessageNotFoundException) {
                    $message = null; // zwischen Suche und Abruf gelöscht
                }
                $cursor = $cursor->with(['lastUid' => $uid, 'resumeFrom' => null]);
                if ($message !== null) {
                    yield $this->parse($message)->withCursorAfter($cursor);
                }
            }

            return count($uids) <= $limit ? $cursor->with(['catchingUp' => false]) : $cursor;
        } finally {
            unset($this->clients[(int) $connection->id], $this->folderLists[spl_object_id($client)]);
            $this->disconnect($client);
        }
    }

    public function markProcessed(EmailConnection $connection, ParsedMessage $message): void {
        $client = $this->clients[(int) $connection->id] ?? null;
        $own = $client === null;

        try {
            $client ??= $this->connect($connection);
            $folder = $this->resolveFolder($client, (string) $connection->folder);
            if ($folder === null) {
                return;
            }
            $target = null;
            $processedFolder = trim((string) $connection->processed_folder);
            if ($processedFolder !== '') {
                $target = $this->resolveFolder($client, $processedFolder)
                    ?? throw new MailboxFolderMissingException($processedFolder);
            }

            $live = $folder->query()->leaveUnread()->getMessageByUid($message->uid);
            $live->setFlag('Seen');
            if ($target !== null) {
                $live->move($target->path, false, true);
            }
        } catch (MailboxFolderMissingException $e) {
            throw $e;
        } catch (Throwable) {
            // Best effort: der Stand verhindert ohnehin eine erneute Verarbeitung.
        } finally {
            if ($own && $client !== null) {
                unset($this->folderLists[spl_object_id($client)]);
                $this->disconnect($client);
            }
        }
    }

    public function find(EmailConnection $connection, string $messageId): ?ParsedMessage {
        $bare = self::searchableId($messageId);
        if ($bare === null) {
            return null;
        }
        $client = $this->connect($connection);

        try {
            // Phase 209 (MVP-2110): auch im Ordner der Person, in den die Ablage sie verschoben hat.
            $paths = array_values(array_unique(array_filter([(string) $connection->folder, trim((string) $connection->processed_folder), ...$this->filingFolders($connection, $bare)])));
            foreach ($paths as $path) {
                $folder = $this->resolveFolder($client, $path);
                $message = $folder === null ? null : $this->messageById($folder, $bare);
                if ($message !== null) {
                    return $this->parse($message);
                }
            }

            return null;
        } finally {
            unset($this->folderLists[spl_object_id($client)]);
            $this->disconnect($client);
        }
    }

    /**
     * Phase 209 (MVP-2110): Nachricht aus `$from` in den Ordner `$folder`
     * (mit `/`, fehlende Ordner werden angelegt), als gelesen markiert. Im
     * laufenden Abruf über dieselbe Verbindung.
     */
    public function relocate(EmailConnection $connection, MailboxLocation $from, string $folder): ?MailboxLocation {
        $bare = self::searchableId($from->messageId);
        $wanted = trim($folder, " /\t");
        if ($bare === null || $wanted === '') {
            return null;
        }
        $client = $this->clients[(int) $connection->id] ?? null;
        $own = $client === null;

        try {
            $client ??= $this->connect($connection);
            $source = $this->resolveFolder($client, $from->folder);
            $live = $source === null ? null : $this->locate($source, $from->uid, $bare);
            if ($source === null || $live === null) {
                return null;
            }
            $target = $this->resolveFolder($client, $wanted);
            if ($target === null) {
                $wanted = self::withoutDelimiter($wanted, $source->delimiter);
                $target = $this->resolveFolder($client, $wanted) ?? $this->createFolder($client, $wanted, $source->delimiter);
            }
            if ($target->path === $source->path) {
                return new MailboxLocation(self::displayPath($target), $from->messageId, (int) $live->getUid());
            }
            $live->setFlag('Seen');
            $moved = $live->move($target->path, false, true);

            return $moved instanceof Message ? new MailboxLocation(self::displayPath($target), $from->messageId, (int) $moved->getUid()) : null;
        } finally {
            if ($own && $client !== null) {
                unset($this->folderLists[spl_object_id($client)]);
                $this->disconnect($client);
            }
        }
    }

    public function folders(EmailConnection $connection): array {
        $client = $this->connect($connection);

        try {
            $paths = [];
            foreach ($client->getFolders(false, null, true) as $folder) {
                if ($folder instanceof Folder && ! $folder->no_select) {
                    $paths[] = self::displayPath($folder);
                }
            }
            sort($paths, SORT_NATURAL | SORT_FLAG_CASE);

            return array_values(array_unique($paths));
        } finally {
            $this->disconnect($client);
        }
    }

    /**
     * Die ID stammt aus dem Kopf einer fremden Mail und geht in die IMAP-Suche:
     * nur ein einzelnes Atom zulassen, sonst ließe sich die Suche umschreiben.
     */
    private static function searchableId(string $messageId): ?string {
        $bare = trim($messageId, "<> \t");

        return $bare === '' || strlen($bare) > 255 || preg_match('/[\s"\\\\(){}<>\x00-\x1f\x7f]/', $bare) === 1 ? null : $bare;
    }

    private function messageById(Folder $folder, string $bare): ?Message {
        // HEADER-Suche trifft die ID mit und ohne Klammern.
        $message = $folder->query()->leaveUnread()->whereMessageId($bare)->limit(1)->get()->first();

        // HEADER sucht nach Teilstrings: nur die Mail mit genau dieser ID gilt.
        return $message instanceof Message && strcasecmp(trim((string) $message->getMessageId(), "<> \t"), $bare) === 0 ? $message : null;
    }

    /** Über die UID, wenn sie noch dieselbe Mail trägt, sonst über die Message-ID. */
    private function locate(Folder $folder, ?int $uid, string $bare): ?Message {
        if ($uid !== null && $uid > 0) {
            try {
                $message = $folder->query()->leaveUnread()->getMessageByUid($uid);
                if (strcasecmp(trim((string) $message->getMessageId(), "<> \t"), $bare) === 0) {
                    return $message;
                }
            } catch (MessageHeaderFetchingException|MessageNotFoundException) {
                // verschoben oder gelöscht → Suche
            }
        }

        return $this->messageById($folder, $bare);
    }

    /** Ein Punkt im Namen („Dr. Beispiel“) legte auf Servern mit `.` als Trenner eine Ebene an. */
    private static function withoutDelimiter(string $path, string $delimiter): string {
        $segments = explode('/', $path);
        if ($delimiter !== '' && $delimiter !== '/') {
            $segments = array_map(static fn (string $segment): string => StringHelper::normalizeWhitespace(str_replace($delimiter, ' ', $segment), true), $segments);
        }

        return implode('/', array_filter(array_map('trim', $segments), static fn (string $segment): bool => $segment !== ''));
    }

    /** Ordner mit `/` anlegen, fehlende obere Ebenen zuerst; ohne EXPUNGE, das löschte vorgemerkte Mails anderer Programme. */
    private function createFolder(Client $client, string $path, string $delimiter): Folder {
        $delimiter = $delimiter !== '' ? $delimiter : '/';
        $segments = array_values(array_filter(array_map('trim', explode('/', $path)), static fn (string $segment): bool => $segment !== ''));
        $created = null;
        for ($depth = 1; $depth <= count($segments); $depth++) {
            $partial = implode('/', array_slice($segments, 0, $depth));
            $existing = $this->resolveFolder($client, $partial);
            if ($existing === null) {
                $client->createFolder(implode($delimiter, array_slice($segments, 0, $depth)), false);
                unset($this->folderLists[spl_object_id($client)]);
                $existing = $this->resolveFolder($client, $partial);
            }
            $created = $existing ?? throw new MailboxFolderMissingException($partial);
        }

        return $created ?? throw new MailboxFolderMissingException($path);
    }

    /**
     * Ordner, in die eine automatische Ablage (MVP-2110) diese Mail verschoben hat.
     *
     * @return list<string>
     */
    private function filingFolders(EmailConnection $connection, string $bare): array {
        if (! $connection->exists) {
            return [];
        }

        return array_values(MailFiling::query()->withoutGlobalScopes()
            ->where('organization_id', $connection->organization_id)
            ->where('email_connection_id', $connection->id)
            ->whereNotNull('remote_folder')
            ->whereHas('inboxItem', static fn ($query) => $query->withoutGlobalScopes()->whereIn('external_id', [$bare, '<' . $bare . '>']))
            ->pluck('remote_folder')
            ->map(static fn (mixed $folder): string => (string) $folder)
            ->all());
    }

    /**
     * UIDs nach dem Stand, aufsteigend. Rohsuche, weil die Bibliothek
     * Kriterienwerte in Anführungszeichen setzt und ein UID-Bereich so
     * ungültig wäre; `n:*` liefert laut IMAP immer die letzte Mail mit, auch
     * wenn ihre UID kleiner als n ist.
     *
     * @return list<int>
     */
    private function pendingUids(Client $client, Folder $folder, MailboxCursor $cursor, EmailConnection $connection): array {
        $criteria = [];
        if ($cursor->lastUid !== null) {
            $criteria[] = 'UID ' . ($cursor->lastUid + 1) . ':*';
        }
        $since = $cursor->since($connection);
        if ($since !== null) {
            $criteria[] = 'SINCE ' . $since->format('d-M-Y');
        }

        $client->openFolder($folder->path);
        $found = $client->getConnection()->search([$criteria !== [] ? implode(' ', $criteria) : 'ALL'], IMAP::ST_UID)->validatedData();

        $uids = array_values(array_filter(
            array_map('intval', (array) $found),
            static fn (int $uid): bool => $uid > 0 && ($cursor->lastUid === null || $uid > $cursor->lastUid),
        ));
        sort($uids);

        return $uids;
    }

    /**
     * Ordner per Pfad mit `/`, per Serverpfad (z. B. `INBOX.Rechnungen`) oder
     * per Blattname in beliebiger Tiefe (erster Treffer); `INBOX` ohne
     * Rücksicht auf die Schreibweise.
     */
    private function resolveFolder(Client $client, string $wanted): ?Folder {
        $wanted = trim($wanted, " /\t");
        if ($wanted === '') {
            $wanted = 'INBOX';
        }
        $folders = $this->folderLists[spl_object_id($client)] ??= array_values(array_filter(
            iterator_to_array($client->getFolders(false, null, true)),
            static fn (mixed $folder): bool => $folder instanceof Folder,
        ));

        $normalize = static fn (string $path): string => preg_replace('/^inbox(?=\/|$)/i', 'INBOX', $path) ?? $path;
        $target = $normalize($wanted);
        foreach ($folders as $folder) {
            if ($normalize(self::displayPath($folder)) === $target || $normalize($folder->full_name) === $target || $folder->path === $wanted) {
                return $folder;
            }
        }
        if (! str_contains($wanted, '/')) {
            foreach ($folders as $folder) {
                if ($folder->name === $wanted) {
                    return $folder;
                }
            }
        }

        return null;
    }

    private static function displayPath(Folder $folder): string {
        $delimiter = (string) $folder->delimiter;

        return $delimiter !== '' && $delimiter !== '/' ? str_replace($delimiter, '/', $folder->full_name) : $folder->full_name;
    }

    private function connect(EmailConnection $connection): Client {
        $address = $this->hostGuard->assertConnectable(new MailServer(
            (string) $connection->host,
            (int) $connection->port,
            (string) $connection->encryption,
            $connection->allowsPrivateNetwork(),
        ));

        // Kopfzeilen über den eigenen Decoder: Der webklex-Standard löst kodierte
        // Betreffzeilen und Namen ohne ext-imap nicht auf.
        $client = (new ClientManager(['decoding' => ImapHeaderDecoder::DECODING]))->make([
            'host' => $address->socketHost(),
            'port' => $address->port,
            // webklex verbindet bei `tls` sofort verschlüsselt; STARTTLS heißt dort `starttls`.
            'encryption' => match ((string) $connection->encryption) {
                MailServer::SSL => 'ssl',
                MailServer::TLS => 'starttls',
                default => false,
            },
            'validate_cert' => true,
            'ssl_options' => $address->sslOptions(),
            'username' => $connection->username,
            'password' => $connection->password,
            'protocol' => 'imap',
        ]);
        $client->connect();

        return $client;
    }

    private function disconnect(Client $client): void {
        try {
            $client->disconnect();
        } catch (Throwable) {
            // Verbindung ist ohnehin weg.
        }
    }

    private function parse(Message $message): ParsedMessage {
        [$email, $name] = $this->splitAddress((string) $message->getFrom());

        $body = $message->getTextBody();
        if (trim($body) === '') {
            $body = StringHelper::htmlToText($message->getHTMLBody());
        }

        $messageId = trim((string) $message->getMessageId());
        $uid = (int) $message->getUid();
        if ($messageId === '') {
            $messageId = 'uid-' . $uid . '@' . $message->getFolder()?->path;
        }

        // Threading + Loop-Schutz (Feature 065, P2) — Header defensiv lesen.
        $inReplyTo = trim((string) $message->getInReplyTo());
        $references = StringHelper::words((string) $message->getReferences());
        $autoSubmitted = false;
        try {
            $headers = $message->getHeader();
            $autoValue = strtolower(trim((string) $headers?->get('auto_submitted')));
            $suppress = trim((string) $headers?->get('x_auto_response_suppress'));
            $autoSubmitted = ($autoValue !== '' && $autoValue !== 'no') || $suppress !== '';
        } catch (Throwable) {
            // Header fehlen → keine Auto-Reply-Markierung.
        }

        // Echtheitsprüfung (Feature 214): roher Kopf in Reihenfolge, Reply-To und HTML für die Linkprüfung.
        $trustHeaders = new MailHeaders;
        $replyTo = [];
        try {
            $trustHeaders = MailHeaders::fromRaw((string) $message->getHeader()?->raw);
            foreach ($message->getReplyTo()->all() as $address) {
                $mail = EmailHelper::normalize($address instanceof Address ? $address->mail : (string) $address);
                if ($mail !== '') {
                    $replyTo[] = $mail;
                }
            }
        } catch (Throwable) {
            // Ohne lesbaren Kopf bleibt die Prüfung ohne Bewertung des Servers (gelb).
        }
        $html = $message->hasHTMLBody() ? $message->getHTMLBody() : '';
        [$to, $cc] = [$this->addresses($message, 'to'), $this->addresses($message, 'cc')];

        return new ParsedMessage(
            messageId: $messageId,
            uid: $uid,
            fromEmail: $email,
            fromName: $name,
            subject: (string) $message->getSubject(),
            body: $body,
            receivedAt: $this->parseDate((string) $message->getDate()),
            attachmentCount: $message->getAttachments()->count(),
            attachments: $this->extractAttachments($message, true),
            inReplyTo: $inReplyTo !== '' ? $inReplyTo : null,
            references: $references,
            isAutoSubmitted: $autoSubmitted,
            replyTo: array_values(array_unique($replyTo)),
            headers: $trustHeaders,
            htmlBody: $html !== '' ? $html : null,
            to: $to,
            cc: $cc,
        );
    }

    /** @return list<string> normalisierte Adressen aus To bzw. Cc */
    private function addresses(Message $message, string $field): array {
        $out = [];
        try {
            foreach ($message->get($field)->all() as $address) {
                $mail = EmailHelper::normalize($address instanceof Address ? $address->mail : (string) $address);
                if ($mail !== '') {
                    $out[] = $mail;
                }
            }
        } catch (Throwable) {
            // Ohne lesbaren Kopf keine Empfänger.
        }

        return array_values(array_unique($out));
    }

    /**
     * Anhänge als transport-neutrale {@see MailAttachment} (Rang 7); die
     * Whitelist-/Größenprüfung passiert erst im Intake. Eine angehängte Mail
     * (`message/rfc822`, „Als Anlage weiterleiten“) wird eine Ebene tief
     * ausgepackt (MVP-1142), sonst ginge die Rechnung darin verloren.
     *
     * @return list<MailAttachment>
     */
    private function extractAttachments(Message $message, bool $unpackMessages): array {
        $out = [];
        foreach ($message->getAttachments() as $attachment) {
            $content = (string) $attachment->getContent();
            if ($content === '') {
                continue;
            }
            $isMessage = $attachment->type === 'message' || strtolower((string) $attachment->content_type) === 'message/rfc822';
            if ($isMessage && $unpackMessages) {
                try {
                    array_push($out, ...$this->extractAttachments(Message::fromString($content), false));

                    continue;
                } catch (Throwable) {
                    // Nicht lesbar → als Datei behalten.
                }
            }
            $out[] = new MailAttachment(
                filename: (string) ($attachment->getName() ?: 'anhang'),
                mime: (string) ($attachment->getMimeType() ?: 'application/octet-stream'),
                content: $content,
                isInline: strtolower((string) $attachment->getDisposition()) === 'inline',
            );
        }

        return $out;
    }

    /** @return array{0: string, 1: string} [email, name] */
    private function splitAddress(string $raw): array {
        $raw = trim($raw);
        if (preg_match('/^(.*)<([^>]+)>\s*$/', $raw, $m) === 1) {
            return [EmailHelper::normalize($m[2]), trim($m[1], " \"'")];
        }

        return [strtolower($raw), ''];
    }

    private function parseDate(string $raw): Carbon {
        try {
            return Carbon::parse($raw);
        } catch (Throwable) {
            return Carbon::now();
        }
    }
}
