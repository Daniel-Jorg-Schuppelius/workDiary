<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : KnowledgeSourceProposalStatus.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\Knowledge;

use App\Enums\Concerns\{HasOptions, HasTransitions};
use App\Enums\Contracts\HasStatusTransitions;

/**
 * Stand eines Änderungsvorschlags aus dem Wissens-Radar (Feature 191,
 * MVP-2078). Ein Vorschlag ändert die Seite nie selbst: Übernehmen legt eine
 * neue Fassung als Entwurf an, die freigegeben werden muss.
 */
enum KnowledgeSourceProposalStatus: string implements HasStatusTransitions {
    use HasOptions;
    use HasTransitions;

    case Open = 'open';
    case Accepted = 'accepted';
    case Discarded = 'discarded';

    public function label(): string {
        return (string) __('enums.knowledge.source_proposal_status.' . $this->value);
    }

    public function tone(): string {
        return match ($this) {
            self::Open => 'info',
            self::Accepted => 'success',
            self::Discarded => 'ghost',
        };
    }

    /** @return list<self> */
    public function allowedTransitions(): array {
        return match ($this) {
            self::Open => [self::Accepted, self::Discarded],
            self::Accepted, self::Discarded => [],
        };
    }
}
