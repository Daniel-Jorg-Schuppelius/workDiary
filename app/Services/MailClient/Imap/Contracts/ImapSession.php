<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ImapSession.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Imap\Contracts;

use App\Services\MailClient\Imap\Dto\{ImapCapabilities, ImapMailbox, ImapMailboxStatus, ImapMessageSummary, ImapTransfer};
use App\Services\MailClient\Imap\Exceptions\ImapFailure;
use DateTimeInterface;

/**
 * Angemeldete IMAP-Sitzung mit genau den Befehlen, die der Adapter braucht.
 * Alles läuft über UIDs; Inhalte nur über `BODY.PEEK`, damit Lesen nie
 * `\Seen` setzt; EXPUNGE nur als `UID EXPUNGE` einer bestimmten UID.
 * Fehler kommen als {@see ImapFailure}.
 */
interface ImapSession {
    public function capabilities(): ImapCapabilities;

    /** @return list<ImapMailbox> */
    public function listMailboxes(): array;

    /**
     * SELECT bzw. EXAMINE (`$readOnly`), mit CONDSTORE, wenn der Server es kann.
     * Null, wenn der Server den Ordner ablehnt (NO).
     */
    public function select(string $mailbox, bool $readOnly): ?ImapMailboxStatus;

    /**
     * `UID SEARCH UID <von>:*`, optional mit `SINCE` (Tag).
     *
     * @return list<int> aufsteigend, nur UIDs ab `$fromUid`
     */
    public function searchUids(int $fromUid, ?DateTimeInterface $since = null): array;

    /** @return list<int> UIDs mit dieser Message-ID im Kopf (`UID SEARCH HEADER Message-ID`) */
    public function searchMessageId(string $messageId): array;

    /**
     * UID, Merker, INTERNALDATE, Größe, Kopfzeilen und BODYSTRUCTURE.
     *
     * @param list<int> $uids
     * @return list<ImapMessageSummary>
     */
    public function fetchSummaries(array $uids): array;

    /**
     * Nur UID, Merker und (mit CONDSTORE) MODSEQ im Bereich; mit
     * `$changedSince` nur Nachrichten, die sich seitdem geändert haben.
     *
     * @return list<ImapMessageSummary>
     */
    public function fetchFlags(int $fromUid, int $toUid, ?int $changedSince = null): array;

    /**
     * `BODY.PEEK[<abschnitt>]` je Abschnitt. Fehlt die UID, ist das Ergebnis
     * leer; ein Literal über `$maxBytes` bricht mit {@see ImapFailure::TOO_LARGE} ab.
     *
     * @param list<string> $sections
     * @return array<string, string> Abschnitt (groß) → Rohinhalt
     */
    public function fetchSections(int $uid, array $sections, int $maxBytes): array;

    /**
     * `UID STORE <uid> +FLAGS.SILENT` bzw. `-FLAGS.SILENT`.
     *
     * @param list<string> $flags
     */
    public function storeFlags(int $uid, array $flags, bool $add): void;

    /** `UID MOVE` (RFC 6851). */
    public function moveUid(int $uid, string $target): ImapTransfer;

    /** `UID COPY`; die Quelle bleibt unberührt. */
    public function copyUid(int $uid, string $target): ImapTransfer;

    /** `UID EXPUNGE <uid>` (UIDPLUS) — entfernt nur diese eine, als `\Deleted` markierte Nachricht. */
    public function expungeUid(int $uid): void;

    /**
     * APPEND; die Nachricht mit CRLF-Zeilenenden.
     *
     * @param list<string> $flags
     * @return int|null UID aus APPENDUID, null ohne Angabe
     */
    public function append(string $mailbox, string $message, array $flags, ?DateTimeInterface $internalDate): ?int;

    /** Meldet ab und schließt; wirft nie. */
    public function close(): void;
}
