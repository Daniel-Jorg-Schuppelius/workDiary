{{--
  Created on   : Mon Dec 21 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _instruction_versions.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Dialog: Fassungen einer Anweisung, neueste zuerst (MVP-2076). Nur lesend. --}}
<x-modal :title="$instruction->purpose" :eyebrow="__('ai_instructions.action.versions')" icon="history" tone="primary" size="wide">
    <div class="space-y-3">
        @foreach ($instruction->versions as $version)
            <section class="rounded-box border border-base-300 p-3" data-instruction-version="{{ $version->version_no }}">
                <header class="mb-2 flex flex-wrap items-center gap-2">
                    <span class="font-medium">{{ __('ai_instructions.version_no', ['version' => $version->version_no]) }}</span>
                    <x-status-badge :tone="$version->status->tone()" size="sm">{{ $version->status->label() }}</x-status-badge>
                </header>
                <p class="whitespace-pre-line text-sm">{{ $version->body }}</p>
                <x-detail-grid class="mt-2 text-xs">
                    <x-detail-grid.row :label="__('ai_instructions.field.author')" :value="$version->author?->name" />
                    @if ($version->updated_by !== null && (int) $version->updated_by !== (int) $version->created_by)
                        <x-detail-grid.row :label="__('ai_instructions.field.editor')" :value="$version->editor?->name" />
                    @endif
                    @if ($version->approved_at !== null)
                        <x-detail-grid.row :label="__('ai_instructions.field.approved')" :value="($version->approver?->name ?? '—') . ' · ' . $version->approved_at->fdatetime()" />
                    @endif
                    @if ($version->withdrawn_at !== null)
                        <x-detail-grid.row :label="__('ai_instructions.field.withdrawn')" :value="($version->withdrawer?->name ?? '—') . ' · ' . $version->withdrawn_at->fdatetime()" />
                    @endif
                </x-detail-grid>
            </section>
        @endforeach
    </div>
</x-modal>
