{{--
  Created on   : Mon Dec 21 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : readings_overdue.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  Überfällige Pflichtlektüre (Feature 191, MVP-2077): wer die freigegebene
  Fassung nach Ablauf der Frist noch nicht bestätigt hat — nur Seiten, deren
  Bestätigungen die Person verwalten darf. Offenes zeigt die Liste immer,
  unabhängig vom Zeitraum. Variablen: $rows.
--}}
@extends('layouts.app')

@section('title', __('knowledge_pages.reading.overdue_title'))
@section('nav-title', __('knowledge_pages.reading.overdue_title'))
@include('partials.page-fill')

@section('content')
<x-index-page overflow="clip" :subtitle="__('knowledge_pages.reading.overdue_subtitle')">
    <x-knowledge-tabs />
    @if ($rows === [])
        <x-empty-state framed icon="task_alt" :title="__('knowledge_pages.reading.overdue_empty')" />
    @else
        <x-table scroll="flex" :pinRows="true">
            <x-slot:head>
                <tr>
                    <th>{{ __('knowledge_pages.field.title') }}</th>
                    <th>{{ __('knowledge_pages.reading.person') }}</th>
                    <th>{{ __('knowledge_pages.reading.due_on') }}</th>
                    <th>{{ __('knowledge_pages.reading.state') }}</th>
                    <th class="w-px"></th>
                </tr>
            </x-slot:head>
            @foreach ($rows as $row)
                <tr class="hover">
                    <td class="font-medium"><a class="link link-hover" href="{{ route('knowledge.pages.show', $row['page']) }}">{{ $row['page']->title }}</a></td>
                    <td>{{ $row['user']->name }}</td>
                    <td class="text-sm text-error">{{ $row['due_on']->fdate() }}</td>
                    <td>
                        @if ($row['version'] !== null)
                            <x-status-badge tone="warning" size="sm">{{ __('knowledge_pages.reading.state_older', ['version' => $row['version']]) }}</x-status-badge>
                        @else
                            <x-status-badge tone="ghost" size="sm">{{ __('knowledge_pages.reading.state_open') }}</x-status-badge>
                        @endif
                    </td>
                    <td class="text-right">
                        <x-icon-btn icon="fact_check" tone="outline" size="xs" :href="route('knowledge.pages.readings', $row['page'])" :label="__('knowledge_pages.reading.confirmations')" />
                    </td>
                </tr>
            @endforeach
        </x-table>
    @endif
</x-index-page>
@endsection
