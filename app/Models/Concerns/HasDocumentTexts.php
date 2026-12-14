<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : HasDocumentTexts.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Enums\Invoicing\TextBlockSlot;
use App\Services\Invoicing\TextBlocks\DocumentTexts;
use App\Support\DocumentLocale;

/**
 * Einleitung, Bedingungen und Schluss am Beleg (Feature 186, MVP-2009).
 *
 * Gehört zum Vertrag {@see \App\Models\Contracts\DocumentTextHolder}. Erwartet
 * die Spalten `intro_text`, `terms`, `closing_text`, `text_snapshot` sowie die
 * Beziehungen `customer` und `organization`. Wer einen Beleg ausstellt, schreibt
 * `text_snapshot` im selben Schritt mit den übrigen Ausstellungsdaten.
 *
 * @property string|null $intro_text
 * @property string|null $closing_text
 * @property string|null $terms
 * @property array<string, string>|null $text_snapshot
 */
trait HasDocumentTexts {
    public static function bootHasDocumentTexts(): void {
        static::creating(static function (self $document): void {
            if ($document->takesTextDefaults()) {
                app(DocumentTexts::class)->applyDefaults($document);
            }
        });
    }

    public function initializeHasDocumentTexts(): void {
        $this->mergeFillable(['intro_text', 'closing_text', 'terms', 'text_snapshot']);
        $this->mergeCasts(['text_snapshot' => 'array']);
    }

    public function documentLocale(): string {
        return DocumentLocale::for($this->customer, $this->organization);
    }

    public function documentText(TextBlockSlot $slot): ?string {
        return app(DocumentTexts::class)->text($this, $slot);
    }

    /** @return array<string, string>|null */
    public function textSnapshot(): ?array {
        return app(DocumentTexts::class)->snapshot($this);
    }
}
