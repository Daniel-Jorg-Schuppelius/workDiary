<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMessageAction.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\MailClient;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

/**
 * Merker- und Ordneraktion an einer Nachricht (MVP-2042), ausgeführt von
 * {@see \App\Services\MailClient\Actions\MailMessageActions}. Endgültiges
 * Löschen gibt es bewusst nicht, auch nicht im Papierkorb.
 */
enum MailMessageAction: string implements HasLabel {
    use HasOptions;

    case Read = 'read';
    case Unread = 'unread';
    case Flag = 'flag';
    case Unflag = 'unflag';
    case Archive = 'archive';
    case Trash = 'trash';
    case Move = 'move';

    public function label(): string {
        return (string) __('mailclient_actions.action.' . $this->value);
    }

    public function icon(): string {
        return match ($this) {
            self::Read => 'drafts',
            self::Unread => 'mark_email_unread',
            self::Flag, self::Unflag => 'flag',
            self::Archive => 'archive',
            self::Trash => 'delete',
            self::Move => 'drive_file_move',
        };
    }

    /** Gelesen ist Teil des Lesens; alles andere ändert das Postfach für alle Mitglieder. */
    public function right(): MailRight {
        return match ($this) {
            self::Read, self::Unread => MailRight::Read,
            default => MailRight::Edit,
        };
    }

    public function movesMessage(): bool {
        return in_array($this, [self::Archive, self::Trash, self::Move], true);
    }

    /** Zielordner nach Rolle; `move` nennt ihn ausdrücklich. */
    public function targetRole(): ?MailFolderRole {
        return match ($this) {
            self::Archive => MailFolderRole::Archive,
            self::Trash => MailFolderRole::Trash,
            default => null,
        };
    }

    /** @return array{read: bool|null, flagged: bool|null} null = Merker bleibt */
    public function flags(): array {
        return [
            'read' => match ($this) {
                self::Read => true,
                self::Unread => false,
                default => null,
            },
            'flagged' => match ($this) {
                self::Flag => true,
                self::Unflag => false,
                default => null,
            },
        ];
    }
}
