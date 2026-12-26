<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailRight.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\MailClient;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

/**
 * Recht an einem Postfach aus `mail_account_members`. Bearbeiten und Senden
 * setzen Lesen voraus; Verwalten (Mitglieder, Verbindung) gibt allein keinen
 * Inhalt frei.
 */
enum MailRight: string implements HasLabel {
    use HasOptions;

    case Read = 'read';
    case Edit = 'edit';
    case Send = 'send';
    case Manage = 'manage';

    public function label(): string {
        return (string) __('mailclient.enum.right.' . $this->value);
    }

    /** Spalte der Mitgliedschaft. */
    public function column(): string {
        return 'can_' . $this->value;
    }

    /** @return list<string> Spalten, die alle gesetzt sein müssen. */
    public function requiredColumns(): array {
        return match ($this) {
            self::Read => ['can_read'],
            self::Edit => ['can_read', 'can_edit'],
            self::Send => ['can_read', 'can_send'],
            self::Manage => ['can_manage'],
        };
    }
}
