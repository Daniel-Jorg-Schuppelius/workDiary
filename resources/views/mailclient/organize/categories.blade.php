{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : categories.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}

{{-- Kategorien eines Postfachs (MVP-2088). Variablen: $account, $categories, $usage (Kategorie → Zuordnungen),
     $canEdit (Recht „Bearbeiten“), $providerSync (Anbieter führt Kategorien an der Nachricht). --}}

@extends('layouts.app')

@section('title', __('mailclient_organize.categories.title') . ' · ' . $account->name)
@section('nav-title', __('mailclient_organize.categories.title'))
@include('partials.page-fill')

@section('content')
<x-index-page overflow="clip" :subtitle="$account->name . ' · ' . $account->email_address" back-route="mailclient.index" :back-label="__('mailclient_organize.categories.back')">
    @if ($canEdit)
        <x-slot:actions>
            <x-icon-btn icon="new_label" tone="primary" size="sm" placement="bar" show-label data-entry-modal-trigger
                        :href="route('mailclient.accounts.categories.create', $account)">{{ __('mailclient_organize.categories.action.add') }}</x-icon-btn>
        </x-slot:actions>
    @endif

    <div role="note" class="alert alert-info alert-soft">
        <x-icon name="info" />
        <span>{{ __('mailclient_organize.categories.hint.' . ($providerSync ? 'provider' : 'local')) }}</span>
    </div>
    @includeIf('mailclient.organize._outlook_colors', ['account' => $account, 'canEdit' => $canEdit, 'providerSync' => $providerSync])

    <x-table scroll="flex" :pinRows="true" :caption="__('mailclient_organize.categories.title')">
        <x-slot:head>
            <tr>
                <x-table.th>{{ __('mailclient_organize.categories.column.name') }}</x-table.th>
                <x-table.th>{{ __('mailclient_organize.categories.column.kind') }}</x-table.th>
                <x-table.th align="right">{{ __('mailclient_organize.categories.column.usage') }}</x-table.th>
                <x-table.th align="right"><span class="sr-only">{{ __('mailclient_organize.categories.column.actions') }}</span></x-table.th>
            </tr>
        </x-slot:head>
        @forelse ($categories as $category)
            <tr class="hover" data-mail-category-row="{{ $category->sqid }}">
                <td>@include('mailclient.organize._badge', ['category' => $category])</td>
                <td class="whitespace-nowrap">
                    <span class="inline-flex items-center gap-1"><x-icon :name="$category->kind->icon()" class="text-muted" />{{ $category->kind->label() }}</span>
                </td>
                <td class="text-right tabular-nums">
                    <a class="link link-hover" href="{{ route('mailclient.index', ['account' => $account->sqid, 'folder' => \App\Services\MailClient\Organize\MailListScope::ALL, 'category' => $category->sqid]) }}">{{ $usage[$category->id] ?? 0 }}</a>
                </td>
                <td class="text-right whitespace-nowrap">
                    @if ($canEdit)
                        <div class="flex items-center justify-end gap-1">
                            <x-icon-btn icon="edit" size="xs" data-entry-modal-trigger :href="route('mailclient.categories.edit', $category)"
                                        :label="__('mailclient_organize.categories.action.edit', ['name' => $category->name])" />
                            <x-action-form :action="route('mailclient.categories.destroy', $category)" method="DELETE"
                                           :confirm="__('mailclient_organize.categories.confirm.delete', ['name' => $category->name])" confirm-icon="delete" confirm-tone="error"
                                           :confirm-label="__('mailclient_organize.categories.action.delete_short')">
                                <x-icon-btn icon="delete" tone="error" size="xs" type="submit" :label="__('mailclient_organize.categories.action.delete', ['name' => $category->name])" />
                            </x-action-form>
                        </div>
                    @endif
                </td>
            </tr>
        @empty
            <x-table.empty icon="label_off" :colspan="4" :title="__('mailclient_organize.categories.empty.title')" :message="__('mailclient_organize.categories.empty.text')" />
        @endforelse
    </x-table>
</x-index-page>
@endsection
