<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WorkQuestionAnswer.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\WorkQueue;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

/** Schnelle Antwort auf eine Frage (Feature 179, MVP-2057); eine Notiz braucht Text, Ja und Nein nicht. */
enum WorkQuestionAnswer: string implements HasLabel {
    use HasOptions;

    case Yes = 'yes';
    case No = 'no';
    case Note = 'note';

    public function label(): string {
        return (string) __('enums.work_queue.question_answer.' . $this->value);
    }

    public function icon(): string {
        return match ($this) {
            self::Yes => 'check_circle',
            self::No => 'cancel',
            self::Note => 'sticky_note_2',
        };
    }

    public function requiresText(): bool {
        return $this === self::Note;
    }
}
