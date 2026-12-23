<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MsgraphMailProviderAdapter.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\Msgraph\MailClient;

use APIToolkit\Exceptions\ApiException;
use App\Enums\MailClient\{MailAccountKind, MailFolderRole, MailSendOutcome};
use App\Models\MailClient\{MailAccount, MailAttachment, MailFolder, MailMessage};
use App\Plugins\Msgraph\Api\{MsgraphMailboxClient, MsgraphMailboxOAuth};
use App\Plugins\Msgraph\Exceptions\MsgraphMailRequestException;
use App\Plugins\Msgraph\MsgraphPlugin;
use App\Services\MailClient\Contracts\{MailProviderAdapter, MailProviderAuthorization};
use App\Services\MailClient\Dto\{ConnectionTestResult, FolderChanges, MailAddress, MailCapabilities, MoveResult, OutgoingMail, RemoteAttachment, RemoteFolder, RemoteMessageBody, RemoteMessageHeader, SendResult, SyncWindow};
use App\Services\MailClient\Exceptions\{MailAuthException, MailCapabilityMissingException, MailContentTooLargeException, MailMessageNotFoundException, MailProviderException, MailProviderUnavailableException, MailRateLimitedException};
use App\Services\MailClient\Organize\Contracts\MailCategorySync;
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\StringHelper;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Client\Response;
use Psr\Http\Client\ClientExceptionInterface;

/**
 * Mailclient-Anbieter Microsoft Graph (Feature 209, MVP-2036). Liest je Ordner
 * über die Nachrichten-Delta-Abfrage, sendet immer über Entwurf → Anhänge →
 * `send`: der Entwurf nennt Kennung und `internetMessageId` vor der Übergabe,
 * trägt `from` und eigene Message-ID und nimmt Anhänge jeder Größe (Upload-
 * Session ab 3 MB) — `sendMail` gibt nichts zurück. Graph legt die Kopie in
 * „Gesendet“ selbst ab.
 */
final class MsgraphMailProviderAdapter implements MailCategorySync, MailProviderAdapter, MailProviderAuthorization {
    /** Kopf, Merker, Kategorien und Gespräch — der Inhalt kommt erst beim Öffnen. */
    private const string MESSAGE_SELECT = 'id,internetMessageId,conversationId,subject,from,sender,toRecipients,ccRecipients,bccRecipients,replyTo,sentDateTime,receivedDateTime,bodyPreview,isRead,flag,categories,hasAttachments';

    /** Feste Ordnernamen → Rolle (Recherche, wellKnownName). */
    private const array ROLES = [
        'inbox' => MailFolderRole::Inbox,
        'sentitems' => MailFolderRole::Sent,
        'drafts' => MailFolderRole::Drafts,
        'archive' => MailFolderRole::Archive,
        'deleteditems' => MailFolderRole::Trash,
        'junkemail' => MailFolderRole::Junk,
    ];

    /** Ausgang und Synchronisationsprobleme samt Unterordnern sind keine Lesefächer. */
    private const array NOT_SELECTABLE = ['outbox', 'syncissues'];

    private const int MAX_FOLDER_DEPTH = 12;

    private const int MAX_FOLDERS = 1000;

    /** Graph-Grenze je Nachricht (Recherche Frage 5). */
    private const int MAX_RECIPIENTS = 500;

    private const int MAX_ATTACHMENT_BYTES = 150 * 1024 * 1024;

    /** Ab hier Upload-Session statt Anhang im Request (Recherche Frage 5). */
    private const int UPLOAD_SESSION_FROM_BYTES = 3 * 1024 * 1024;

    /** Content-ID eines eingebetteten Anhangs nur bis zu dieser Größe nachschlagen (der Einzelabruf lädt den Inhalt mit). */
    private const int INLINE_LOOKUP_MAX_BYTES = 4 * 1024 * 1024;

    public function key(): string {
        return MsgraphPlugin::ID;
    }

    public function label(): string {
        return (string) __('msgraph::mailclient.provider_label');
    }

