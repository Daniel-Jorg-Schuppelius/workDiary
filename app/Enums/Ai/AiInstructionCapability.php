<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AiInstructionCapability.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\Ai;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;
use App\Services\Ai\Suggestions\{DocumentSummaryService, DocumentTranslationSuggestionService, ReplyDraftService, SinceVisitSummaryService};

/**
 * Fähigkeiten, die eine freigegebene Anweisung der Organisation nutzen
 * (Feature 025, MVP-2076). Nur diese drei; alle anderen KI-Funktionen
 * behalten ihre feste Anweisung. Die Kurzfassung gilt für Dokumente und für
 * „Neu seit letztem Öffnen“.
 */
enum AiInstructionCapability: string implements HasLabel {
    use HasOptions;

    case ReplyDraft = 'reply_draft';
    case Summary = 'summary';
    case Translation = 'translation';

    public function label(): string {
        return (string) __('enums.ai.instruction_capability.' . $this->value);
    }

    /** @return list<string> Schlüssel der KI-Fähigkeiten in `config/ai.php` */
    public function capabilityKeys(): array {
        return match ($this) {
            self::ReplyDraft => [ReplyDraftService::CAPABILITY],
            self::Summary => [DocumentSummaryService::CAPABILITY, SinceVisitSummaryService::CAPABILITY],
            self::Translation => [DocumentTranslationSuggestionService::CAPABILITY],
        };
    }
}
