<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TextBlockSlot.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\Invoicing;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

/** Position eines Textbausteins (Feature 186, MVP-2007): wo der Text auf dem Beleg oder in der Mail steht. */
enum TextBlockSlot: string implements HasLabel {
    use HasOptions;

    case Intro = 'intro';
    case Closing = 'closing';
    case Terms = 'terms';
    case Line = 'line';
    case Mail = 'mail';
    case FollowUp = 'follow_up';

    public function label(): string {
        return (string) __('enums.invoicing.text_block_slot.' . $this->value);
    }

    /** Spalte am Beleg ({@see \App\Models\Concerns\HasDocumentTexts}); null = der Text steht nicht im Belegkopf. */
    public function column(): ?string {
        return match ($this) {
            self::Intro => 'intro_text',
            self::Closing => 'closing_text',
            self::Terms => 'terms',
            self::Line, self::Mail, self::FollowUp => null,
        };
    }

    /** @return list<self> Positionen mit eigener Spalte am Beleg, in Druckreihenfolge */
    public static function onDocument(): array {
        return [self::Intro, self::Terms, self::Closing];
    }

    /** Positionstexte wählt man je Beleg aus; alle übrigen kann die Anlage vorbelegen. */
    public function canBeDefault(): bool {
        return $this !== self::Line;
    }

    /** Positionsbeschreibungen nehmen am Angebot 500 Zeichen auf. */
    public function maxLength(): int {
        return $this === self::Line ? 500 : 5000;
    }
}
