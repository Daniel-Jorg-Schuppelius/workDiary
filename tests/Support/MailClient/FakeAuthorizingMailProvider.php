<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : FakeAuthorizingMailProvider.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Support\MailClient;

use App\Models\MailClient\{MailAccount, MailAttachment, MailFolder, MailMessage};
use App\Modules\ModuleRegistry;
use App\Services\MailClient\Contracts\{MailProviderAdapter, MailProviderAuthorization};
use App\Services\MailClient\Dto\{ConnectionTestResult, FolderChanges, MailCapabilities, MoveResult, OutgoingMail, RemoteAttachment, RemoteMessageBody, SendResult, SyncWindow};

/**
 * Anbieter mit Anmeldung beim Anbieter (Schlüssel `fake-oauth`), wie Graph:
 * keine Serverfelder, Start der Anmeldung über {@see authorizationStartUrl()}.
 * Postfachzugriffe reicht er an einen {@see FakeMailProvider} weiter.
 */
final class FakeAuthorizingMailProvider implements MailProviderAdapter, MailProviderAuthorization {
    public const string KEY = 'fake-oauth';

    public ConnectionTestResult $connection;

    public readonly FakeMailProvider $mailbox;

    public function __construct() {
        $this->mailbox = new FakeMailProvider();
        $this->connection = new ConnectionTestResult(true, capabilities: $this->mailbox->capabilities);
    }

    /** Bindet eine Instanz und meldet sie am Erweiterungspunkt an. */
    public static function register(): self {
        $fake = new self;
        app()->instance(self::class, $fake);
        app(ModuleRegistry::class)->contribute(MailProviderAdapter::class, self::class);

        return $fake;
    }

    public static function startUrl(MailAccount $account): string {
        return url('/fake-oauth/start/' . $account->sqid);
    }

    public function authorizationStartUrl(MailAccount $account): string {
        return self::startUrl($account);
    }

    public function key(): string {
        return self::KEY;
    }

    public function label(): string {
        return 'Testanbieter mit Anmeldung';
    }

    public function capabilities(MailAccount $account): MailCapabilities {
        return $this->mailbox->capabilities($account);
    }

    public function testConnection(MailAccount $account): ConnectionTestResult {
        return $this->connection;
    }

    public function listFolders(MailAccount $account): array {
        return $this->mailbox->listFolders($account);
    }

    public function syncFolder(MailAccount $account, MailFolder $folder, SyncWindow $window): FolderChanges {
        return $this->mailbox->syncFolder($account, $folder, $window);
    }

    public function fetchBody(MailAccount $account, MailMessage $message): RemoteMessageBody {
        return $this->mailbox->fetchBody($account, $message);
    }

    public function fetchAttachment(MailAccount $account, MailMessage $message, MailAttachment $attachment, int $maxBytes): RemoteAttachment {
        return $this->mailbox->fetchAttachment($account, $message, $attachment, $maxBytes);
    }

    public function setFlags(MailAccount $account, MailMessage $message, ?bool $read, ?bool $flagged): void {
        $this->mailbox->setFlags($account, $message, $read, $flagged);
    }

    public function move(MailAccount $account, MailMessage $message, MailFolder $target): MoveResult {
        return $this->mailbox->move($account, $message, $target);
    }

    public function send(MailAccount $account, OutgoingMail $mail): SendResult {
        return $this->mailbox->send($account, $mail);
    }

    public function fileSentCopy(MailAccount $account, OutgoingMail $mail, string $mime): void {
        $this->mailbox->fileSentCopy($account, $mail, $mime);
    }
}
