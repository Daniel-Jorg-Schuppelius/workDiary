{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _expired_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Abgelaufene Hinweise einer Partei, nur für die Pflege (Feature 213, MVP-2054). Variablen: $party, $notices. --}}
<x-modal :title="__('party_notice.expired.title')" :eyebrow="$party->name" icon="history" tone="ghost">
    <p class="mb-3 text-sm text-muted">{{ __('party_notice.expired.hint') }}</p>
    @if ($notices->isEmpty())
        <x-empty-state compact icon="history" :title="__('party_notice.expired.empty')" />
    @else
        <ul class="space-y-2" data-party-notices-expired>
            @foreach ($notices as $notice)
                <li class="flex items-start gap-3 rounded-box border border-base-300 px-3 py-2 text-sm">
                    <x-icon :name="$notice->level->icon()" class="text-{{ $notice->level->tone() }}" />
                    <div class="min-w-0 flex-1">
                        <p><strong>{{ $notice->level->label() }}</strong> · {{ __('party_notice.valid_until', ['date' => $notice->valid_until?->fdate() ?? '—']) }}</p>
                        <p class="wrap-break-word whitespace-pre-line">{{ $notice->body }}</p>
                    </div>
                    <x-icon-btn icon="edit" size="xs" data-entry-modal-trigger :href="route('party-notices.edit', $notice)" :label="__('party_notice.action.edit')" />
                </li>
            @endforeach
        </ul>
    @endif
</x-modal>
