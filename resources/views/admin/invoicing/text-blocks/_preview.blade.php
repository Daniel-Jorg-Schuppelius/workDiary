{{--
  Created on   : Mon Dec 14 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _preview.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Vorschau eines Textbausteins mit Beispielwerten (Feature 186, MVP-2008). --}}
<x-modal :title="$block->name" :eyebrow="$block->slot->label()" icon="visibility" tone="info" size="wide">
    <div class="space-y-4">
        @foreach ($texts as $locale => $text)
            <section>
                <h3 class="text-sm font-medium">{{ \App\Support\Locales::native($locale) }}</h3>
                <p class="mt-1 whitespace-pre-line rounded-box border border-base-300 bg-base-200/40 p-3 text-sm" lang="{{ $locale }}">{{ $text }}</p>
                @if ($samples !== [])
                    <div class="mt-2 flex flex-wrap gap-2">
                        @foreach ($samples as $document)
                            <x-icon-btn icon="picture_as_pdf" size="xs" target="_blank" rel="noopener" show-label
                                        :href="route('admin.text-blocks.preview-pdf', ['textBlock' => $block, 'document' => $document->value, 'locale' => $locale])">{{ __('textblocks.action.preview_pdf', ['document' => $document->label()]) }}</x-icon-btn>
                        @endforeach
                    </div>
                @endif
            </section>
        @endforeach
    </div>
</x-modal>
