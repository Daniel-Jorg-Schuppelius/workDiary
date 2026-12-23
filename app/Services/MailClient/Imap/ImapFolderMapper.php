<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ImapFolderMapper.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Imap;

use App\Enums\MailClient\MailFolderRole;
use App\Services\MailClient\Dto\RemoteFolder;
use App\Services\MailClient\Imap\Dto\ImapMailbox;

/**
 * Macht aus LIST-Zeilen Ordner des Vertrags. `remoteId` ist der Rohname
 * (modifiziertes UTF-7, RFC 3501 5.1.3), `path` die dekodierten Segmente mit
 * `/`. Rollen zuerst aus SPECIAL-USE (RFC 6154), sonst nach dem letzten
 * Namensbestandteil (Konvention, Recherche 2026-12-17 Abschnitt 3); je Rolle
 * gilt der erste Treffer, INBOX ist immer der Eingang.
 */
final class ImapFolderMapper {
    private const array SPECIAL_USE = [
        '\\sent' => MailFolderRole::Sent,
        '\\drafts' => MailFolderRole::Drafts,
        '\\trash' => MailFolderRole::Trash,
        '\\junk' => MailFolderRole::Junk,
        '\\archive' => MailFolderRole::Archive,
    ];

    private const array NAMES = [
        'sent' => ['sent', 'sent items', 'sent messages', 'gesendet', 'gesendete elemente', 'gesendete objekte', 'envoyés', 'posta inviata', 'elementos enviados'],
        'drafts' => ['drafts', 'entwürfe', 'brouillons', 'bozze', 'borradores'],
        'trash' => ['trash', 'deleted items', 'deleted messages', 'papierkorb', 'gelöschte elemente', 'corbeille', 'cestino', 'papelera'],
        'archive' => ['archive', 'archiv', 'archives', 'archivio', 'archivo'],
        'junk' => ['junk', 'spam', 'junk-e-mail', 'junk e-mail'],
    ];

    /**
     * @param list<ImapMailbox> $mailboxes
     * @return list<RemoteFolder>
     */
    public function map(array $mailboxes): array {
        $usable = [];
        foreach ($mailboxes as $mailbox) {
            // Steuerzeichen im Namen kann kein Befehl sicher wiedergeben.
            if ($mailbox->name !== '' && preg_match('/[\x00-\x1f\x7f]/', $mailbox->name) !== 1 && ! isset($usable[$mailbox->name])) {
                $usable[$mailbox->name] = $mailbox;
            }
        }

        $roles = [];
        foreach ($usable as $name => $mailbox) {
            if (! self::selectable($mailbox)) {
                continue;
            }
            if (strcasecmp((string) $name, 'INBOX') === 0) {
                $roles[$name] = MailFolderRole::Inbox;

                continue;
            }
            foreach (self::SPECIAL_USE as $attribute => $role) {
                if ($mailbox->hasAttribute($attribute) && ! in_array($role, $roles, true)) {
                    $roles[$name] = $role;

                    break;
                }
            }
        }
        foreach ($usable as $name => $mailbox) {
            if (isset($roles[$name]) || ! self::selectable($mailbox)) {
                continue;
            }
            $segments = self::segments($mailbox);
            $last = mb_strtolower(self::decode($segments[array_key_last($segments)]));
            foreach (self::NAMES as $role => $names) {
                $role = MailFolderRole::from($role);
                if (in_array($last, $names, true) && ! in_array($role, $roles, true)) {
                    $roles[$name] = $role;

                    break;
                }
            }
        }

        $folders = [];
        foreach ($usable as $name => $mailbox) {
            $name = (string) $name;
            $segments = self::segments($mailbox);
            $decoded = array_map(self::decode(...), $segments);
            $parent = count($segments) > 1 ? implode((string) $mailbox->delimiter, array_slice($segments, 0, -1)) : null;
            $folders[] = new RemoteFolder(
                $name,
                $decoded[array_key_last($decoded)],
                implode('/', $decoded),
                $roles[$name] ?? MailFolderRole::Custom,
                $parent !== null && isset($usable[$parent]) ? $parent : null,
                self::selectable($mailbox),
            );
        }

        return $folders;
    }

    /** Dekodiert modifiziertes UTF-7; rohe 8-Bit-Namen (nicht RFC-konform) gelten als UTF-8. */
    private static function decode(string $raw): string {
        if (mb_check_encoding($raw, 'UTF7-IMAP')) {
            return mb_convert_encoding($raw, 'UTF-8', 'UTF7-IMAP');
        }

        return mb_scrub($raw, 'UTF-8');
    }

    private static function selectable(ImapMailbox $mailbox): bool {
        return ! $mailbox->hasAttribute('\\Noselect') && ! $mailbox->hasAttribute('\\NonExistent');
    }

    /** @return non-empty-list<string> */
    private static function segments(ImapMailbox $mailbox): array {
        if ($mailbox->delimiter === null || $mailbox->delimiter === '') {
            return [$mailbox->name];
        }
        $segments = array_values(array_filter(explode($mailbox->delimiter, $mailbox->name), static fn (string $s): bool => $s !== ''));

        return $segments !== [] ? $segments : [$mailbox->name];
    }
}
