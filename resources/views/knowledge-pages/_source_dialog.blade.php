{{--
  Created on   : Mon Dec 21 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _source_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  Fachquelle des Wissens-Radars anlegen bzw. bearbeiten (Feature 191,
  MVP-2078). Variablen: $source|null.
--}}
@php $isEdit = $source !== null; @endphp
<x-modal
    :title="$isEdit ? __('knowledge_pages.radar.source_edit') : __('knowledge_pages.radar.source_create')"
    :eyebrow="__('knowledge_pages.radar.sources_title')"
    icon="rss_feed"
    tone="primary"
    :action="$isEdit ? route('knowledge.sources.update', $source) : route('knowledge.sources.store')"
    :method="$isEdit ? 'PUT' : 'POST'"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('knowledge_pages.action.save')">
    <x-input-field name="publisher" :label="__('knowledge_pages.radar.publisher')" required maxlength="160" :value="old('publisher', $source?->publisher)" />
    <x-input-field name="feed_url" type="url" :label="__('knowledge_pages.radar.feed_url')" required maxlength="500"
                   :hint="__('knowledge_pages.radar.feed_url_hint')" :value="old('feed_url', $source?->feed_url)" />
    <x-textarea-field name="keywords" :label="__('knowledge_pages.radar.keywords')" rows="3" maxlength="3000"
                      :hint="__('knowledge_pages.radar.keywords_hint')" :value="old('keywords', implode(PHP_EOL, $source?->keywordList() ?? []))" />
    <x-checkbox-field name="is_active" :label="__('knowledge_pages.radar.is_active')" :checked="(bool) old('is_active', $source?->is_active ?? true)"
                      :hint="__('knowledge_pages.radar.is_active_hint')" />
</x-modal>
