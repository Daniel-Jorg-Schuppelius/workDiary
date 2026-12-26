<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailRuleActionType.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\MailClient;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

/**
 * Wirkung einer Mailregel (MVP-2089), ausgeführt über die vorhandenen Dienste
 * mit den Rechten der Eigentümerin. Die Reihenfolge der Fälle ist die
 * Ausführungsreihenfolge: Ablage, Aufgabe und Weiterleitung lesen die
 * Nachricht, bevor Verschieben sie aus dem Posteingang nimmt.
 */
enum MailRuleActionType: string implements HasLabel {
    use HasOptions;

    case File = 'file';
    case Task = 'task';
    case Forward = 'forward';
    case Category = 'category';
    case Assign = 'assign';
    case Done = 'done';
    case Read = 'read';
    case Flag = 'flag';
    case Archive = 'archive';
    case Move = 'move';

    public function label(): string {
        return (string) __('mailclient_rules.enum.action.' . $this->value);
    }

    public function icon(): string {
        return match ($this) {
            self::File => 'drive_file_move',
            self::Task => 'add_task',
            self::Forward => 'forward_to_inbox',
            self::Category => 'label',
            self::Assign => 'person_add',
            self::Done => 'task_alt',
            self::Read => 'drafts',
            self::Flag => 'flag',
            self::Archive => 'archive',
            self::Move => 'drive_file_move_outline',
        };
    }

    /** Recht am Postfach, das die Eigentümerin der Regel braucht. */
    public function right(): MailRight {
        return match ($this) {
            self::File, self::Task, self::Read => MailRight::Read,
            self::Forward => MailRight::Send,
            default => MailRight::Edit,
        };
    }

    /** Nimmt die Nachricht aus dem Ordner; höchstens eine je Regel, und sie kommt zuletzt. */
    public function movesMessage(): bool {
        return $this === self::Archive || $this === self::Move;
    }

    /** Zuständigkeit und Stand gibt es nur in gemeinsamen Postfächern. */
    public function needsSharedAccount(): bool {
        return $this === self::Assign || $this === self::Done;
    }
}
