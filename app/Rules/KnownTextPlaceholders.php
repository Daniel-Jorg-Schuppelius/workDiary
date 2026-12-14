<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : KnownTextPlaceholders.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Rules;

use App\Enums\Invoicing\{TextBlockDocument, TextBlockSlot};
use App\Services\Invoicing\TextBlocks\TextPlaceholders;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Nur Platzhalter, die jede gewählte Belegart kennt (Feature 186, MVP-2008):
 * Ein Tippfehler fällt beim Speichern auf, nicht erst auf dem Beleg.
 */
final readonly class KnownTextPlaceholders implements ValidationRule {
    /** @param list<TextBlockDocument> $documents */
    public function __construct(private array $documents, private ?TextBlockSlot $slot = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void {
        foreach ($this->documents as $document) {
            $unknown = TextPlaceholders::unknown((string) $value, $document, $this->slot);
            if ($unknown !== []) {
                $fail((string) __('textblocks.validation.unknown_placeholder', [
                    'document' => $document->label(),
                    'names' => implode(', ', array_map(static fn (string $name): string => '{{' . $name . '}}', $unknown)),
                ]));
            }
        }
    }
}
