{{--
  Created on   : Mon Dec 14 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Dialog: Textbaustein anlegen/bearbeiten (Feature 186, MVP-2007). --}}
@php
    $isEdit = $block->exists;
    $currentSlot = (string) old('slot', $block->slot->value);
    $currentKinds = (array) old('document_kinds', $block->document_kinds);
    $texts = (array) old('texts', $block->texts);
    $slotArgs = static fn (array $values): string => implode(', ', array_map(static fn (string $value): string => "'" . $value . "'", $values));
    $values = static fn (array $slots): array => array_map(static fn (\App\Enums\Invoicing\TextBlockSlot $slot): string => $slot->value, $slots);
@endphp
<x-modal
    :title="$isEdit ? __('textblocks.action.edit') : __('textblocks.action.new')"
    :eyebrow="__('textblocks.title.index')"
    icon="text_snippet"
    tone="primary"
    size="wide"
    :action="$isEdit ? route('admin.text-blocks.update', $block) : route('admin.text-blocks.store')"
    :method="$isEdit ? 'PATCH' : 'POST'"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('textblocks.action.submit')">

    <div class="space-y-4" x-data="reveal(@js($currentSlot))">
        <div class="grid gap-4 md:grid-cols-2">
            <x-input-field name="name" :label="__('textblocks.field.name')" required maxlength="120" :value="old('name', $block->name)" />
            @if ($isEdit)
                <div class="fieldset">
                    <span class="fieldset-label">{{ __('textblocks.field.key') }}</span>
                    <code class="py-2 text-sm">{{ $block->key }}</code>
                </div>
            @else
                <x-input-field name="key" :label="__('textblocks.field.key')" maxlength="60" class="font-mono" :value="old('key')" :hint="__('textblocks.help.key')" />
            @endif
        </div>

        <x-select-field name="slot" :label="__('textblocks.field.slot')" required x-model="value">
            @foreach ($slots as $slot)
                <option value="{{ $slot->value }}" @selected($currentSlot === $slot->value)>{{ $slot->label() }}</option>
            @endforeach
        </x-select-field>

        <fieldset class="fieldset">
            <legend class="fieldset-label">{{ __('textblocks.field.document_kinds') }} *</legend>
            <div class="grid gap-x-4 gap-y-1 sm:grid-cols-2">
                @foreach ($documents as $document)
                    @php $args = $slotArgs($values($document->slots())); @endphp
                    <label class="label cursor-pointer justify-start gap-2" x-show="isAny({{ $args }})">
                        <input type="checkbox" name="document_kinds[]" value="{{ $document->value }}" class="checkbox checkbox-sm"
                               x-bind:disabled="isNone({{ $args }})" @checked(in_array($document->value, $currentKinds, true))>
                        <span class="label-text">{{ $document->label() }}</span>
                    </label>
                @endforeach
            </div>
            @error('document_kinds')<p class="text-sm text-error">{{ $message }}</p>@enderror
        </fieldset>

        <p class="text-xs text-muted">{{ __('textblocks.help.texts', ['language' => \App\Support\Locales::native($organizationLocale)]) }}</p>
        @error('texts')<p class="text-sm text-error">{{ $message }}</p>@enderror
        @foreach ($locales as $locale)
            <x-textarea-field :name="'texts[' . $locale . ']'" :id="'text-block-' . $locale" :error="'texts.' . $locale" rows="4" maxlength="5000"
                              :label="__('textblocks.field.text', ['language' => \App\Support\Locales::native($locale)])"
                              :value="$texts[$locale] ?? ''" />
        @endforeach

        <details class="text-sm">
            <summary class="cursor-pointer text-muted">{{ __('textblocks.help.placeholders') }}</summary>
            <p class="mt-2 text-xs text-muted">{{ __('textblocks.help.placeholders_mail') }}</p>
            @foreach ($documents as $document)
                <div class="mt-3" x-show="isAny({{ $slotArgs($values($document->slots())) }})">
                    <p class="font-medium">{{ $document->label() }}</p>
                    <ul class="mt-1 grid gap-x-4 gap-y-1 sm:grid-cols-2">
                        @foreach (\App\Services\Invoicing\TextBlocks\TextPlaceholders::available($document) as $name => $label)
                            <li><code>&#123;&#123;{{ $name }}&#125;&#125;</code> – {{ $label }}</li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </details>

        <div class="grid gap-4 md:grid-cols-2">
            <div x-show="isAny({{ $slotArgs($values(\App\Enums\Invoicing\TextBlockDocument::Dunning->slots())) }})">
                <x-select-field name="dunning_level" :label="__('textblocks.field.dunning_level')" :hint="__('textblocks.help.dunning_level')">
                    <option value="">{{ __('textblocks.field.dunning_level_all') }}</option>
                    @foreach ([1, 2, 3] as $level)
                        <option value="{{ $level }}" @selected((string) old('dunning_level', $block->dunning_level) === (string) $level)>{{ $level }}</option>
                    @endforeach
                </x-select-field>
            </div>
            <x-input-field name="sort_order" type="number" min="0" max="999" :label="__('textblocks.field.sort_order')" :value="old('sort_order', $block->sort_order ?? 0)" />
        </div>

        <div class="flex flex-wrap gap-x-6 gap-y-2">
            <label class="label cursor-pointer justify-start gap-2" x-show="isNot('line')">
                <input type="hidden" name="is_default" value="0">
                <input type="checkbox" name="is_default" value="1" class="checkbox checkbox-sm" aria-describedby="text-block-default-hint" @checked((bool) old('is_default', $block->is_default))>
                <span class="label-text">{{ __('textblocks.field.is_default') }}</span>
            </label>
            <label class="label cursor-pointer justify-start gap-2">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" class="checkbox checkbox-sm" @checked((bool) old('is_active', $block->is_active))>
                <span class="label-text">{{ __('textblocks.field.is_active') }}</span>
            </label>
        </div>
        <p id="text-block-default-hint" class="text-xs text-muted" x-show="isNot('line')">{{ __('textblocks.help.is_default') }}</p>
    </div>
</x-modal>