    /**
     * Kategorien an der Nachricht genügt `Mail.ReadWrite` (MVP-2088); die
     * Stammliste mit Farben, Abwesenheit und Serverregeln brauchen
     * `MailboxSettings.Read(Write)`, den die Anmeldung (noch) nicht anfordert.
     */
    /** Abwesenheit und Serverregeln nur mit erteiltem `MailboxSettings.ReadWrite` am persönlichen Konto (MVP-2089). */
    public function capabilities(MailAccount $account): MailCapabilities {
        $settings = MsgraphMailboxOAuth::grantsMailboxSettings($account);

        return new MailCapabilities(canMoveSafely: true, filesSentCopy: true, supportsCategories: true, supportsAutoReply: $settings, supportsServerRules: $settings);
    }

    public function testConnection(MailAccount $account): ConnectionTestResult {
        if (StringHelper::trimToNull($account->oauth_access_token) === null && StringHelper::trimToNull($account->oauth_refresh_token) === null) {
            return new ConnectionTestResult(false, 'auth');
        }

        try {
            $denied = (new MsgraphMailboxClient($account))->probeInbox();

            return $denied === null
                ? new ConnectionTestResult(true, null, $this->capabilities($account))
                : new ConnectionTestResult(false, $denied);
        } catch (MailProviderException $e) {
            return new ConnectionTestResult(false, $e->errorCode());
        } catch (\Throwable) {
            return new ConnectionTestResult(false, 'unavailable');
        }
    }

    public function listFolders(MailAccount $account): array {
        $client = new MsgraphMailboxClient($account);
        $known = array_flip($client->wellKnownFolderIds([...array_keys(self::ROLES), ...self::NOT_SELECTABLE]));

        $folders = [];
        /** @var list<array{parent: string|null, path: string, depth: int, selectable: bool}> $queue */
        $queue = [['parent' => null, 'path' => '', 'depth' => 0, 'selectable' => true]];
        while ($queue !== [] && count($folders) < self::MAX_FOLDERS) {
            $level = array_shift($queue);
            $children = $client->childFolders($level['parent']);
            // Feste Reihenfolge, damit die Grenze immer dieselben Ordner abschneidet.
            usort($children, static fn (array $a, array $b): int => [$a['name'], $a['id']] <=> [$b['name'], $b['id']]);
            foreach ($children as $child) {
                if (count($folders) >= self::MAX_FOLDERS) {
                    break;
                }
                $wellKnown = $known[$child['id']] ?? null;
                $selectable = $level['selectable'] && ! in_array($wellKnown, self::NOT_SELECTABLE, true);
                $path = $level['path'] === '' ? $child['name'] : $level['path'] . '/' . $child['name'];
                $folders[] = new RemoteFolder(
                    remoteId: $child['id'],
                    name: $child['name'],
                    path: $path,
                    role: $wellKnown !== null ? (self::ROLES[$wellKnown] ?? MailFolderRole::Custom) : MailFolderRole::Custom,
                    parentRemoteId: $level['parent'],
                    isSelectable: $selectable,
                );
                if ($child['children'] > 0 && $level['depth'] + 1 < self::MAX_FOLDER_DEPTH) {
                    $queue[] = ['parent' => $child['id'], 'path' => $path, 'depth' => $level['depth'] + 1, 'selectable' => $selectable];
                }
            }
        }

        return $folders;
    }

    public function syncFolder(MailAccount $account, MailFolder $folder, SyncWindow $window): FolderChanges {
        $client = new MsgraphMailboxClient($account);
        $link = is_string($window->checkpoint['link'] ?? null) ? $window->checkpoint['link'] : null;
        $page = $client->messagesDelta((string) $folder->remote_id, $link, $link === null ? $window->since : null, self::MESSAGE_SELECT, $window->pageSize);
        if ($page === null) {
            return new FolderChanges(checkpointExpired: true);
        }

        $items = [];
        $removed = [];
        $partial = [];
        foreach ($page['value'] as $item) {
            $id = is_string($item['id'] ?? null) ? $item['id'] : '';
            if ($id === '') {
                continue;
            }
            if (array_key_exists('@removed', $item)) {
                // Gelöscht oder aus diesem Ordner verschoben (Recherche Frage 1).
                $removed[$id] = true;
                unset($items[$id]);

                continue;
            }
            unset($removed[$id]);
            $items[$id] = $item;
            // Merker-Änderungen kommen als Teilobjekt; der Kopf muss vollständig sein.
            if (! isset($item['receivedDateTime']) || ! array_key_exists('isRead', $item)) {
                $partial[] = $id;
            }
        }
        foreach ($client->messages($partial, self::MESSAGE_SELECT) as $id => $full) {
            if ($full === null) {
                unset($items[$id]);
                $removed[$id] = true;
            } else {
                $items[$id] = $full;
            }
        }

        $next = $page['next'] ?? $page['delta'];
        if ($next === null) {
            throw new MailProviderUnavailableException('Graph lieferte weder nextLink noch deltaLink.');
        }

        return new FolderChanges(
            upserts: array_values(array_map(fn (array $item): RemoteMessageHeader => $this->header($item), $items)),
            removedRemoteIds: array_map('strval', array_keys($removed)),
            checkpoint: ['link' => $next],
            isComplete: $page['next'] === null,
        );
    }

