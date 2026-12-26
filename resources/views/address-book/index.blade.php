{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : index.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{--
  Adressbuch (Feature 209, MVP-2086): eigene und gemeinsame Kontakte.
  Variablen: $contacts (Paginator), $counts, $filters, $hasActiveFilters, $canManageExternal
--}}
@extends('layouts.app')
@section('title', __('address_book.title'))
@section('nav-title', __('address_book.title'))
@include('partials.page-fill')

@section('content')
<x-index-page overflow="clip" :subtitle="__('address_book.intro')">
    <x-slot:actions>
        <x-icon-btn icon="add" tone="primary" size="sm" data-entry-modal-trigger
                    :href="route('address-book.create')" show-label>{{ __('address_book.action.create') }}</x-icon-btn>
        <x-icon-btn icon="upload" size="sm" data-entry-modal-trigger placement="menu"
                    :href="route('address-book.import.create')" show-label>{{ __('address_book.action.import') }}</x-icon-btn>
        <x-action-menu icon="download" :label="__('address_book.action.export')" placement="menu">
            <x-icon-btn icon="contact_page" size="sm" :href="route('address-book.export', ['format' => 'vcf', 'book' => $filters['book']])" show-label>{{ __('address_book.export.vcf') }}</x-icon-btn>
            <x-icon-btn icon="table_view" size="sm" :href="route('address-book.export', ['format' => 'csv', 'book' => $filters['book']])" show-label>{{ __('address_book.export.csv') }}</x-icon-btn>
        </x-action-menu>
        @if ($canManageExternal)
            <x-icon-btn icon="engineering" size="sm" placement="menu"
                        :href="route('external-contacts.index')" show-label>{{ __('address_book.action.external') }}</x-icon-btn>
        @endif
    </x-slot:actions>

    {{-- Arbeitsplatz-Leiste des Mailclients (Feature 209, MVP-2083); leer ohne eigenes Postfach. --}}
    <x-mailclient.workspace-tabs />

    <x-filter-bar :action="route('address-book.index')" :reset="$hasActiveFilters ? route('address-book.index') : null">
        <x-filter-field :label="__('address_book.filter.search')" for="address-book-q" class="flex-1 min-w-60">
            <input id="address-book-q" type="search" name="q" value="{{ $filters['q'] }}"
                   placeholder="{{ __('address_book.filter.search_placeholder') }}"
                   class="input input-sm input-bordered w-full">
        </x-filter-field>
        <x-filter-field :label="__('address_book.filter.book')" for="address-book-book" class="min-w-48">
            <select id="address-book-book" name="book" class="select select-sm select-bordered w-full" data-autosubmit>
                @foreach (['all', 'personal', 'shared'] as $book)
                    <option value="{{ $book }}" @selected($filters['book'] === $book)>{{ __('address_book.book.' . $book) }} ({{ $counts[$book] }})</option>
                @endforeach
            </select>
        </x-filter-field>
    </x-filter-bar>

    <x-table scroll="flex" :pinRows="true">
        <x-slot:head>
            <tr>
                <th>{{ __('address_book.field.name') }}</th>
                <th>{{ __('address_book.field.company') }}</th>
                <th>{{ __('address_book.field.email') }}</th>
                <th>{{ __('address_book.field.phone') }}</th>
                <th>{{ __('address_book.field.book') }}</th>
                <th></th>
            </tr>
        </x-slot:head>
        @forelse ($contacts as $contact)
            <tr class="hover">
                <td>
                    <a href="{{ route('address-book.show', $contact) }}" data-entry-modal-trigger class="font-medium link-hover">{{ $contact->displayName() }}</a>
                    @if ($contact->job_title)
                        <span class="block text-xs text-muted">{{ $contact->job_title }}</span>
                    @endif
                </td>
                <td>{{ $contact->company }}</td>
                <td class="text-base-content/70">{{ $contact->email }}</td>
                <td class="text-base-content/70">{{ $contact->phone ?: $contact->mobile }}</td>
                <td>
                    @if ($contact->isPersonal())
                        <x-status-badge tone="ghost" outline>{{ __('address_book.book.personal') }}</x-status-badge>
                    @else
                        <x-status-badge tone="info">{{ __('address_book.book.shared') }}</x-status-badge>
                    @endif
                </td>
                <td class="text-right">
                    <div class="flex items-center justify-end gap-1">
                        @can('share', $contact)
                            <x-icon-btn icon="group_add" size="xs" data-entry-modal-trigger :label="__('address_book.action.share')"
                                        :href="route('address-book.share', $contact)" />
                        @endcan
                        @can('update', $contact)
                            <x-icon-btn icon="edit" size="xs" data-entry-modal-trigger :label="__('address_book.action.edit')"
                                        :href="route('address-book.edit', $contact)" />
                            <x-action-form :action="route('address-book.destroy', $contact)" method="DELETE"
                                           :confirm="__('address_book.confirm_delete')" confirm-icon="delete"
                                           confirm-tone="error" :confirm-label="__('address_book.action.delete')">
                                <x-icon-btn icon="delete" tone="error" type="submit" :label="__('address_book.action.delete')" />
                            </x-action-form>
                        @endcan
                    </div>
                </td>
            </tr>
        @empty
            <x-table.empty :colspan="6" icon="contacts" :title="__('address_book.empty')" compact />
        @endforelse
    </x-table>

    <x-pagination :paginator="$contacts" standing />
</x-index-page>
@endsection
