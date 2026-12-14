{{--
  Created on   : Mon Dec 14 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : index.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@extends('layouts.app')
@section('title', __('textblocks.title.index') . ' — ' . config('app.name', 'WorkDiary'))
@section('nav-title', __('textblocks.title.index'))
@include('partials.page-fill')

@section('content')
<x-index-page overflow="clip" :subtitle="__('textblocks.title.subtitle')">
    <x-slot:actions>
        <x-icon-btn icon="add" tone="primary" size="sm" data-entry-modal-trigger
                    :href="route('admin.text-blocks.create')" show-label>{{ __('textblocks.action.new') }}</x-icon-btn>
    </x-slot:actions>

    <x-filter-bar :action="route('admin.text-blocks.index')" :reset="route('admin.text-blocks.index')">
        <input type="search" name="q" value="{{ $q }}" maxlength="120" class="input input-sm input-bordered w-56 shrink-0"
               placeholder="{{ __('textblocks.search_placeholder') }}" aria-label="{{ __('textblocks.search_placeholder') }}">
        <select name="document" class="select select-sm select-bordered shrink-0" aria-label="{{ __('textblocks.field.document_kinds') }}">
            <option value="">{{ __('textblocks.all_documents') }}</option>
            @foreach (\App\Enums\Invoicing\TextBlockDocument::cases() as $case)
                <option value="{{ $case->value }}" @selected($document === $case)>{{ $case->label() }}</option>
            @endforeach
        </select>
        <select name="slot" class="select select-sm select-bordered shrink-0" aria-label="{{ __('textblocks.field.slot') }}">
            <option value="">{{ __('textblocks.all_slots') }}</option>
            @foreach (\App\Enums\Invoicing\TextBlockSlot::cases() as $case)
                <option value="{{ $case->value }}" @selected($slot === $case)>{{ $case->label() }}</option>
            @endforeach
        </select>
    </x-filter-bar>

    <div class="alert bg-info/10 border-info/30 text-sm text-base-content" role="note">
        <x-icon name="text_snippet" />
        <span>{{ __('textblocks.notice') }}</span>
    </div>

    <x-table scroll="flex" :pinRows="true" table-sort="server" :caption="__('textblocks.title.index')"
             :route="route('admin.text-blocks.index')" :current-sort="$sort" :current-dir="$dir"
             :sort-params="request()->except(['sort', 'dir', 'page'])">
        <x-slot:head>
            <tr>
                <x-table.th sort="name" default>{{ __('textblocks.field.name') }}</x-table.th>
                <x-table.th sort="slot">{{ __('textblocks.field.slot') }}</x-table.th>
                <x-table.th>{{ __('textblocks.field.document_kinds') }}</x-table.th>
                <x-table.th>{{ __('textblocks.field.languages') }}</x-table.th>
                <x-table.th sort="default">{{ __('textblocks.field.is_default') }}</x-table.th>
                <x-table.th sort="active">{{ __('textblocks.field.is_active') }}</x-table.th>
                <th></th>
            </tr>
        </x-slot:head>
        @forelse ($blocks as $block)
            <tr class="{{ $block->is_active ? '' : 'opacity-50' }}">
                <td>
                    {{ $block->name }}
                    <span class="block font-mono text-xs text-muted">{{ $block->key }}</span>
                </td>
                <td>{{ $block->slot->label() }}</td>
                <td>
                    {{ implode(', ', array_map(static fn ($kind): string => $kind->label(), $block->documents())) }}
                    @if ($block->dunning_level !== null)
                        <span class="text-xs text-muted">· {{ __('textblocks.field.dunning_level') }} {{ $block->dunning_level }}</span>
                    @endif
                </td>
                <td class="text-xs uppercase">{{ implode(' · ', array_keys($block->texts)) }}</td>
                <td>
                    @if ($block->is_default)
                        <x-status-badge tone="success" size="sm">{{ __('textblocks.field.is_default') }}</x-status-badge>
                    @endif
                </td>
                <td>{{ $block->is_active ? __('Ja') : __('Nein') }}</td>
                <td class="text-right whitespace-nowrap">
                    <x-icon-btn icon="visibility" size="xs" data-entry-modal-trigger
                                :href="route('admin.text-blocks.preview', $block)" :title="__('textblocks.action.preview')" />
                    <x-icon-btn icon="edit" size="xs" data-entry-modal-trigger
                                :href="route('admin.text-blocks.edit', $block)" :title="__('textblocks.action.edit')" />
                    <x-action-form :action="route('admin.text-blocks.toggle', $block)">
                        <x-icon-btn :icon="$block->is_active ? 'toggle_on' : 'toggle_off'" size="xs" type="submit"
                                    :title="$block->is_active ? __('textblocks.action.deactivate') : __('textblocks.action.activate')" />
                    </x-action-form>
                    <x-action-form :action="route('admin.text-blocks.destroy', $block)" method="DELETE"
                                   :confirm="__('textblocks.delete_confirm')" confirm-tone="error">
                        <x-icon-btn icon="delete" tone="error" size="xs" type="submit" :title="__('textblocks.action.delete')" />
                    </x-action-form>
                </td>
            </tr>
        @empty
            <x-table.empty icon="text_snippet" :colspan="7" :title="__('textblocks.empty')" :message="__('textblocks.empty_hint')" compact />
        @endforelse
    </x-table>

    <x-pagination :paginator="$blocks" standing />
</x-index-page>
@endsection
