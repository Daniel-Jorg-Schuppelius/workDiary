{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _category_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Kategorie anlegen oder ändern (MVP-2088). Die Art steht nur beim Anlegen zur Wahl und nur, wenn der Anbieter
     Kategorien führt; Anbieterkategorien behalten ihren Namen. Variablen: $account, $category (null = neu), $providerSync. --}}
@php
    /** @var \App\Models\MailClient\MailCategory|null $category */
    $isProvider = $category?->kind === \App\Enums\MailClient\MailCategoryKind::Provider;
    $kindValue = (string) old('kind', \App\Enums\MailClient\MailCategoryKind::Local->value);
@endphp
<x-modal
    :title="__('mailclient_organize.category.' . ($category === null ? 'create_title' : 'edit_title'))"
    :eyebrow="$account->name"
    icon="label"
    tone="primary"
    :action="$category === null ? route('mailclient.accounts.categories.store', $account) : route('mailclient.categories.update', $category)"
    :method="$category === null ? 'POST' : 'PUT'"
    :form-data="['data-entry-form' => '']"
    :submit-label="__('mailclient_organize.category.submit')"
>
    <x-form-group :legend="__('mailclient_organize.category.group')" icon="label" tone="primary">
        @if ($isProvider)
            <input type="hidden" name="name" value="{{ $category->name }}">
            <x-input-field name="name_display" :label="__('mailclient_organize.field.name')" :value="$category->name" disabled
                           :hint="__('mailclient_organize.category.provider_name_hint')" />
        @else
            <x-input-field name="name" :label="__('mailclient_organize.field.name')" :value="old('name', $category?->name)" required maxlength="255" />
        @endif
        <div class="fieldset">
            <label for="mail-category-color" class="fieldset-label">{{ __('mailclient_organize.field.color') }}</label>
            <input id="mail-category-color" type="color" name="color" value="{{ old('color', $category?->color ?? '#93c5fd') }}" class="input input-bordered h-10 w-24 p-1">
        </div>
        @if ($category === null && $providerSync)
            <x-select-field name="kind" :label="__('mailclient_organize.field.kind')" :hint="__('mailclient_organize.category.kind_hint')">
                @foreach (\App\Enums\MailClient\MailCategoryKind::cases() as $kind)
                    <option value="{{ $kind->value }}" @selected($kindValue === $kind->value)>{{ $kind->label() }}</option>
                @endforeach
            </x-select-field>
        @endif
    </x-form-group>
</x-modal>
