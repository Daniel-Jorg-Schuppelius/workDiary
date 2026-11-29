{{--
  Created on   : Sun Oct 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : rules.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Regeln des Rechnungseingangs (Feature 163, MVP-1208/1211): Absenderregeln und Posteingangsregeln. --}}
@extends('layouts.app')
@section('title', __('Regeln des Rechnungseingangs'))
@section('nav-title', __('Regeln des Rechnungseingangs'))
@include('partials.page-fill')

@section('content')
<x-index-page overflow="clip" back-route="finance.incoming-invoices.index"
              :subtitle="__('Absenderregeln ordnen künftige Mails eines Absenders einer Partei zu. Posteingangsregeln verwerfen, lehnen ab oder ordnen zu, sobald ein Beleg eingeht; die erste passende Regel gewinnt.')">
    <x-slot:actions>
        <x-icon-btn icon="crop_free" size="sm" :href="route('finance.incoming-invoices.templates.index')" show-label>{{ __('Belegvorlagen') }}</x-icon-btn>
        @if ($canEditAutomations)
            <x-icon-btn icon="tune" size="sm" :href="route('admin.automations.index')" show-label>{{ __('Automationsregeln bearbeiten') }}</x-icon-btn>
        @endif
    </x-slot:actions>
    @if ($parked !== [])
        {{-- Am Sammelkontakt geparkt (MVP-1225): nach Gegenpartei gruppiert, auf eine echte Partei umhängen. --}}
        <x-card :title="__('Am Sammelkontakt geparkt')" :subtitle="__('Belege am Sammellieferanten oder Sammelkunden. „Anlegen und umhängen“ nimmt eine bestehende Partei mit gleicher USt-IdNr. oder gleichem Namen, sonst entsteht sie aus dem ersten Beleg; bereits übergebene Belege bleiben.')">
            <ul class="divide-y divide-base-200 text-sm">
                @foreach ($parked as $group)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-1">
                        <span>
                            <strong>{{ $group['name'] ?? __('Ohne Namen') }}</strong>
                            @if ($group['vat_id'])<span class="text-xs text-muted"> · {{ $group['vat_id'] }}</span>@endif
                            <span class="text-xs text-muted"> · {{ $group['direction']->label() }} · {{ __(':open offen von :total', ['open' => $group['open'], 'total' => $group['total']]) }}</span>
                        </span>
                        <x-action-form :action="route('finance.incoming-invoices.rules.collective.promote')" :confirm="__('Partei anlegen bzw. übernehmen und die offenen Eingänge umhängen?')" class="inline">
                            <input type="hidden" name="direction" value="{{ $group['direction']->value }}">
                            <input type="hidden" name="key" value="{{ $group['key'] }}">
                            <x-button type="submit" size="xs" icon="move_up">{{ $group['existing'] !== null ? __('„:name“ zuordnen', ['name' => $group['existing']->name]) : __('Anlegen und umhängen') }}</x-button>
                        </x-action-form>
                    </li>
                @endforeach
            </ul>
        </x-card>
    @endif
    @if ($dismissedFileTotal > 0)
        {{-- Als „keine Rechnung“ gelöschte Dateien (MVP-1808): dieselbe Datei nimmt das Rechnungspostfach nicht wieder auf. --}}
        <x-card :title="__('Gelöschte Dateien')" :subtitle="__('Von Hand als „keine Rechnung“ gelöscht. Dieselbe Datei wird aus dem Rechnungspostfach nicht wieder aufgenommen; ein Upload von Hand lässt sie wieder zu.')">
            @if ($dismissedFiles->hasPages() || $dismissedFileSearch !== '')
                <form method="GET" action="{{ route('finance.incoming-invoices.rules') }}" class="mb-2 flex flex-wrap items-end gap-2">
                    <x-input-field name="file" :label="__('Dateiname enthält')" :value="$dismissedFileSearch" />
                    <x-button type="submit" size="sm" icon="search">{{ __('Suchen') }}</x-button>
                </form>
            @endif
            @if ($dismissedFileYears !== null)
                <p class="mb-2 text-xs text-muted">{{ trans_choice('incoming_pdf.dismissed_files.retention', $dismissedFileYears, ['count' => $dismissedFileYears]) }}</p>
            @endif
            <ul class="divide-y divide-base-200 text-sm">
                @forelse ($dismissedFiles as $file)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-1">
                        <span>
                            <strong>{{ $file->file_name ?? __('Ohne Namen') }}</strong>
                            <span class="text-xs text-muted"> · {{ $file->created_at?->fdatetime() }}@if ($file->creator) · {{ $file->creator->name }}@endif · {{ trans_choice(':count Treffer|:count Treffer', $file->hits, ['count' => $file->hits]) }}@if ($file->last_matched_at) ({{ $file->last_matched_at->fdatetime() }})@endif</span>
                        </span>
                        <x-action-form :action="route('finance.incoming-invoices.rules.files.destroy', $file)" method="DELETE" :confirm="__('Datei wieder zulassen? Sie wird beim nächsten Eingang wieder aufgenommen.')" class="inline">
                            <x-button type="submit" size="xs" icon="undo">{{ __('Wieder zulassen') }}</x-button>
                        </x-action-form>
                    </li>
                @empty
                    <li class="py-1 text-muted">{{ __('Keine Treffer.') }}</li>
                @endforelse
            </ul>
            <x-pagination :paginator="$dismissedFiles" :framed="false" />
        </x-card>
    @endif
    <x-table scroll="flex" :pinRows="true" :zebra="true">
        <x-slot:head>
            <tr>
                <th>{{ __('Art') }}</th>
                <th>{{ __('Merkmal') }}</th>
                <th>{{ __('Wirkung') }}</th>
                <th class="text-right">{{ __('Treffer') }}</th>
                <th>{{ __('Angelegt') }}</th>
                <th></th>
            </tr>
        </x-slot:head>
        @forelse ($senderRules->map(static fn ($rule) => ['kind' => 'sender', 'rule' => $rule])->concat($rules->map(static fn ($rule) => ['kind' => 'automation', 'rule' => $rule])) as $row)
            @php($rule = $row['rule'])
            <tr>
                <td class="whitespace-nowrap">
                    <x-status-badge tone="ghost">{{ $row['kind'] === 'sender' ? __('Absenderregel') : __('Posteingangsregel') }}</x-status-badge>
                    @if ($row['kind'] === 'automation' && ! $rule->is_active)
                        <x-status-badge tone="warning">{{ __('Inaktiv') }}</x-status-badge>
                    @endif
                </td>
                <td class="max-w-96 truncate">
                    @if ($row['kind'] === 'sender')
                        {{ $rule->email }} <span class="text-xs text-muted">· {{ $rule->direction->label() }}</span>
                    @else
                        {{ $describe->describeConditions($rule) }}
                    @endif
                </td>
                <td class="max-w-96 truncate">{{ $row['kind'] === 'sender' ? (($rule->supplier ?? $rule->customer)?->name ?? '—') : $describe->describeAction($rule) }}</td>
                <td class="whitespace-nowrap text-right tabular-nums text-sm">{{ $row['kind'] === 'sender' ? '—' : ($hits[$rule->id] ?? 0) }}</td>
                <td class="whitespace-nowrap tabular-nums text-sm">{{ $rule->created_at?->fdatetime() }}</td>
                <td class="whitespace-nowrap text-right">
                    @if ($row['kind'] === 'automation')
                        <x-action-form :action="route('finance.incoming-invoices.rules.automation.toggle', $rule)" class="inline">
                            <x-icon-btn :icon="$rule->is_active ? 'pause' : 'play_arrow'" size="xs" type="submit" :label="$rule->is_active ? __('Deaktivieren') : __('Aktivieren')" />
                        </x-action-form>
                    @endif
                    <x-action-form :action="route($row['kind'] === 'sender' ? 'finance.incoming-invoices.rules.sender.destroy' : 'finance.incoming-invoices.rules.automation.destroy', $rule)"
                                   method="DELETE" :confirm="__('Regel löschen?')" class="inline">
                        <x-icon-btn icon="delete" tone="error" size="xs" type="submit" :label="__('Regel löschen')" />
                    </x-action-form>
                </td>
            </tr>
        @empty
            <x-table.empty :colspan="6" icon="rule" :title="__('Keine Regeln.')" />
        @endforelse
    </x-table>
</x-index-page>
@endsection
