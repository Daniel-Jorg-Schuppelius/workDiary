<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SaveTextBlockRequest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Requests\Invoicing;

use App\Enums\Invoicing\{TextBlockDocument, TextBlockSlot};
use App\Http\Requests\BaseFormRequest;
use App\Models\Invoicing\TextBlock;
use App\Rules\KnownTextPlaceholders;
use App\Support\Locales;
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Support\Str;
use Illuminate\Validation\{Rule, Validator};

/** Textbaustein anlegen oder ändern (Feature 186, MVP-2007). Der Schlüssel steht nach der Anlage fest. */
class SaveTextBlockRequest extends BaseFormRequest {
    private const int KEY_LENGTH = 60;

    protected function prepareForValidation(): void {
        if ($this->block() === null && StringHelper::trimToNull($this->string('key')->toString()) === null) {
            $this->merge(['key' => $this->freeKey($this->string('name')->toString())]);
        }
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array {
        $slot = $this->slot();

        return [
            'name' => ['required', 'string', 'max:120'],
            'key' => $this->block() !== null ? ['exclude'] : [
                'required', 'string', 'max:' . self::KEY_LENGTH, 'regex:/^[a-z0-9_]+$/',
                Rule::unique('text_blocks', 'key')->where('organization_id', $this->user()?->organization_id),
            ],
            'slot' => ['required', Rule::enum(TextBlockSlot::class)],
            'document_kinds' => ['required', 'array', 'min:1'],
            'document_kinds.*' => ['distinct', Rule::enum(TextBlockDocument::class)],
            'texts' => ['required', 'array:' . implode(',', Locales::codes())],
            'texts.*' => ['nullable', 'string', 'max:' . ($slot?->maxLength() ?? 5000), new KnownTextPlaceholders($this->documents(), $slot)],
            'dunning_level' => ['nullable', 'integer', 'between:1,3'],
            'is_default' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'between:0,999'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array {
        return [
            'key.regex' => (string) __('textblocks.validation.key_format'),
            'key.unique' => (string) __('textblocks.validation.key_taken'),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array {
        $names = [
            'name' => (string) __('textblocks.field.name'),
            'key' => (string) __('textblocks.field.key'),
            'slot' => (string) __('textblocks.field.slot'),
            'document_kinds' => (string) __('textblocks.field.document_kinds'),
            'texts' => (string) __('textblocks.field.texts'),
            'dunning_level' => (string) __('textblocks.field.dunning_level'),
            'sort_order' => (string) __('textblocks.field.sort_order'),
        ];
        foreach (Locales::codes() as $code) {
            $names['texts.' . $code] = (string) __('textblocks.field.text', ['language' => Locales::native($code)]);
        }

        return $names;
    }

    /** @return list<callable(Validator): void> */
    public function after(): array {
        return [function (Validator $validator): void {
            $slot = $this->slot();
            $wrong = $slot === null ? [] : array_filter($this->documents(), static fn (TextBlockDocument $document): bool => ! in_array($slot, $document->slots(), true));
            if ($slot !== null && $wrong !== []) {
                $validator->errors()->add('document_kinds', (string) __('textblocks.validation.slot_document', [
                    'slot' => $slot->label(),
                    'documents' => implode(', ', array_map(static fn (TextBlockDocument $document): string => $document->label(), $wrong)),
                ]));
            }
            if ($this->texts() === []) {
                $validator->errors()->add('texts', (string) __('textblocks.validation.text_required'));
            }
        }];
    }

    /** @return array<string, mixed> Spalten des Bausteins */
    public function attributesForBlock(): array {
        $data = $this->validated();
        $slot = $this->slot() ?? TextBlockSlot::Intro;
        $documents = $this->documents();

        return [
            'name' => $data['name'],
            'slot' => $slot,
            'document_kinds' => array_map(static fn (TextBlockDocument $document): string => $document->value, $documents),
            'texts' => $this->texts(),
            'dunning_level' => in_array(TextBlockDocument::Dunning, $documents, true) ? ($data['dunning_level'] ?? null) : null,
            'is_default' => $slot->canBeDefault() && $this->boolean('is_default'),
            'is_active' => $this->boolean('is_active'),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ] + (isset($data['key']) ? ['key' => $data['key']] : []);
    }

    private function block(): ?TextBlock {
        $block = $this->route('textBlock');

        return $block instanceof TextBlock ? $block : null;
    }

    private function slot(): ?TextBlockSlot {
        return TextBlockSlot::tryFrom($this->string('slot')->toString());
    }

    /** @return list<TextBlockDocument> */
    private function documents(): array {
        return array_values(array_filter(array_map(
            static fn (mixed $value): ?TextBlockDocument => is_string($value) ? TextBlockDocument::tryFrom($value) : null,
            (array) $this->input('document_kinds', []),
        )));
    }

    /** @return array<string, string> ausgefüllte Texte je Sprache */
    private function texts(): array {
        return array_filter(array_map(
            static fn (mixed $text): string => is_string($text) ? trim(StringHelper::normalizeLineEndings($text, "\n")) : '',
            (array) $this->input('texts', []),
        ), static fn (string $text): bool => $text !== '');
    }

    private function freeKey(string $name): string {
        $base = Str::limit(Str::slug($name, '_'), self::KEY_LENGTH - 4, '');
        if ($base === '') {
            return '';
        }
        $taken = TextBlock::query()->pluck('key')->all();
        $key = $base;
        for ($i = 2; in_array($key, $taken, true); $i++) {
            $key = $base . '_' . $i;
        }

        return $key;
    }
}
