<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : InvitationTestMailProvider.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Invitations;

use App\Enums\MailClient\MailSendOutcome;
use App\Models\MailClient\{MailAccount, MailAttachment, MailFolder, MailMessage};
use App\Modules\ModuleRegistry;
use App\Services\MailClient\Contracts\MailProviderAdapter;
use App\Services\MailClient\Dto\{ConnectionTestResult, FolderChanges, MailCapabilities, MoveResult, OutgoingMail, RemoteAttachment, RemoteMessageBody, SendResult, SyncWindow};

/**
 * Anbieter der Einladungstests (Schlüssel `fake-invite`): Kalenderteile je
 * Nachricht (`remote_id`) als Anhang wie bei IMAP, jede Übergabe mitgeschrieben.
 */
final class InvitationTestMailProvider implements MailProviderAdapter {
    public const string KEY = 'fake-invite';

    /** @var array<int|string, string> Kalenderteil je `remote_id` */
    public array $calendars = [];

    /** @var list<OutgoingMail> */
    public array $sent = [];

    public int $attachmentFetches = 0;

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
        return 'Einladungs-Testanbieter';
    }

    public function capabilities(MailAccount $account): MailCapabilities {
        return new MailCapabilities(canMoveSafely: true);
    }

    public function testConnection(MailAccount $account): ConnectionTestResult {
        return new ConnectionTestResult(true, capabilities: $this->capabilities($account));
    }

    public function listFolders(MailAccount $account): array {
        return [];
    }

    public function syncFolder(MailAccount $account, MailFolder $folder, SyncWindow $window): FolderChanges {
        return new FolderChanges(checkpoint: $window->checkpoint, isComplete: true);
    }

    public function fetchBody(MailAccount $account, MailMessage $message): RemoteMessageBody {
        $calendar = $this->calendars[(string) $message->remote_id] ?? null;
        $attachments = $calendar !== null ? [new RemoteAttachment('invite.ics', 'cal', 'text/calendar', strlen($calendar))] : [];

        return new RemoteMessageBody('Einladung', null, $attachments);
    }

    public function fetchAttachment(MailAccount $account, MailMessage $message, MailAttachment $attachment, int $maxBytes): RemoteAttachment {
        $this->attachmentFetches++;
        $content = $this->calendars[(string) $message->remote_id] ?? '';

        return new RemoteAttachment((string) $attachment->filename, $attachment->remote_id, $attachment->mime, strlen($content), content: $content);
    }

    public function setFlags(MailAccount $account, MailMessage $message, ?bool $read, ?bool $flagged): void {}

    public function move(MailAccount $account, MailMessage $message, MailFolder $target): MoveResult {
        return new MoveResult('moved-' . $message->remote_id, $message->stable_key);
    }

    public function send(MailAccount $account, OutgoingMail $mail): SendResult {
        $this->sent[] = $mail;

        return new SendResult(MailSendOutcome::Accepted, '<' . $mail->messageId . '>', sentMime: "Message-ID: <{$mail->messageId}>\r\n\r\n");
    }

    public function fileSentCopy(MailAccount $account, OutgoingMail $mail, string $mime): void {}
}