    public function fetchBody(MailAccount $account, MailMessage $message): RemoteMessageBody {
        $client = new MsgraphMailboxClient($account);
        $id = self::remoteId($message->remote_id);
        $body = $client->messageBody($id);
        $html = $body['type'] === 'html' ? $body['content'] : null;
        $text = $html === null ? $body['content'] : $client->messageBody($id, 'text')['content'];

        // `hasAttachments` zählt eingebettete Bilder nicht mit.
        if (! $message->has_attachments && ($html === null || ! str_contains(mb_strtolower($html), 'cid:'))) {
            return new RemoteMessageBody($text, $html);
        }

        $attachments = [];
        foreach ($client->attachments($id) as $item) {
            $type = ltrim(is_string($item['@odata.type'] ?? null) ? $item['@odata.type'] : '', '#');
            // Verweise auf Cloud-Dateien haben keinen Inhalt (`$value` antwortet 405).
            if ($type === 'microsoft.graph.referenceAttachment' || ! is_string($item['id'] ?? null)) {
                continue;
            }
            $isInline = ($item['isInline'] ?? false) === true;
            $size = is_int($item['size'] ?? null) ? $item['size'] : null;
            $contentId = null;
            if ($isInline && $type === 'microsoft.graph.fileAttachment' && ($size === null || $size <= self::INLINE_LOOKUP_MAX_BYTES)) {
                $full = $client->attachment($id, $item['id']);
                $contentId = StringHelper::trimToNull(is_string($full['contentId'] ?? null) ? $full['contentId'] : null);
            }
            $name = StringHelper::trimToNull(is_string($item['name'] ?? null) ? $item['name'] : null);
            $attachments[] = new RemoteAttachment(
                filename: $name ?? (string) __('msgraph::mailclient.attachment_unnamed'),
                remoteId: $item['id'],
                mimeType: StringHelper::trimToNull(is_string($item['contentType'] ?? null) ? $item['contentType'] : null),
                sizeBytes: $size,
                contentId: $contentId,
                isInline: $isInline,
            );
        }

        return new RemoteMessageBody($text, $html, $attachments);
    }

    public function fetchAttachment(MailAccount $account, MailMessage $message, MailAttachment $attachment, int $maxBytes): RemoteAttachment {
        if ($attachment->size_bytes !== null && (int) $attachment->size_bytes > $maxBytes) {
            throw new MailContentTooLargeException('Anhang größer als die erlaubte Grenze.');
        }
        $attachmentId = StringHelper::trimToNull($attachment->remote_id);
        if ($attachmentId === null) {
            throw new MailMessageNotFoundException('Anhang ohne Kennung beim Anbieter.');
        }

        $content = (new MsgraphMailboxClient($account))->attachmentContent(self::remoteId($message->remote_id), $attachmentId, $maxBytes);

        return new RemoteAttachment(
            filename: (string) $attachment->filename,
            remoteId: $attachmentId,
            mimeType: $attachment->mime,
            sizeBytes: strlen($content),
            contentId: $attachment->content_id,
            isInline: (bool) $attachment->is_inline,
            content: $content,
        );
    }

    public function setFlags(MailAccount $account, MailMessage $message, ?bool $read, ?bool $flagged): void {
        $changes = [];
        if ($read !== null) {
            $changes['isRead'] = $read;
        }
        if ($flagged !== null) {
            $changes['flag'] = ['flagStatus' => $flagged ? 'flagged' : 'notFlagged'];
        }
        if ($changes !== []) {
            (new MsgraphMailboxClient($account))->updateMessage(self::remoteId($message->remote_id), $changes);
        }
    }

