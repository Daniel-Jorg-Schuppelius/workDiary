<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SendTestMailProvider.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Send;

use App\Enums\MailClient\MailSendOutcome;
use App\Models\MailClient\{MailAccount, MailAttachment, MailFolder, MailMessage};
use App\Modules\ModuleRegistry;
use App\Services\MailClient\Contracts\MailProviderAdapter;
use App\Services\MailClient\Dto\{ConnectionTestResult, FolderChanges, MailCapabilities, MoveResult, OutgoingMail, RemoteAttachment, RemoteMessageBody, SendResult, SyncWindow};
use Closure;
use Throwable;

/**
 * Anbieter für die Versandtests (Schlüssel `fake-send`): Ergebnisse der
 * Übergabe und der Ablage werden eingereiht, jede Übergabe und Ablage
 * mitgeschrieben. Ohne Vorgabe nimmt er an und liefert die gesendete Mail
 * zurück wie SMTP.
 */
final class SendTestMailProvider implements MailProviderAdapter {
    public const string KEY = 'fake-send';

    public MailCapabilities $capabilities;

    /** @var list<SendResult|Throwable|Closure(OutgoingMail): SendResult> */
    public array $sendResults = [];

    /** @var list<Throwable|null> */
    public array $fileResults = [];

    /** @var list<OutgoingMail> */
    public array $sent = [];

    /** @var list<array{message_id: string, mime: string}> */
    public array $filed = [];

    /** Abrufe von Anhängen der Ausgangsnachricht. */
    public int $attachmentFetches = 0;

    public function __construct() {
        $this->capabilities = new MailCapabilities(canMoveSafely: true);
    }

    public static function register(): self {
        $provider = new self;
        app()->instance(self::class, $provider);
        app(ModuleRegistry::class)->contribute(MailProviderAdapter::class, self::class);

        return $provider;
    }

    public function key(): string {
        return self::KEY;
    }

    public function label(): string {
        return 'Versand-Testanbieter';
    }

    public function capabilities(MailAccount $account): MailCapabilities {
        return $this->capabilities;
    }

    public function testConnection(MailAccount $account): ConnectionTestResult {
        return new ConnectionTestResult(true, capabilities: $this->capabilities);
    }

    public function listFolders(MailAccount $account): array {
        return [];
    }

    public function syncFolder(MailAccount $account, MailFolder $folder, SyncWindow $window): FolderChanges {
        return new FolderChanges(checkpoint: $window->checkpoint, isComplete: true);
    }

    public function fetchBody(MailAccount $account, MailMessage $message): RemoteMessageBody {
        return new RemoteMessageBody('Text', null);
    }

    public function fetchAttachment(MailAccount $account, MailMessage $message, MailAttachment $attachment, int $maxBytes): RemoteAttachment {
        $this->attachmentFetches++;

        return new RemoteAttachment((string) $attachment->filename, $attachment->remote_id, $attachment->mime, 8, content: 'original');
    }

    public function setFlags(MailAccount $account, MailMessage $message, ?bool $read, ?bool $flagged): void {}

    public function move(MailAccount $account, MailMessage $message, MailFolder $target): MoveResult {
        return new MoveResult('moved-' . $message->remote_id, $message->stable_key);
    }

    public function send(MailAccount $account, OutgoingMail $mail): SendResult {
        $this->sent[] = $mail;
        $next = array_shift($this->sendResults);
        if ($next instanceof Throwable) {
            throw $next;
        }
        if ($next instanceof Closure) {
            return $next($mail);
        }

        return $next ?? new SendResult(MailSendOutcome::Accepted, '<' . $mail->messageId . '>', sentMime: self::mime($mail));
    }

    public function fileSentCopy(MailAccount $account, OutgoingMail $mail, string $mime): void {
        $error = array_shift($this->fileResults);
        if ($error instanceof Throwable) {
            throw $error;
        }
        $this->filed[] = ['message_id' => $mail->messageId, 'mime' => $mime];
    }

    /** Stellvertreter der gesendeten Mail, wie ein SMTP-Versand sie zurückgibt. */
    public static function mime(OutgoingMail $mail): string {
        return "Message-ID: <{$mail->messageId}>\r\nSubject: {$mail->subject}\r\n\r\n{$mail->textBody}";
    }
}
