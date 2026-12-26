<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailFolderRole.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\MailClient;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

/** Sonderrolle eines Ordners beim Anbieter (IMAP RFC 6154, Graph wellKnownName); alles andere ist `custom`. */
enum MailFolderRole: string implements HasLabel {
    use HasOptions;

    case Inbox = 'inbox';
    case Sent = 'sent';
    case Drafts = 'drafts';
    case Archive = 'archive';
    case Trash = 'trash';
    case Junk = 'junk';
    case Custom = 'custom';

    public function label(): string {
        return (string) __('mailclient.enum.folder_role.' . $this->value);
    }

    public function icon(): string {
        return match ($this) {
            self::Inbox => 'inbox',
            self::Sent => 'send',
            self::Drafts => 'draft',
            self::Archive => 'archive',
            self::Trash => 'delete',
            self::Junk => 'report',
            self::Custom => 'folder',
        };
    }
}