    public function move(MailAccount $account, MailMessage $message, MailFolder $target): MoveResult {
        if ((int) $target->mail_account_id !== (int) $account->getKey()) {
            throw new MailCapabilityMissingException('move_across_accounts');
        }
        $moved = (new MsgraphMailboxClient($account))->moveMessage(self::remoteId($message->remote_id), (string) $target->remote_id);
        $id = is_string($moved['id'] ?? null) ? $moved['id'] : '';

        // Mit unveränderlicher ID behält die Nachricht ihre Kennung; ohne ID ist sie verschoben, die Kennung im Ziel aber unbekannt.
        return $id === '' ? new MoveResult(null) : new MoveResult($id, $id);
    }

    public function send(MailAccount $account, OutgoingMail $mail): SendResult {
        if (count($mail->to) + count($mail->cc) + count($mail->bcc) > self::MAX_RECIPIENTS) {
            return self::rejected('too_many_recipients');
        }
        foreach ($mail->attachments as $attachment) {
            if (strlen((string) $attachment->content) > self::MAX_ATTACHMENT_BYTES) {
                return self::rejected('attachment_too_large');
            }
        }
        $mailbox = $this->mailboxAddress($account);
        if ($mailbox === '' || mb_strtolower(trim($mail->from->address)) !== $mailbox) {
            return self::rejected('from_mismatch');
        }

        $client = new MsgraphMailboxClient($account);
        $draftId = null;
        try {
            $draft = null;
            // Antwortentwurf, damit Exchange das Gespräch fortführt (`In-Reply-To` ist per JSON nicht setzbar).
            if ($mail->sourceRemoteId !== null && $mail->inReplyTo !== null) {
                try {
                    $draft = $client->createReplyDraft($mail->sourceRemoteId);
                } catch (MailMessageNotFoundException) {
                    $draft = null;
                }
            }
            if ($draft !== null) {
                $draftId = self::draftId($draft);
                $draft = $client->updateDraft($draftId, $this->messagePayload($account, $mail, $mailbox));
            } else {
                $draft = $client->createDraft($this->messagePayload($account, $mail, $mailbox));
                $draftId = self::draftId($draft);
            }
            foreach ($mail->attachments as $attachment) {
                $content = (string) $attachment->content;
                $mime = $attachment->mimeType ?? 'application/octet-stream';
                if (strlen($content) < self::UPLOAD_SESSION_FROM_BYTES) {
                    $client->addAttachment($draftId, $attachment->filename, $mime, $content, $attachment->isInline, $attachment->contentId);
                } else {
                    $client->uploadAttachment($draftId, $attachment->filename, $mime, $content, $attachment->isInline, $attachment->contentId);
                }
            }
        } catch (MsgraphMailRequestException $e) {
            if ($draftId !== null) {
                $client->deleteMessageQuietly($draftId);
            }

            return self::rejected($e->errorCode());
        } catch (MailProviderException $e) {
            if ($draftId !== null) {
                $client->deleteMessageQuietly($draftId);
            }

            throw $e;
        }

        $internetMessageId = StringHelper::trimToNull(is_string($draft['internetMessageId'] ?? null) ? $draft['internetMessageId'] : null) ?? self::bracketed($mail->messageId);

        return $this->handOver($client, $draftId, $internetMessageId);
    }

    /**
     * Graph legt die Kopie in „Gesendet“ selbst ab (`filesSentCopy`); eine
     * hochgeladene MIME-Kopie wäre ein Duplikat. Der Kern ruft das nur für
     * Anbieter ohne diese Fähigkeit — hier bleibt es folgenlos.
     */
    public function fileSentCopy(MailAccount $account, OutgoingMail $mail, string $mime): void {}

    public function categoriesOf(MailAccount $account, MailMessage $message): array {
        $item = (new MsgraphMailboxClient($account))->message(self::remoteId($message->remote_id), 'categories');
        if ($item === null) {
            throw new MailMessageNotFoundException('Nachricht nicht mehr im Postfach.');
        }

        return self::categoryNames($item['categories'] ?? null);
    }

