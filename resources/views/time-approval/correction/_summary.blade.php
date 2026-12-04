{{--
  Created on   : Sun Oct 04 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _summary.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Kopf und Positionen eines Korrekturantrags — eine Vorlage für die eigene
     Sicht und die Prüfung (Konsolidierungs-Audit 2026-10, k4-07). Die
     Aktionsleisten bleiben je Sicht. --}}
<div class="card bg-base-200">
    <div class="card-body space-y-2">
        <div class="flex items-center gap-3 flex-wrap">
            <x-status-badge :tone="$request->status->tone()" size="md">{{ $request->status->label() }}</x-status-badge>
            @if ($request->self_applied)
                {{-- Erklärt, warum ein Antrag ohne Prüfer genehmigt und angewendet ist. --}}
                <x-status-badge tone="warning" size="md">{{ __('selbst nachgetragen') }}</x-status-badge>
            @endif
            <span class="text-sm text-base-content/70">
                {{ __('Antragsteller:in') }}: {{ $request->requestedBy?->name }}
            </span>
            @if ($request->decided_at)
                <span class="text-sm text-base-content/70">
                    {{ __('Entschieden') }}: {{ $request->decided_at->fdatetime() }}
                    ({{ $request->decidedBy?->name }})
                </span>
            @endif
            @if ($request->applied_at)
                <span class="text-sm text-success">
                    {{ __('Angewendet') }}: {{ $request->applied_at->fdatetime() }}
                </span>
            @endif
        </div>
        <div>
            <div class="text-xs uppercase text-muted">{{ __('Begründung') }}</div>
            <div class="whitespace-pre-wrap">{{ $request->reason }}</div>
        </div>
        @if ($request->decision_note)
            <div>
                <div class="text-xs uppercase text-muted">{{ __('Entscheidungs-Notiz') }}</div>
                <div class="whitespace-pre-wrap">{{ $request->decision_note }}</div>
            </div>
        @endif
    </div>
</div>

<h3 class="text-base font-semibold mt-4">{{ __('time-correction.items.count', ['n' => $request->items->count()]) }}</h3>
@foreach ($request->items as $item)
    <div class="border border-base-300 rounded-md p-3 mb-2">
        <div class="text-xs text-muted">
            {{ \App\Support\EntityType::label($item->target_type) }} #{{ $item->target_id ?? '—' }} · {{ \App\Support\Trans::or('attendance.correction.action.' . $item->action, $item->action) }}
        </div>
        @php($rows = app(\App\Services\TimeApproval\TimeCorrectionItemRows::class)->for($item, $request->user))
        <div class="grid md:grid-cols-2 gap-3 mt-2">
            <div>
                <div class="text-xs uppercase text-error">{{ __('Vorher') }}</div>
                <ul class="bg-error/10 text-sm p-2 rounded space-y-1">
                    @forelse ($rows as $row)
                        <li class="flex gap-2"><span class="text-base-content/70 shrink-0">{{ $row['label'] }}:</span><span class="min-w-0 break-words">{{ $row['before'] }}</span></li>
                    @empty
                        <li>—</li>
                    @endforelse
                </ul>
            </div>
            <div>
                <div class="text-xs uppercase text-success">{{ __('Nachher') }}</div>
                <ul class="bg-success/10 text-sm p-2 rounded space-y-1">
                    @forelse ($rows as $row)
                        <li class="flex gap-2"><span class="text-base-content/70 shrink-0">{{ $row['label'] }}:</span><span @class(['min-w-0 break-words', 'font-semibold' => $row['changed']])>{{ $row['after'] }}</span></li>
                    @empty
                        <li>—</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
@endforeach
