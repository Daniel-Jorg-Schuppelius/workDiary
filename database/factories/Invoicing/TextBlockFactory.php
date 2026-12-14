<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TextBlockFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\Invoicing;

use App\Enums\Invoicing\{TextBlockDocument, TextBlockSlot};
use App\Models\Invoicing\TextBlock;
use App\Models\Platform\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TextBlock>
 */
class TextBlockFactory extends Factory {
    protected $model = TextBlock::class;

    /** @return array<string, mixed> */
    public function definition(): array {
        return [
            'organization_id' => Organization::factory(),
            'key' => 'baustein_' . fake()->unique()->numberBetween(1, 999999),
            'name' => 'Einleitung Angebot',
            'slot' => TextBlockSlot::Intro,
            'document_kinds' => [TextBlockDocument::Quote->value],
            'texts' => ['de' => 'Vielen Dank für Ihre Anfrage.'],
            'is_default' => true,
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    /** @param array<string, string>|string $texts Sprache → Text; ein Text allein gilt für Deutsch */
    public function forSlot(TextBlockSlot $slot, TextBlockDocument $document, array|string $texts): static {
        return $this->state(fn (): array => [
            'slot' => $slot,
            'document_kinds' => [$document->value],
            'texts' => is_string($texts) ? ['de' => $texts] : $texts,
        ]);
    }

    public function inactive(): static {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
