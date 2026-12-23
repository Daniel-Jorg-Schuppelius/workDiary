{{--
  Created on   : Mon Dec 21 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : instructions.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Anweisungsbibliothek (Feature 025, MVP-2076): Anweisungen je Fähigkeit, freigegebene Fassung und offener Entwurf. --}}
@extends('layouts.app')
@section('title', __('ai_instructions.title') . ' — ' . config('app.name', 'WorkDiary'))
@section('nav-title', __('ai_instructions.title'))

@section('content')
<x-index-page :subtitle="__('ai_instructions.subtitle')">
    <x-slot:actions>
        @if ($canManage)
            <x-icon-btn icon="add" tone="primary" size="sm" data-entry-modal-trigger
                        :href="route('admin.ai.instructions.create')" show-label>{{ __('ai_instructions.action.new') }}</x-icon-btn>
        @endif
    </x-slot:actions>

    @include('admin.ai._tabs')

    <div class="alert bg-info/10 border-info/30 text-sm text-base-content" role="note">
        <x-icon name="rule" />
        <span>{{ __('ai_instructions.notice') }}</span>
    </div>

    <x-table :caption="__('ai_instructions.title')">
        <x-slot:head>
            <tr>
                <x-table.th>{{ __('ai_instructions.field.capability') }}</x-table.th>
                <x-table.th>{{ __('ai_instructions.field.purpose') }}</x-table.th>
                <x-table.th>{{ __('ai_instructions.field.in_use') }}</x-table.th>
                <x-table.th>{{ __('ai_instructions.field.draft') }}</x-table.th>
                <th></th>
            </tr>
        </x-slot:head>
        @forelse ($instructions as $instruction)
            @php
                $approved = $instruction->approvedVersion;
                $draft = $instruction->draftVersion;
                $ownDraft = $draft !== null && $draft->isWrittenBy($viewer);
            @endphp
            <tr data-instruction="{{ $instruction->sqid }}">
                <td>
                    <div class="whitespace-nowrap">{{ $instruction->capability->label() }}</div>
                    <div class="text-xs text-muted">{{ implode(' · ', array_map(\App\Services\Ai\Dto\AiCapability::labelFor(...), $instruction->capability->capabilityKeys())) }}</div>
                </td>
                <td>
                    <span class="font-medium">{{ $instruction->purpose }}</span>
                    @if ($instruction->is_default && $approved !== null)
                        <x-status-badge tone="primary" size="sm">{{ __('ai_instructions.default') }}</x-status-badge>
                    @endif
                </td>
                <td class="text-sm">
                    @if ($approved !== null)
                        <div>{{ __('ai_instructions.version_no', ['version' => $approved->version_no]) }}</div>
                        <div class="text-xs text-muted">{{ __('ai_instructions.approved_by', ['name' => $approved->approver?->name ?? '—', 'date' => $approved->approved_at?->orgTz()->fdate() ?? '—']) }}</div>
                    @else
                        <span class="text-muted">{{ __('ai_instructions.none_approved') }}</span>
                    @endif
                </td>
                <td class="text-sm">
                    @if ($draft !== null)
                        <div>{{ __('ai_instructions.version_no', ['version' => $draft->version_no]) }}
                            <x-status-badge :tone="$draft->status->tone()" size="sm">{{ $draft->status->label() }}</x-status-badge>
                        </div>
                        <div class="text-xs text-muted">{{ __('ai_instructions.written_by', ['name' => $draft->editor?->name ?? $draft->author?->name ?? '—']) }}</div>
                    @else
                        <span class="text-muted">—</span>
                    @endif
                </td>
                <td class="text-right whitespace-nowrap">
                    <x-icon-btn icon="history" size="xs" data-entry-modal-trigger :href="route('admin.ai.instructions.versions', $instruction)"
                                :title="__('ai_instructions.action.versions')" />
                    @if ($canManage)
                        <x-icon-btn icon="edit" size="xs" data-entry-modal-trigger :href="route('admin.ai.instructions.edit', $instruction)"
                                    :title="$draft !== null ? __('ai_instructions.action.edit_draft') : __('ai_instructions.action.new_version')" />
                    @endif
                    @if ($draft !== null && $canApprove)
                        @if ($ownDraft)
                            <x-icon-btn icon="verified" size="xs" disabled :title="__('ai_instructions.error.own_version')" />
                        @else
                            <x-action-form :action="route('admin.ai.instructions.approve', $draft)"
                                           :confirm="__('ai_instructions.confirm.approve')" confirm-icon="verified">
                                <x-icon-btn icon="verified" tone="success" size="xs" type="submit" :title="__('ai_instructions.action.approve')" />
                            </x-action-form>
                        @endif
                    @endif
                    @if ($draft !== null && ($canManage || $canApprove))
                        <x-action-form :action="route('admin.ai.instructions.discard', $draft)"
                                       :confirm="__('ai_instructions.confirm.discard')" confirm-tone="error">
                            <x-icon-btn icon="delete_sweep" size="xs" type="submit" :title="__('ai_instructions.action.discard')" />
                        </x-action-form>
                    @endif
                    @if ($approved !== null && ! $instruction->is_default && ($canManage || $canApprove))
                        <x-action-form :action="route('admin.ai.instructions.default', $instruction)">
                            <x-icon-btn icon="star" size="xs" type="submit" :title="__('ai_instructions.action.make_default')" />
                        </x-action-form>
                    @endif
                    @if ($approved !== null && ($canManage || $canApprove))
                        <x-action-form :action="route('admin.ai.instructions.withdraw', $instruction)"
                                       :confirm="__('ai_instructions.confirm.withdraw')" confirm-tone="error">
                            <x-icon-btn icon="block" tone="error" size="xs" type="submit" :title="__('ai_instructions.action.withdraw')" />
                        </x-action-form>
                    @endif
                </td>
            </tr>
        @empty
            <x-table.empty :colspan="5" :title="__('ai_instructions.empty')" compact />
        @endforelse
    </x-table>
</x-index-page>
@endsection
