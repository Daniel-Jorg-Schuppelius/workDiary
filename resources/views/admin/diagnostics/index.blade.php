{{--
  Created on   : Sun May 24 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : index.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@extends('layouts.app')

@section('title', __('Diagnose') . ' — ' . config('app.name', 'WorkDiary'))
@section('nav-title', __('Diagnose'))

@php
    /** @var \App\Services\Diagnostics\DiagnosticsReport $report */
    $statusToTone = [
        'ok' => 'success',
        'warn' => 'warning',
        'critical' => 'error',
        'unknown' => 'ghost',
    ];
    $statusToLabel = [
        'ok' => __('Ok'),
        'warn' => __('Warnung'),
        'critical' => __('Kritisch'),
        'unknown' => __('Unbekannt'),
    ];
    $sectionTitles = [
        'version' => __('Version'),
        'license' => __('Lizenz'),
        'modules' => __('Module'),
        'queue' => __('Queue'),
        'scheduler' => __('Scheduler'),
        'mail' => __('Mail'),
        'connections' => __('Integrationen'),
        'operations' => __('Betriebsaufgaben'),
        'storage' => __('Storage'),
        'backup' => __('Backupstatus'),
        'security' => __('Sicherheit'),
        'terminals' => __('Stempelterminals'),
        'ocr' => __('Texterkennung (OCR)'),
        'runtime' => __('PHP-Laufzeit'),
    ];
    $sectionIcons = [
        'version' => 'info',
        'license' => 'verified',
        'modules' => 'widgets',
        'queue' => 'queue',
        'scheduler' => 'schedule',
        'mail' => 'mail',
        'connections' => 'cable',
        'operations' => 'engineering',
        'storage' => 'sd_storage',
        'backup' => 'backup',
        'security' => 'security',
        'terminals' => 'point_of_sale',
        'ocr' => 'document_scanner',
        'runtime' => 'memory',
    ];
@endphp

@section('content')
<x-index-page
    :subtitle="__('Erzeugt: :at', ['at' => $report->generatedAt->orgTz()->translatedFormat('d.m.Y H:i:s')])"
    :badge="$statusToLabel[$report->overallStatus()->value] ?? null"
    :badge-tone="match ($report->overallStatus()->value) {
        'ok' => 'success', 'warn' => 'warning', 'critical' => 'error', default => 'ghost',
    }"
>
    <x-slot:actions>
        <x-button :href="route('admin.diagnostics.json')" tone="ghost" size="sm">{{ __('JSON') }}</x-button>
        @can(\App\Enums\User\Permission::PlatformDiagnosticsRunCheck->value)
            <form method="POST" action="{{ route('admin.diagnostics.test-mail') }}" data-diagnostics-test-mail>
                @csrf
                <x-button type="submit" tone="outline" size="sm">{{ __('Test-Mail senden') }}</x-button>
            </form>
        @endcan
    </x-slot:actions>

    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
        @foreach ($report->sections as $section)
            @php
                $sv = $section->status->value;
                $badgeTone = $statusToTone[$sv] ?? 'ghost';
                $label = $statusToLabel[$sv] ?? $sv;
                $title = $sectionTitles[$section->code] ?? $section->code;
                $icon = $sectionIcons[$section->code] ?? 'help';
            @endphp
            <x-card as="article" class="flex flex-col gap-3">
                <header class="flex items-start justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-2">
                        <x-icon :name="$icon" />
                        <h2 class="font-['Space_Grotesk'] text-base font-semibold text-base-content truncate">{{ $title }}</h2>
                    </div>
                    <x-status-badge :tone="$badgeTone" size="md" outline>{{ $label }}</x-status-badge>
                </header>

                @if (count($section->metrics) > 0)
                    <x-detail-grid layout="split" divided>
                        @foreach ($section->metrics as $key => $value)
                            <x-detail-grid.row :label="$key" class="text-right font-mono text-xs text-base-content/80 truncate">
                                @if ($value === null)
                                    <span class="italic text-muted">—</span>
                                @elseif (is_bool($value))
                                    {{ $value ? 'true' : 'false' }}
                                @else
                                    {{ (string) $value }}
                                @endif
                            </x-detail-grid.row>
                        @endforeach
                    </x-detail-grid>
                @endif

                @if (count($section->messages) > 0)
                    <ul class="space-y-1 text-xs text-base-content/70">
                        @foreach ($section->messages as $msg)
                            <li class="flex items-start gap-2">
                                <x-icon name="info" />
                                <span>{{ $msg }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif

                @if ($section->checkedAt)
                    <footer class="border-t border-base-200/70 pt-2 text-xs text-muted">
                        {{ __('Letzter Check: :at', ['at' => $section->checkedAt->orgTz()->translatedFormat('H:i:s')]) }}
                    </footer>
                @endif
            </x-card>
        @endforeach
    </div>

    {{-- Überwachungszugang (MVP-1618): Token im Header, Klartext nur einmal sichtbar. --}}
    <x-card as="section" class="flex flex-col gap-3">
        <header class="flex flex-wrap items-center gap-2">
            <x-icon name="key" />
            <h2 class="font-['Space_Grotesk'] text-base font-semibold">{{ __('diagnostics.token.heading') }}</h2>
            <x-icon-btn class="ml-auto" icon="add" tone="ghost" size="xs" data-entry-modal-trigger
                        :href="route('admin.diagnostics.tokens.create')" show-label>{{ __('diagnostics.token.create') }}</x-icon-btn>
        </header>
        <p class="text-sm text-muted">{{ __('diagnostics.token.intro', ['url' => route('api.monitoring.diagnostics')]) }}</p>

        @if (session('monitoring_token_plain'))
            <div role="alert" class="alert alert-warning text-sm">
                <x-icon name="warning" />
                <div class="min-w-0">
                    <p>{{ __('diagnostics.token.shown_once') }}</p>
                    <code class="mt-1 block break-all font-mono text-xs">{{ session('monitoring_token_plain') }}</code>
                </div>
            </div>
        @endif

        @if ($monitoringTokens->isEmpty())
            <x-empty-state icon="key" :message="__('diagnostics.token.empty')" compact />
        @else
            <x-table>
                <x-slot:head>
                    <tr>
                        <th>{{ __('diagnostics.token.name') }}</th>
                        <th>{{ __('diagnostics.token.hint') }}</th>
                        <th>{{ __('diagnostics.token.created_by') }}</th>
                        <th>{{ __('diagnostics.token.last_used') }}</th>
                        <th>{{ __('diagnostics.token.status') }}</th>
                        <th></th>
                    </tr>
                </x-slot:head>
                @foreach ($monitoringTokens as $token)
                    @php /** @var \App\Models\Diagnostics\MonitoringToken $token */ @endphp
                    <tr>
                        <td>{{ $token->name }}</td>
                        <td class="font-mono text-xs">{{ $token->token_hint }}…</td>
                        <td class="text-sm">{{ $token->creator?->name ?? '—' }} <span class="text-muted">{{ $token->created_at?->ftime() }}</span></td>
                        <td class="text-sm tabular-nums">{{ $token->last_used_at?->ftime() ?? '—' }}</td>
                        <td>
                            <x-status-badge size="xs" :tone="$token->isActive() ? 'success' : 'ghost'">
                                {{ $token->isActive() ? __('diagnostics.token.active') : __('diagnostics.token.revoked_state') }}
                            </x-status-badge>
                        </td>
                        <td class="text-right">
                            @if ($token->isActive())
                                <x-action-form :action="route('admin.diagnostics.tokens.revoke', $token)" method="DELETE"
                                               :confirm="__('diagnostics.token.revoke_confirm')" :confirm-label="__('diagnostics.token.revoke')">
                                    <x-icon-btn icon="block" tone="error" size="xs" type="submit" :label="__('diagnostics.token.revoke')" />
                                </x-action-form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-table>
        @endif
    </x-card>
</x-index-page>

{{-- Test-Mail per fetch abschicken (früher Inline-onsubmit; unter Nonce-CSP
     sind Inline-Event-Attribute blockiert). --}}
<script @cspNonce>
    document.addEventListener('submit', function (event) {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-diagnostics-test-mail')) return;
        event.preventDefault();
        const title = @js(__('Diagnose'));
        fetch(form.action, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                'Accept': 'application/json',
            },
            credentials: 'same-origin',
        })
            .then((r) => r.json())
            .then((p) => window.notifyAction(p.ok
                ? { tone: 'success', title: title, message: @js(__('Mail abgesetzt.')) }
                : { tone: 'error', title: title, message: @js(__('Fehler:')) + ' ' + (p.error || '?') }))
            .catch(() => window.notifyAction({ tone: 'error', title: title, message: @js(__('Fehler beim Senden.')) }));
    });
</script>
@endsection
