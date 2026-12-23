<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ScriptedSmtpImapProvider.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Acceptance;

use App\Models\MailClient\{MailAccount, MailAttachment, MailFolder, MailMessage};
use App\Services\MailClient\Contracts\MailProviderAdapter;
use App\Services\MailClient\Dto\{ConnectionTestResult, FolderChanges, MailCapabilities, MoveResult, OutgoingMail, RemoteAttachment, RemoteMessageBody, SendResult, SyncWindow};
use App\Services\MailClient\Imap\ImapMailProviderAdapter;
use App\Services\MailClient\Smtp\{OutgoingMimeBuilder, SmtpMailSender};
use ArrayObject;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Foundation\Application;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Tests\Unit\MailClient\Smtp\ScriptedSmtpStream;

/**
 * IMAP/SMTP ohne Netz für die Abnahme: Abgleich, Lesen, Merker und
 * Gesendet-Ablage laufen über den echten {@see ImapMailProviderAdapter} (gegen
 * die `FakeImapSession`), die Übergabe über den SMTP-Dialog von
 * {@see SmtpMailSender::deliver()} gegen einen {@see ScriptedSmtpStream}, der
 * jede Stufe annimmt. Der Transport des Kontos verbände über das Netz und hat
 * keine Naht für einen Strom; deshalb ersetzt die Bindung den Adapter unter
 * seinem Schlüssel `imap`, statt einen zweiten Anbieter anzumelden.
 */
final class ScriptedSmtpImapProvider implements MailProviderAdapter {
    /** @param  ArrayObject<int, string>  $dialogs */
    public function __construct(
        private readonly ImapMailProviderAdapter $imap,
        private readonly ArrayObject $dialogs,
    ) {}

    /** @return ArrayObject<int, string> SMTP-Dialoge, je Übergabe einer */
    public static function register(Application $app): ArrayObject {
        /** @var ArrayObject<int, string> $dialogs */
        $dialogs = new ArrayObject;
        $app->bind(ImapMailProviderAdapter::class, static function (Application $app) use ($dialogs): self {
            return new self($app->build(ImapMailProviderAdapter::class), $dialogs);
        });

        return $dialogs;
    }

    public function key(): string {
        return $this->imap->key();
    }

    public function label(): string {
        return $this->imap->label();
    }

    public function capabilities(MailAccount $account): MailCapabilities {
        return $this->imap->capabilities($account);
    }

    public function testConnection(MailAccount $account): ConnectionTestResult {
        return $this->imap->testConnection($account);
    }

    public function listFolders(MailAccount $account): array {
        return $this->imap->listFolders($account);
    }

    public function syncFolder(MailAccount $account, MailFolder $folder, SyncWindow $window): FolderChanges {
        return $this->imap->syncFolder($account, $folder, $window);
    }

    public function fetchBody(MailAccount $account, MailMessage $message): RemoteMessageBody {
        return $this->imap->fetchBody($account, $message);
    }

    public function fetchAttachment(MailAccount $account, MailMessage $message, MailAttachment $attachment, int $maxBytes): RemoteAttachment {
        return $this->imap->fetchAttachment($account, $message, $attachment, $maxBytes);
    }

    public function setFlags(MailAccount $account, MailMessage $message, ?bool $read, ?bool $flagged): void {
        $this->imap->setFlags($account, $message, $read, $flagged);
    }

    public function move(MailAccount $account, MailMessage $message, MailFolder $target): MoveResult {
        return $this->imap->move($account, $message, $target);
    }

    public function send(MailAccount $account, OutgoingMail $mail): SendResult {
        $recipients = [];
        foreach ([...$mail->to, ...$mail->cc, ...$mail->bcc] as $address) {
            $recipients[mb_strtolower($address->address)] = $address->address;
        }
        // Begrüßung, EHLO, AUTH PLAIN, MAIL FROM, je Empfänger RCPT TO, DATA, Punkt, QUIT.
        $stream = new ScriptedSmtpStream("220 smtp.example.test ESMTP\r\n250-smtp.example.test\r\n250 AUTH PLAIN\r\n235 ok\r\n250 sender\r\n"
            . str_repeat("250 rcpt\r\n", count($recipients)) . "354 go\r\n250 queued\r\n221 bye\r\n");
        $transport = new EsmtpTransport('smtp.example.test', (int) $account->smtp_port, true, null, null, $stream);
        $transport->setUsername((string) $account->username);
        $transport->setPassword((string) $account->password);

        $result = app(SmtpMailSender::class)->deliver(
            $transport,
            (string) $account->email_address,
            array_values($recipients),
            app(OutgoingMimeBuilder::class)->build($mail, CarbonImmutable::now()),
            trim($mail->messageId, " \t<>"),
        );
        $this->dialogs[] = $stream->written;

        return $result;
    }

    public function fileSentCopy(MailAccount $account, OutgoingMail $mail, string $mime): void {
        $this->imap->fileSentCopy($account, $mail, $mime);
    }
}
