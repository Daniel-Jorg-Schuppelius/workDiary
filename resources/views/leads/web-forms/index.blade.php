{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : index.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}

@extends('layouts.app')

@section('title', __('web_inquiry.admin.title'))
@section('nav-title', __('web_inquiry.admin.title'))
@include('partials.page-fill')

@section('content')
@php
    /** @var \Illuminate\Pagination\LengthAwarePaginator<int, \App\Models\Sales\WebInquiryForm> $forms */
@endphp
{{-- Anfrageformulare der Website (Feature 219, MVP-2074). --}}
<x-index-page overflow="clip" :subtitle="__('web_inquiry.admin.subtitle')" back-route="leads.index" :back-label="__('web_inquiry.admin.back')">
    <x-slot:actions>
        <x-icon-btn icon="add" size="sm" tone="primary" data-entry-modal-trigger :href="route('leads.web-forms.create')" show-label>{{ __('web_inquiry.admin.create') }}</x-icon-btn>
    </x-slot:actions>

    @if ($forms->isEmpty())
        <x-empty-state framed icon="contact_mail" :title="__('web_inquiry.admin.empty')" />
    @else
        <x-table scroll="flex" :pinRows="true">
            <x-slot:head>
                <tr>
                    <th>{{ __('web_inquiry.admin.field.name') }}</th>
                    <th>{{ __('web_inquiry.admin.field.team') }}</th>
                    <th class="text-right">{{ __('web_inquiry.admin.field.fields') }}</th>
                    <th class="text-right">{{ __('web_inquiry.admin.field.leads') }}</th>
                    <th>{{ __('web_inquiry.admin.field.embed') }}</th>
                    <th class="text-right">{{ __('Aktionen') }}</th>
                </tr>
            </x-slot:head>
            @foreach ($forms as $form)
                @php
                    $url = route('web-inquiry.show', ['key' => $form->public_key]);
                    $embed = '<iframe src="' . e($url) . '" title="' . e($form->name) . '" style="width:100%;min-height:720px;border:0" loading="lazy"></iframe>';
                @endphp
                <tr>
                    <td>
                        {{ $form->name }}
                        @unless ($form->is_active)
                            <x-status-badge size="sm" tone="ghost">{{ __('web_inquiry.admin.inactive') }}</x-status-badge>
                        @endunless
                    </td>
                    <td>{{ $form->team?->name ?? '—' }}</td>
                    <td class="text-right tabular-nums">{{ $form->fields->count() }}</td>
                    <td class="text-right tabular-nums">{{ $form->leads_count }}</td>
                    <td>
                        <div class="join">
                            <input type="text" readonly value="{{ $url }}" class="input input-bordered input-sm join-item w-64 font-mono text-xs"
                                   aria-label="{{ __('web_inquiry.admin.field.embed') }}">
                            <x-button tone="plain" size="sm" class="join-item" data-copy-text="{{ $url }}">{{ __('web_inquiry.admin.copy_link') }}</x-button>
                            <x-button tone="plain" size="sm" class="join-item" :data-copy-text="$embed">{{ __('web_inquiry.admin.copy_embed') }}</x-button>
                        </div>
                    </td>
                    <td class="text-right whitespace-nowrap">
                        <x-icon-btn icon="edit" size="xs" data-entry-modal-trigger :href="route('leads.web-forms.edit', $form)" :label="__('web_inquiry.admin.edit')" />
                        <x-action-form :action="route('leads.web-forms.destroy', $form)" method="DELETE"
                                       :confirm="__('web_inquiry.admin.confirm_delete', ['name' => $form->name])" confirm-icon="delete" confirm-tone="error">
                            <x-icon-btn icon="delete" size="xs" tone="ghost" type="submit" :label="__('web_inquiry.admin.delete')" />
                        </x-action-form>
                    </td>
                </tr>
            @endforeach
        </x-table>
        <x-pagination :paginator="$forms" standing />
    @endif
</x-index-page>
@endsection
