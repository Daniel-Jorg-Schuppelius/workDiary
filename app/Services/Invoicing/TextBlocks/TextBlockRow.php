<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TextBlockRow.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Invoicing\TextBlocks;

use App\Enums\Invoicing\{TextBlockDocument, TextBlockSlot};
use App\Support\Locales;
use CommonToolkit\Helper\Data\StringHelper;

/**
 * Textbaustein aus einer Datenzeile (Branchenprofil, Import; Feature 186,
 * MVP-2013/2014): dieselben Regeln wie der Dialog, ohne Formular.
 */
final readonly class TextBlockRow {
    public string $key;

    public ?TextBlockSlot $slot;

    /** @var list<TextBlockDocument> */
    public array $documents;

    /** @var array<string, string> Sprache → Text, nur ausgefüllte */
    public array $texts;

    /**
     * @param array<mixed> $documentValues Werte aus {@see TextBlockDocument}
     * @param array<mixed> $texts Sprache → Text
     */
    public function __construct(string $key, string $slot, private array $documentValues, array $texts) {
        $this->key = trim($key);
        $this->slot = TextBlockSlot::tryFrom(trim($slot));
        $this->documents = array_values(array_filter(array_map(
            static fn (mixed $value): ?TextBlockDocument => is_string($value) ? TextBlockDocument::tryFrom(trim($value)) : null,
            $documentValues,
        )));
        $filled = [];
        foreach (Locales::codes() as $locale) {
            $text = is_string($texts[$locale] ?? null) ? trim(StringHelper::normalizeLineEndings($texts[$locale], "\n")) : '';
            if ($text !== '') {
                $filled[$locale] = $text;
            }
        }
        $this->texts = $filled;
    }

    /** @return array<string, string> Feld → Meldung; leer = in Ordnung */
    public function problems(): array {
        $problems = [];
        if (preg_match('/^[a-z0-9_]{1,60}$/', $this->key) !== 1) {
            $problems['key'] = (string) __('textblocks.validation.key_format');
        }
        if ($this->slot === null) {
            return $problems + ['slot' => (string) __('import.error.format.enum')];
        }
        $wrong = array_filter($this->documents, fn (TextBlockDocument $document): bool => ! in_array($this->slot, $document->slots(), true));
        if ($this->documents === [] || count($this->documents) !== count($this->documentValues)) {
            $problems['document_kinds'] = (string) __('import.error.format.enum');
        } elseif ($wrong !== []) {
            $problems['document_kinds'] = (string) __('textblocks.validation.slot_document', [
                'slot' => $this->slot->label(),
                'documents' => implode(', ', array_map(static fn (TextBlockDocument $document): string => $document->label(), $wrong)),
            ]);
        }
        if ($this->texts === []) {
            $problems['texts'] = (string) __('textblocks.validation.text_required');
        }
        foreach ($this->texts as $locale => $text) {
            if (mb_strlen($text) > $this->slot->maxLength()) {
                $problems['text_' . $locale] = (string) __('validation.max.string', ['attribute' => 'text_' . $locale, 'max' => $this->slot->maxLength()]);
            }
            foreach ($this->documents as $document) {
                $unknown = TextPlaceholders::unknown($text, $document, $this->slot);
                if ($unknown !== []) {
                    $problems['text_' . $locale] = (string) __('textblocks.validation.unknown_placeholder', ['document' => $document->label(), 'names' => implode(', ', $unknown)]);
                }
            }
        }

        return $problems;
    }

    /** @return list<string> */
    public function documentKinds(): array {
        return array_map(static fn (TextBlockDocument $document): string => $document->value, $this->documents);
    }

    /** Mahnstufe nur an Bausteinen für Mahnungen. */
    public function dunningLevel(mixed $level): ?int {
        $level = is_numeric($level) ? (int) $level : 0;

        return in_array(TextBlockDocument::Dunning, $this->documents, true) && $level >= 1 && $level <= 3 ? $level : null;
    }
}
