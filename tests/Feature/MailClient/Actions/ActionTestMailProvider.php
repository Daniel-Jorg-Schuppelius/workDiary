<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ActionTestMailProvider.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Actions;

use App\Enums\MailClient\MailSendOutcome;
use App\Models\MailClient\{MailAccount, MailAttachment, MailFolder, MailMessage};
use App\Modules\ModuleRegistry;
use App\Services\MailClient\Contracts\MailProviderAdapter;
use App\Services\MailClient\Dto\{ConnectionTestResult, FolderChanges, MailCapabilities, MoveResult, OutgoingMail, RemoteAttachment, RemoteFolder, RemoteMessageBody, SendResult, SyncWindow};
use Closure;
use LogicException;
use Throwable;

/**
 * Anbieter für die Aktionstests (Schlüssel `fake-actions`): Merker- und
 * Verschiebeaufrufe werden mitgeschrieben, Fehler und das Ergebnis des
 * Verschiebens vorgegeben, Abgleichseiten je Ordner eingereiht.
 */
final class ActionTestMailProvider implements MailProviderAdapter {
    public const string KEY = 'fake-actions';

    public MailCapabilities $capabilities;

    /** @var list<RemoteFolder> */
    public array $folders = [];

    /** @var list<array{message: string, read: bool|null, flagged: bool|null}> */
    public array $flagCalls = [];

    /** @var list<array{message: string, target: string}> */
    public array $moveCalls = [];

    /** Aufrufe von `setFlags` und `move` samt gescheiterter. */
    public int $attempts = 0;

    public ?Throwable $flagError = null;

    public ?Throwable $moveError = null;

    public ?Throwable $listFoldersError = null;

    /** @var (Closure(MailMessage, MailFolder): MoveResult)|null */
    public ?Closure $moveResult = null;

    /** @var array<string, list<FolderChanges>> */
    private array $pages = [];

    public function __construct() {
        $this->capabilities = new MailCapabilities(canMoveSafely: true);
    }

    public static function register(): self {
        $provider = new self;
        app()->instance(self::class, $provider);
        app(ModuleRegistry::class)->contribute(MailProviderAdapter::class, self::class);

        return $provider;
    }

    public function queue(string $folderRemoteId, FolderChanges ...$pages): self {
        foreach ($pages as $page) {
            $this->pages[$folderRemoteId][] = $page;
        }

        return $this;
    }

    public function key(): string {
        return self::KEY;
    }

    public function label(): string {
        return 'Aktionstest';
    }

    public function capabilities(MailAccount $account): MailCapabilities {
        return $this->capabilities;
    }

    public function testConnection(MailAccount $account): ConnectionTestResult {
        return new ConnectionTestResult(true, capabilities: $this->capabilities);
    }

    public function listFolders(MailAccount $account): array {
        if ($this->listFoldersError !== null) {
            throw $this->listFoldersError;
        }

        return $this->folders;
    }

    public function syncFolder(MailAccount $account, MailFolder $folder, SyncWindow $window): FolderChanges {
        $key = (string) $folder->remote_id;
        $page = isset($this->pages[$key]) ? array_shift($this->pages[$key]) : null;

        return $page ?? new FolderChanges(checkpoint: $window->checkpoint ?? ['seen' => true], isComplete: true);
    }

    public function fetchBody(MailAccount $account, MailMessage $message): RemoteMessageBody {
        return new RemoteMessageBody('Text', null);
    }

    public function fetchAttachment(MailAccount $account, MailMessage $message, MailAttachment $attachment, int $maxBytes): RemoteAttachment {
        throw new LogicException('Aktionstests laden keine Anhänge.');
    }

    public function setFlags(MailAccount $account, MailMessage $message, ?bool $read, ?bool $flagged): void {
        $this->attempts++;
        if ($this->flagError !== null) {
            throw $this->flagError;
        }
        $this->flagCalls[] = ['message' => (string) $message->remote_id, 'read' => $read, 'flagged' => $flagged];
    }

    public function move(MailAccount $account, MailMessage $message, MailFolder $target): MoveResult {
        $this->attempts++;
        if ($this->moveError !== null) {
            throw $this->moveError;
        }
        $this->moveCalls[] = ['message' => (string) $message->remote_id, 'target' => (string) $target->remote_id];

        return $this->moveResult !== null ? ($this->moveResult)($message, $target) : new MoveResult($target->remote_id . '-' . $message->remote_id);
    }

    public function send(MailAccount $account, OutgoingMail $mail): SendResult {
        return new SendResult(MailSendOutcome::Rejected, errorCode: 'not_supported');
    }

    public function fileSentCopy(MailAccount $account, OutgoingMail $mail, string $mime): void {
        throw new LogicException('Aktionstests legen nichts ab.');
    }
}
