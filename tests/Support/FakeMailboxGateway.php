<?php
/*
 * Created on   : Sun Jul 05 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : FakeMailboxGateway.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Support;

use App\Exceptions\MailboxFolderMissingException;
use App\Models\Mail\EmailConnection;
use App\Services\Mail\Contracts\RelocatesMailboxMessages;
use App\Services\Mail\Dto\MailboxLocation;
use App\Services\Mail\{MailboxCursor, MailboxGateway, ParsedMessage};
use Generator;

/**
 * Test-Double für {@see MailboxGateway} (Feature 056): liefert voreingestellte
 * Nachrichten nach Stand wie ein IMAP-Postfach (UID > `lastUid`, höchstens
 * `$limit`) und protokolliert `markProcessed` — kein Server. Weitere Ordner
 * (Gesendet, MVP-2109) über `$folderMessages`, Verschieben (MVP-2110) über
 * `$relocations`.
 */
class FakeMailboxGateway implements MailboxGateway, RelocatesMailboxMessages {
    /** @var list<int> */
    public array $processedUids = [];

    /** @var list<MailboxCursor> */
    public array $cursors = [];

    /** Simuliert einen fehlenden Verarbeitet-Ordner. */
    public ?string $missingProcessedFolder = null;

    /** @var list<string> */
    public array $folderList = ['INBOX'];

    /** @var array<string, list<ParsedMessage>> Nachrichten weiterer Ordner, etwa des Gesendet-Ordners */
    public array $folderMessages = [];

    /** @var list<array{from: MailboxLocation, folder: string}> */
    public array $relocations = [];

    /** Simuliert einen Server, der das Verschieben ablehnt. */
    public bool $refusesRelocation = false;

    /** @param list<ParsedMessage> $messages */
    public function __construct(private array $messages = []) {}

    public function fetch(EmailConnection $connection, MailboxCursor $cursor, int $limit): Generator {
        $this->cursors[] = $cursor;
        $source = $cursor->folder !== null && isset($this->folderMessages[$cursor->folder]) ? $this->folderMessages[$cursor->folder] : $this->messages;
        $pending = array_values(array_filter($source, static fn (ParsedMessage $m): bool => $cursor->lastUid === null || $m->uid > $cursor->lastUid));
        usort($pending, static fn (ParsedMessage $a, ParsedMessage $b): int => $a->uid <=> $b->uid);

        foreach (array_slice($pending, 0, $limit) as $message) {
            $cursor = $cursor->with(['lastUid' => $message->uid]);

            yield $message->withCursorAfter($cursor);
        }

        return count($pending) <= $limit ? $cursor->with(['catchingUp' => false]) : $cursor;
    }

    public function markProcessed(EmailConnection $connection, ParsedMessage $message): void {
        if ($this->missingProcessedFolder !== null) {
            throw new MailboxFolderMissingException($this->missingProcessedFolder);
        }
        $this->processedUids[] = $message->uid;
    }

    public function folders(EmailConnection $connection): array {
        return $this->folderList;
    }

    public function relocate(EmailConnection $connection, MailboxLocation $from, string $folder): ?MailboxLocation {
        $this->relocations[] = ['from' => $from, 'folder' => $folder];

        return $this->refusesRelocation ? null : new MailboxLocation($folder, $from->messageId, $from->uid, $from->externalId !== null ? 'moved-' . $from->externalId : null);
    }

    public function find(EmailConnection $connection, string $messageId): ?ParsedMessage {
        $bare = trim($messageId, "<> \t");
        foreach ($this->messages as $message) {
            if (trim($message->messageId, "<> \t") === $bare) {
                return $message;
            }
        }

        return null;
    }
}
