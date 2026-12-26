<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : FakeMailProvider.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Support\MailClient;

use App\Enums\MailClient\MailSendOutcome;
use App\Models\MailClient\{MailAccount, MailAttachment, MailFolder, MailMessage};
use App\Modules\ModuleRegistry;
use App\Services\MailClient\Contracts\MailProviderAdapter;
use App\Services\MailClient\Dto\{ConnectionTestResult, FolderChanges, MailCapabilities, MoveResult, OutgoingMail, RemoteAttachment, RemoteFolder, RemoteMessageBody, SendResult, SyncWindow};
use Closure;
use Throwable;

/**
 * Mailanbieter für Tests (Schlüssel `fake`): Ordner, Seiten je Ordner und
 * Fehler werden vorgegeben, Aufrufe mitgeschrieben. Ohne vorgegebene Seite
 * meldet `syncFolder()` „keine Änderung, Runde fertig“ mit unverändertem Checkpoint.
 */
final class FakeMailProvider implements MailProviderAdapter {
    public const string KEY = 'fake';

    /** @var list<RemoteFolder> */
    public array $folders = [];

    public ?Throwable $listFoldersError = null;

    public MailCapabilities $capabilities;

    public ConnectionTestResult $connection;

    public SendResult $sendResult;

    public ?RemoteMessageBody $body = null;

    /** @var list<array{folder: string, window: SyncWindow}> */
    public array $syncCalls = [];

    /** @var list<array{message: string, read: bool|null, flagged: bool|null}> */
    public array $flagCalls = [];

    /** @var list<OutgoingMail> */
    public array $sent = [];

    /** @var list<string> */
    public array $filedCopies = [];

    /** Wird vor jeder Seite aufgerufen (z. B. um mitten im Abgleich eine Mitgliedschaft zu entziehen). */
    public ?Closure $beforePage = null;

    /** @var array<string, list<FolderChanges|Throwable>> Ordner-remoteId → ausstehende Seiten */
    private array $pages = [];

    public function __construct() {
        $this->capabilities = new MailCapabilities(canMoveSafely: true);
        $this->connection = new ConnectionTestResult(true, capabilities: $this->capabilities);
        $this->sendResult = new SendResult(MailSendOutcome::Accepted);
    }

    /** Bindet eine Instanz und meldet sie am Erweiterungspunkt an. */
    public static function register(): self {
        $fake = new self;
        app()->instance(self::class, $fake);
        app(ModuleRegistry::class)->contribute(MailProviderAdapter::class, self::class);

        return $fake;
    }

    public function withFolders(RemoteFolder ...$folders): self {
        $this->folders = array_values($folders);

        return $this;
    }

    public function queue(string $folderRemoteId, FolderChanges|Throwable ...$pages): self {
        foreach ($pages as $page) {
            $this->pages[$folderRemoteId][] = $page;
        }

        return $this;
    }

    public function key(): string {
        return self::KEY;
    }

    public function label(): string {
        return 'Testanbieter';
    }

    public function capabilities(MailAccount $account): MailCapabilities {
        return $this->capabilities;
    }

    public function testConnection(MailAccount $account): ConnectionTestResult {
        return $this->connection;
    }

    public function listFolders(MailAccount $account): array {
        if ($this->listFoldersError !== null) {
            throw $this->listFoldersError;
        }

        return $this->folders;
    }

    public function syncFolder(MailAccount $account, MailFolder $folder, SyncWindow $window): FolderChanges {
        $this->syncCalls[] = ['folder' => (string) $folder->remote_id, 'window' => $window];
        if ($this->beforePage !== null) {
            ($this->beforePage)($account, $folder, $window);
        }
        $this->pages[(string) $folder->remote_id] ??= [];
        $page = array_shift($this->pages[(string) $folder->remote_id]);
        if ($page instanceof Throwable) {
            throw $page;
        }

        return $page ?? new FolderChanges(checkpoint: $window->checkpoint, isComplete: true);
    }

    public function fetchBody(MailAccount $account, MailMessage $message): RemoteMessageBody {
        return $this->body ?? new RemoteMessageBody('Text', null);
    }

    public function fetchAttachment(MailAccount $account, MailMessage $message, MailAttachment $attachment, int $maxBytes): RemoteAttachment {
        return new RemoteAttachment((string) $attachment->filename, $attachment->remote_id, $attachment->mime, 4, content: 'test');
    }

    public function setFlags(MailAccount $account, MailMessage $message, ?bool $read, ?bool $flagged): void {
        $this->flagCalls[] = ['message' => (string) $message->remote_id, 'read' => $read, 'flagged' => $flagged];
    }

    public function move(MailAccount $account, MailMessage $message, MailFolder $target): MoveResult {
        return new MoveResult('moved-' . $message->remote_id, $message->stable_key);
    }

    public function send(MailAccount $account, OutgoingMail $mail): SendResult {
        $this->sent[] = $mail;

        return $this->sendResult;
    }

    public function fileSentCopy(MailAccount $account, OutgoingMail $mail, string $mime): void {
        $this->filedCopies[] = $mail->messageId;
    }
}
