{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : mail-tone.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  Ton-Ampel einer eingegangenen Mail (Feature 216): Stufe, ein Satz Begründung
  und die Herkunft (KI oder Stichwörter). :verdict oder :item (Inbox-Fall).
--}}
@props([
    'verdict' => null,
    'item' => null,
])

@php
    $verdict ??= \App\Services\Mail\Dto\MailToneVerdict::fromSnapshot($item !== null ? (array) ($item->remote_snapshot ?? []) : []);
@endphp

@if ($verdict !== null)
    <div {{ $attributes->merge(['class' => 'flex flex-wrap items-center gap-2 text-sm']) }} data-mail-tone="{{ $verdict->level->value }}">
        <x-status-badge :tone="$verdict->level->tone()" :icon="$verdict->level->icon()">{{ __('mail_tone.badge', ['level' => $verdict->level->label()]) }}</x-status-badge>
        @if ($verdict->reason !== null)
            <span>{{ $verdict->reason }}</span>
        @endif
        <span class="text-xs text-muted">{{ __('mail_tone.source.' . $verdict->source) }}</span>
    </div>
@endif