    /** PATCH mit der vollständigen Liste; Graph ersetzt `categories` als Ganzes. */
    public function setCategories(MailAccount $account, MailMessage $message, array $names): void {
        (new MsgraphMailboxClient($account))->updateMessage(self::remoteId($message->remote_id), ['categories' => $names]);
    }

    public function authorizationStartUrl(MailAccount $account): string {
        return route('mailclient.msgraph.oauth.start', $account);
    }

    /**
     * Die Übergabe: 202 ist angenommen; eine Abweisung vor der Annahme (4xx)
     * ist sicher nicht gesendet; Abbruch, Zeitüberschreitung und 5xx lassen
     * den Ausgang offen. Kein zweiter Versuch, der Entwurf bleibt dann stehen.
     */
    private function handOver(MsgraphMailboxClient $client, string $draftId, ?string $internetMessageId): SendResult {
        try {
            $response = $client->sendDraft($draftId);
        } catch (MailProviderException $e) {
            // Anmeldung oder Ziel scheiterten vor dem Senden.
            $client->deleteMessageQuietly($draftId);

            throw $e;
        } catch (TransferException|ClientExceptionInterface|ApiException) {
            return new SendResult(MailSendOutcome::Unknown, $internetMessageId, $draftId, 'transport');
        }

        if ($response->successful()) {
            return new SendResult(MailSendOutcome::Accepted, $internetMessageId, $draftId);
        }
        if ($response->serverError() || $response->status() === 408) {
            return new SendResult(MailSendOutcome::Unknown, $internetMessageId, $draftId, 'server_error');
        }

        return $this->refused($client, $draftId, $response);
    }

    /**
     * 4xx der Übergabe: Anmeldung und Drosselung als Ausnahme (nichts
     * gesendet, später erneut), sonst endgültig abgewiesen.
     */
    private function refused(MsgraphMailboxClient $client, string $draftId, Response $response): SendResult {
        try {
            $client->assertOk($response, 'send');
        } catch (MsgraphMailRequestException $e) {
            $client->deleteMessageQuietly($draftId);

            return self::rejected($e->errorCode());
        } catch (MailAuthException|MailRateLimitedException $e) {
            $client->deleteMessageQuietly($draftId);

            throw $e;
        } catch (MailProviderException $e) {
            $client->deleteMessageQuietly($draftId);

            return self::rejected($e->errorCode());
        }

        return self::rejected('request_rejected');
    }

    /**
     * @return array<string, mixed>
     */
    private function messagePayload(MailAccount $account, OutgoingMail $mail, string $mailbox): array {
        $payload = [
            'subject' => $mail->subject,
            // Graph kennt nur einen Text; Exchange erzeugt den Textteil aus HTML selbst.
            'body' => $mail->htmlBody !== null
                ? ['contentType' => 'HTML', 'content' => $mail->htmlBody]
                : ['contentType' => 'Text', 'content' => (string) $mail->textBody],
            'toRecipients' => self::recipients($mail->to),
            'ccRecipients' => self::recipients($mail->cc),
            'bccRecipients' => self::recipients($mail->bcc),
            'replyTo' => self::recipients($mail->replyTo),
            // Setzbar, solange die Nachricht Entwurf ist (Recherche Frage 5): macht `unknown` im Gesendet-Ordner auffindbar.
            'internetMessageId' => self::bracketed($mail->messageId),
            // Graph setzt die Kopfzeilen selbst; die Werte der Priorität sind dieselben (low, normal, high).
            'importance' => $mail->priority->value,
            'isReadReceiptRequested' => $mail->requestReadReceipt,
        ];
        if ($account->kind === MailAccountKind::Shared) {
            // Senden als gemeinsames Postfach; ohne Exchange-Recht antwortet Graph mit ErrorSendAsDenied.
            $payload['from'] = ['emailAddress' => array_filter(['address' => $mailbox, 'name' => $mail->from->name], static fn (?string $v): bool => $v !== null && $v !== '')];
        }

        return $payload;
    }

    private function mailboxAddress(MailAccount $account): string {
        $address = $account->kind === MailAccountKind::Shared ? MsgraphMailboxClient::sharedMailboxAddress($account) : (string) $account->email_address;

        return mb_strtolower(trim($address));
    }

