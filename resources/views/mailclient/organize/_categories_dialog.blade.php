{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _categories_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Kategorien einer Nachricht wählen (MVP-2088). Der Dialog sendet immer die volle Auswahl; Anbieterkategorien
     gehen erst zum Anbieter und gelten, wenn er sie übernimmt. Variablen: $message, $account, $categories, $assigned. --}}
@php
    $selected = array_map('strval', (array) old('categories', array_map(
        static fn (int $id): string => (string) $categories->firstWhere('id', $id)?->sqid,
        $assigned,
    )));
@endphp
<x-modal
    :title="__('mailclient_organize.assign.title')"
    :eyebrow="$account->name"
    icon="label"
    tone="primary"
    :action="route('mailclient.messages.categories.update', $message)"
    method="POST"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('mailclient_organize.assign.submit')"
>
    <x-form-group :legend="__('mailclient_organize.assign.group')" :description="__('mailclient_organize.assign.hint')" icon="label" tone="primary">
        @forelse ($categories as $category)
            <x-checkbox-field name="categories[]" :id="'mail-category-' . $category->sqid" :value="$category->sqid"
                              :toggle="false" :with-hidden="false" :checked="in_array($category->sqid, $selected, true)">
                <span class="inline-flex items-center gap-2">
                    @include('mailclient.organize._badge', ['category' => $category])
                    <span class="text-xs text-muted">{{ $category->kind->label() }}</span>
                </span>
            </x-checkbox-field>
        @empty
            <x-empty-state compact icon="label" :title="__('mailclient_organize.assign.empty')" />
        @endforelse
        <a class="link link-hover text-sm" href="{{ route('mailclient.accounts.categories.index', $account) }}">{{ __('mailclient_organize.action.manage') }}</a>
    </x-form-group>
</x-modal>
