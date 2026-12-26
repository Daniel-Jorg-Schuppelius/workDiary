<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ScriptedReadingMailProvider.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Reading;

use App\Enums\MailClient\MailSendOutcome;
use App\Models\MailClient\{MailAccount, MailAttachment, MailFolder, MailMessage};
use App\Modules\ModuleRegistry;
use App\Services\MailClient\Contracts\MailProviderAdapter;
use App\Services\MailClient\Dto\{ConnectionTestResult, FolderChanges, MailCapabilities, MoveResult, OutgoingMail, RemoteAttachment, RemoteMessageBody, SendResult, SyncWindow};
use App\Services\MailClient\Exceptions\{MailContentTooLargeException, MailMessageNotFoundException};
use Throwable;

/**
 * Anbieter für die Lesetests (Schlüssel `fake` wie die Konten der Factory):
 * Text bzw. Fehler beim Öffnen und Anhangsinhalte je Kennung sind vorgegeben,
 * alle Abrufe werden mitgeschrieben. Wie die echten Adapter achtet er die
 * Größengrenze von `fetchAttachment()`.
 */
final class ScriptedReadingMailProvider implements MailProviderAdapter {
    public RemoteMessageBody|Throwable $body;

    /** @var array<int|string, string|Throwable> Anbieter-Kennung des Anhangs (IMAP-Abschnitte werden zu int-Schlüsseln) → Inhalt oder Fehler */
    public array $contents = [];

    public int $bodyCalls = 0;

    /** @var list<array{remote_id: string, max: int}> */
    public array $attachmentCalls = [];

    /** @var list<array{read: bool|null, flagged: bool|null}> */
    public array $flagCalls = [];

    public ?Throwable $flagFailure = null;

    public function __construct() {
        $this->body = new RemoteMessageBody('Text', null);
    }

    public static function register(): self {
        $fake = new self;
        app()->instance(self::class, $fake);
        app(ModuleRegistry::class)->contribute(MailProviderAdapter::class, self::class);

        return $fake;
    }

    public function key(): string {
        return 'fake';
    }

    public function label(): string {
        return 'Testanbieter';
    }

    public function capabilities(MailAccount $account): MailCapabilities {
        return new MailCapabilities;
    }

    public function testConnection(MailAccount $account): ConnectionTestResult {
        return new ConnectionTestResult(true);
    }

    public function listFolders(MailAccount $account): array {
        return [];
    }

    public function syncFolder(MailAccount $account, MailFolder $folder, SyncWindow $window): FolderChanges {
        return new FolderChanges(checkpoint: $window->checkpoint, isComplete: true);
    }

    public function fetchBody(MailAccount $account, MailMessage $message): RemoteMessageBody {
        $this->bodyCalls++;
        if ($this->body instanceof Throwable) {
            throw $this->body;
        }

        return $this->body;
    }

    public function fetchAttachment(MailAccount $account, MailMessage $message, MailAttachment $attachment, int $maxBytes): RemoteAttachment {
        $this->attachmentCalls[] = ['remote_id' => (string) $attachment->remote_id, 'max' => $maxBytes];
        $content = $this->contents[(string) $attachment->remote_id] ?? throw new MailMessageNotFoundException('Anhang unbekannt.');
        if ($content instanceof Throwable) {
            throw $content;
        }
        if (strlen($content) > $maxBytes) {
            throw new MailContentTooLargeException('Anhang zu groß.');
        }

        return new RemoteAttachment((string) $attachment->filename, $attachment->remote_id, $attachment->mime, strlen($content), $attachment->content_id, (bool) $attachment->is_inline, $content);
    }

    public function setFlags(MailAccount $account, MailMessage $message, ?bool $read, ?bool $flagged): void {
        if ($this->flagFailure !== null) {
            throw $this->flagFailure;
        }
        $this->flagCalls[] = ['read' => $read, 'flagged' => $flagged];
    }

    public function move(MailAccount $account, MailMessage $message, MailFolder $target): MoveResult {
        return new MoveResult((string) $message->remote_id, $message->stable_key);
    }

    public function send(MailAccount $account, OutgoingMail $mail): SendResult {
        return new SendResult(MailSendOutcome::Accepted);
    }

    public function fileSentCopy(MailAccount $account, OutgoingMail $mail, string $mime): void {}
}
