<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ImapMailMessageImporter.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Migration\Imap;

use App\Models\MailClient\{MailAccount, MailFolder};
use App\Services\Mail\Security\MailHostRejectedException;
use App\Services\MailClient\Contracts\MailMessageImporter;
use App\Services\MailClient\Exceptions\{MailCapabilityMissingException, MailProviderUnavailableException};
use App\Services\MailClient\Imap\Contracts\{ImapConnector, ImapSession};
use App\Services\MailClient\Imap\Exceptions\ImapFailure;
use App\Services\MailClient\Imap\{ImapMailProviderAdapter, ImapMessageReader};

/**
 * Mail-Import über IMAP `APPEND` (RFC 3501 6.3.11) in einen gewählten Ordner
 * (Feature 209, MVP-2091). APPEND ist nicht idempotent; deshalb sucht der
 * Import vorher die Message-ID im Ordner und vergleicht den Kopf, wie die
 * Ablage der Gesendet-Kopie. Ordner legt er nie an (`TRYCREATE` ⇒ Ordner fehlt).
 */
final class ImapMailMessageImporter implements MailMessageImporter {
    /** Mehr Treffer einer Message-ID prüft die Dublettensuche nicht. */
    private const int DUPLICATE_CANDIDATES = 5;

    /** Zeichen, die eine Message-ID für `UID SEARCH HEADER` unbrauchbar machen. */
    private const string MESSAGE_ID_FORBIDDEN = '/[\s"\\\\(){}<>\x00-\x1f\x7f]/';

    /** @var array<int, ImapSession> Konto-ID → offene Sitzung */
    private array $sessions = [];

    public function __construct(
        private readonly ImapConnector $connector,
        private readonly ImapMessageReader $reader,
    ) {}

    public function __destruct() {
        foreach ($this->sessions as $session) {
            $session->close();
        }
    }

    public function key(): string {
        return ImapMailProviderAdapter::KEY;
    }

    public function importMessage(MailAccount $account, MailFolder $folder, string $mime, bool $seen): bool {
        if ((int) $folder->mail_account_id !== (int) $account->getKey() || ! $folder->is_selectable) {
            throw new MailCapabilityMissingException('folder');
        }
        $mime = (string) preg_replace('/\r\n|\r|\n/', "\r\n", $mime);
        $end = strpos($mime, "\r\n\r\n");
        $messageId = trim((string) $this->reader->messageId($end === false ? $mime : substr($mime, 0, $end)), " \t<>");
        $date = $this->reader->mimeDate($mime);
        $mailbox = (string) $folder->remote_id;
        $id = (int) $account->getKey();

        try {
            $session = $this->sessions[$id] ??= $this->connector->open($account);
            if ($session->select($mailbox, true) === null) {
                throw new MailCapabilityMissingException('folder');
            }
            if ($this->exists($session, $messageId)) {
                return false;
            }
            try {
                $session->append($mailbox, $mime, $seen ? ['\\Seen'] : [], $date);
            } catch (ImapFailure $e) {
                if ($e->responseCode === 'TRYCREATE') {
                    throw new MailCapabilityMissingException('folder', $e);
                }

                throw $e;
            }

            return true;
        } catch (ImapFailure $e) {
            if ($e->breaksSession() && isset($this->sessions[$id])) {
                $this->sessions[$id]->close();
                unset($this->sessions[$id]);
            }

            throw $e->toProviderException();
        } catch (MailHostRejectedException) {
            throw new MailProviderUnavailableException('IMAP host rejected.');
        }
    }

    /** Die Suche ist eine Teilzeichenfolge (RFC 3501 6.4.4), daher wird der Kopf verglichen. */
    private function exists(ImapSession $session, string $messageId): bool {
        if ($messageId === '' || preg_match(self::MESSAGE_ID_FORBIDDEN, $messageId) === 1) {
            return false;
        }
        $candidates = array_slice(array_reverse($session->searchMessageId('<' . $messageId . '>')), 0, self::DUPLICATE_CANDIDATES);
        foreach ($session->fetchSummaries($candidates) as $summary) {
            if (strcasecmp((string) $this->reader->messageId((string) $summary->headers), $messageId) === 0) {
                return true;
            }
        }

        return false;
    }
}
