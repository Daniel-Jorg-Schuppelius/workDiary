<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TextBlockCatalog.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Invoicing\TextBlocks;

use App\Enums\Invoicing\{TextBlockDocument, TextBlockSlot};
use App\Models\Invoicing\TextBlock;
use Illuminate\Support\Collection;

/**
 * Aktive Textbausteine einer Organisation je Belegart und Position (Feature 186, MVP-2007).
 * Persönliche Mailvorlagen (MVP-2090) gehören nie dazu.
 */
final class TextBlockCatalog {
    /** @return Collection<int, TextBlock> nach Reihenfolge und Name */
    public function for(int $organizationId, TextBlockDocument $document, TextBlockSlot ...$slots): Collection {
        return TextBlock::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->whereNull('owner_user_id')
            ->where('is_active', true)
            ->when($slots !== [], fn ($query) => $query->whereIn('slot', array_map(static fn (TextBlockSlot $slot): string => $slot->value, $slots)))
            ->orderBy('sort_order')->orderBy('name')->orderBy('id')
            ->get()
            ->filter(static fn (TextBlock $block): bool => $block->appliesTo($document))
            ->values();
    }

    /** Auch abgeschaltete: Eine Mail-Vorlage, die den Baustein nennt, ginge sonst mit einer Lücke hinaus. */
    public function byKey(int $organizationId, string $key): ?TextBlock {
        return TextBlock::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->whereNull('owner_user_id')
            ->where('key', $key)
            ->first();
    }

    /**
     * Vorbelegung einer Position: die Standardbausteine in Reihenfolge, durch
     * eine Leerzeile getrennt. Bei Mahnungen verdrängen Bausteine der Stufe
     * die allgemeinen.
     *
     * @param Collection<int, TextBlock> $blocks
     */
    public function defaultText(Collection $blocks, TextBlockSlot $slot, string $locale, ?string $fallback, ?int $level = null): ?string {
        $defaults = $blocks->filter(static fn (TextBlock $block): bool => $block->is_default && $block->slot === $slot);
        $ofLevel = $level === null ? $defaults->take(0) : $defaults->where('dunning_level', $level);
        $texts = ($ofLevel->isNotEmpty() ? $ofLevel : $defaults->whereNull('dunning_level'))
            ->map(static fn (TextBlock $block): ?string => $block->textFor($locale, $fallback))
            ->filter()
            ->all();

        return $texts === [] ? null : implode("\n\n", $texts);
    }
}