    /** @param  array<string, mixed>  $item */
    private function header(array $item): RemoteMessageHeader {
        $id = (string) $item['id'];
        $flag = is_array($item['flag'] ?? null) ? $item['flag'] : [];

        return new RemoteMessageHeader(
            remoteId: $id,
            stableKey: $id,
            internetMessageId: self::text($item, 'internetMessageId'),
            threadKey: self::text($item, 'conversationId'),
            subject: is_string($item['subject'] ?? null) ? $item['subject'] : null,
            from: self::address($item['from'] ?? null) ?? self::address($item['sender'] ?? null),
            to: self::addresses($item['toRecipients'] ?? null),
            cc: self::addresses($item['ccRecipients'] ?? null),
            bcc: self::addresses($item['bccRecipients'] ?? null),
            replyTo: self::addresses($item['replyTo'] ?? null),
            sentAt: self::date($item['sentDateTime'] ?? null),
            receivedAt: self::date($item['receivedDateTime'] ?? null),
            snippet: self::text($item, 'bodyPreview'),
            isRead: ($item['isRead'] ?? false) === true,
            isFlagged: ($flag['flagStatus'] ?? null) === 'flagged',
            hasAttachments: ($item['hasAttachments'] ?? false) === true,
            // Teilobjekte ohne das Feld lassen die Kategorien unverändert.
            categories: array_key_exists('categories', $item) ? self::categoryNames($item['categories']) : null,
        );
    }

    /** @return list<string> */
    private static function categoryNames(mixed $categories): array {
        $names = [];
        foreach (is_array($categories) ? $categories : [] as $name) {
            $clean = StringHelper::trimToNull(is_string($name) ? $name : null);
            if ($clean !== null) {
                $names[] = $clean;
            }
        }

        return $names;
    }

    /** @param  array<string, mixed>  $item */
    private static function text(array $item, string $key): ?string {
        return StringHelper::trimToNull(is_string($item[$key] ?? null) ? $item[$key] : null);
    }

    private static function address(mixed $recipient): ?MailAddress {
        $email = is_array($recipient) && is_array($recipient['emailAddress'] ?? null) ? $recipient['emailAddress'] : [];
        $address = StringHelper::trimToNull(is_string($email['address'] ?? null) ? $email['address'] : null);

        return $address === null ? null : new MailAddress($address, StringHelper::trimToNull(is_string($email['name'] ?? null) ? $email['name'] : null));
    }

    /** @return list<MailAddress> */
    private static function addresses(mixed $recipients): array {
        $out = [];
        foreach (is_array($recipients) ? $recipients : [] as $recipient) {
            $address = self::address($recipient);
            if ($address !== null) {
                $out[] = $address;
            }
        }

        return $out;
    }

    /**
     * @param  list<MailAddress>  $addresses
     * @return list<array{emailAddress: array<string, string>}>
     */
    private static function recipients(array $addresses): array {
        return array_map(static fn (MailAddress $a): array => ['emailAddress' => array_filter(['address' => $a->address, 'name' => $a->name], static fn (?string $v): bool => $v !== null && $v !== '')], $addresses);
    }

    private static function date(mixed $value): ?CarbonImmutable {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }
        try {
            return CarbonImmutable::parse($value)->utc();
        } catch (\Throwable) {
            return null;
        }
    }

    private static function bracketed(string $messageId): string {
        $id = trim($messageId, " \t<>");

        return '<' . $id . '>';
    }

    private static function remoteId(mixed $remoteId): string {
        $id = is_string($remoteId) ? trim($remoteId) : '';
        if ($id === '' || str_starts_with($id, '~')) {
            throw new MailMessageNotFoundException('Nachricht ohne Kennung beim Anbieter.');
        }

        return $id;
    }

    /** @param  array<string, mixed>  $draft */
    private static function draftId(array $draft): string {
        $id = is_string($draft['id'] ?? null) ? $draft['id'] : '';
        if ($id === '') {
            throw new MailProviderUnavailableException('Graph nannte den Entwurf nicht.');
        }

        return $id;
    }

    private static function rejected(string $code): SendResult {
        return new SendResult(MailSendOutcome::Rejected, errorCode: $code);
    }
}
