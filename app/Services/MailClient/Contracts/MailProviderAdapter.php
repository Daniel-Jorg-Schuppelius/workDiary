<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailProviderAdapter.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Contracts;

use App\Models\MailClient\{MailAccount, MailAttachment, MailFolder, MailMessage};
use App\Services\MailClient\Dto\{ConnectionTestResult, FolderChanges, MailCapabilities, MoveResult, OutgoingMail, RemoteAttachment, RemoteFolder, RemoteMessageBody, SendResult, SyncWindow};
use App\Services\MailClient\Exceptions\{MailAuthException, MailCapabilityMissingException, MailContentTooLargeException, MailMessageNotFoundException, MailProviderException, MailProviderUnavailableException, MailRateLimitedException};

/**
 * Erweiterungspunkt: ein Mailanbieter (Graph, IMAP/SMTP, Plugins) für
 * {@see \App\Models\MailClient\MailAccount}. Der Kern wählt ihn über
 * `mail_accounts.provider` = `key()` ({@see \App\Services\MailClient\MailProviderRegistry}).
 *
 * Adapter prüfen keine Rechte und schreiben nichts in die Datenbank — das tun
 * Kern und Dienste. Sie lesen Zugangsdaten vom Konto, rufen den Anbieter und
 * geben DTOs zurück. Fehler kommen als {@see MailProviderException}:
 * {@see MailAuthException} (Anmeldung abgelaufen/entzogen → Konto
 * „Anmeldung nötig“), {@see MailRateLimitedException} (später erneut),
 * {@see MailProviderUnavailableException} (Netz, 5xx, Zeitüberschreitung),
 * {@see MailCapabilityMissingException}, {@see MailMessageNotFoundException},
 * {@see MailContentTooLargeException}. Meldungen nennen nie Zugangsdaten
 * oder Mailinhalt.
 */
interface MailProviderAdapter {
    /** Speicherwert in `mail_accounts.provider`, z. B. `imap`, `msgraph`. */
    public function key(): string;

    public function label(): string;

    public function capabilities(MailAccount $account): MailCapabilities;

    /** Wirft keine {@see MailProviderException}; erwartbare Fehler stehen im Ergebnis. */
    public function testConnection(MailAccount $account): ConnectionTestResult;

    /**
     * Alle Ordner des Kontos, Eltern vor Kindern nicht nötig.
     *
     * @return list<RemoteFolder>
     *
     * @throws MailProviderException
     */
    public function listFolders(MailAccount $account): array;

    /**
     * Genau eine Seite Änderungen ab `$window->checkpoint` (bzw. ab
     * `$window->since` ohne Checkpoint). Semantik von Checkpoint, Rundenende
     * und abgelaufenem Checkpoint: {@see FolderChanges}.
     *
     * @throws MailProviderException
     */
    public function syncFolder(MailAccount $account, MailFolder $folder, SyncWindow $window): FolderChanges;

    /**
     * Text und Anhangsliste einer Nachricht, ohne Anhangsinhalte und ohne
     * Merker zu ändern (IMAP `BODY.PEEK`).
     *
     * @throws MailProviderException
     */
    public function fetchBody(MailAccount $account, MailMessage $message): RemoteMessageBody;

    /**
     * Inhalt eines Anhangs. Größer als `$maxBytes` ⇒ {@see MailContentTooLargeException},
     * ohne den Rest zu laden.
     *
     * @throws MailProviderException
     */
    public function fetchAttachment(MailAccount $account, MailMessage $message, MailAttachment $attachment, int $maxBytes): RemoteAttachment;

    /**
     * Setzt Gelesen/Markiert beim Anbieter; null lässt den Merker unverändert.
     *
     * @throws MailProviderException
     */
    public function setFlags(MailAccount $account, MailMessage $message, ?bool $read, ?bool $flagged): void;

    /**
     * Verschiebt innerhalb desselben Kontos. Ohne sicheren Weg
     * ({@see MailCapabilities::$canMoveSafely}) {@see MailCapabilityMissingException}.
     *
     * @throws MailProviderException
     */
    public function move(MailAccount $account, MailMessage $message, MailFolder $target): MoveResult;

    /**
     * Genau ein Versandversuch, nie ein eigener Wiederholungsversuch nach der
     * Übergabe. Ergebnisbedeutung: {@see SendResult}. Vor der Übergabe
     * erkannte Fehler dürfen als {@see MailProviderException} kommen und
     * gelten dann als nicht gesendet.
     *
     * @throws MailProviderException
     */
    public function send(MailAccount $account, OutgoingMail $mail): SendResult;

    /**
     * Legt die gesendete Mail (`$mime` = fertige RFC-5322-Nachricht) im
     * Gesendet-Ordner ab; nur für Anbieter ohne {@see MailCapabilities::$filesSentCopy}.
     * Scheitern ändert nie das Versandergebnis.
     *
     * @throws MailProviderException
     */
    public function fileSentCopy(MailAccount $account, OutgoingMail $mail, string $mime): void;
}
