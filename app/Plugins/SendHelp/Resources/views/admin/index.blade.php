{{--
  Created on   : Tue Dec 29 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : index.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  SendHelp-Abgleich: was der Lauf tut, was der letzte gebracht hat, und der
  Knopf, ihn sofort anzustoßen. Vom Controller: $configured, $parts (Teil →
  eingeschaltet), $linkedCustomers, $inboxOpenCount, $result (letzter Lauf
  dieser Sitzung oder null).
--}}

@extends('layouts.app')
@section('title', __('SendHelp-Abgleich'))
@section('nav-title', __('SendHelp-Abgleich'))

@php
    $labels = [
        'customers' => [__('Kundendaten nach SendHelp'), __('Name, Ansprechpartner, Telefon, E-Mail und Anschrift verknüpfter Kunden.')],
        'times' => [__('Zeiten aus SendHelp'), __('Werden Zeiteinträge im Projekt des Kunden; Unbekanntes steht im Eingang.')],
        'reports' => [__('Meldungen als Aufgaben'), __('Je offene Meldung eine Aufgabe, nur mit Eingang, Dringlichkeit und Verweis.')],
        'published' => [__('Termine nach SendHelp'), __('Termine, deren Verantwortlicher dort Betreuer ist. Private bleiben hier.')],
        'appointments' => [__('Termine aus SendHelp'), __('Kommen als Vorschlag in den Eingang und erst nach dem Annehmen in den Kalender.')],
    ];
    $counters = [
        'pushed' => __('übertragen'), 'unchanged' => __('unverändert'), 'unlinked' => __('nicht verknüpft'), 'failed' => __('fehlgeschlagen'),
        'created' => __('angelegt'), 'updated' => __('geändert'), 'removed' => __('entfernt'), 'unmatched' => __('ohne Projekt'),
        'unresolved_users' => __('ohne Benutzer'), 'conflicts' => __('Konflikte'), 'closed' => __('erledigt'), 'reopened' => __('wieder offen'),
        'published' => __('veröffentlicht'), 'deleted' => __('abgesagt'), 'proposals' => __('Vorschläge'),
    ];
@endphp

@section('content')
<x-index-page :subtitle="__('Zeiten, Kunden, Termine und Meldungen mit dem Supportdienst SendHelp abgleichen.')">

    <x-validation-errors first />

    <x-card>
        <h2 class="mb-2 font-['Space_Grotesk'] text-base font-semibold">{{ __('Jetzt abgleichen') }}</h2>
        @if ($configured)
            <p class="mb-3 text-sm text-muted">
                {{ __('Der Abgleich läuft alle 15 Minuten von selbst. Hier stoßen Sie ihn sofort an; er holt nur, was sich seit dem letzten Lauf geändert hat.') }}
            </p>
            <form method="POST" action="{{ route('admin.sendhelp.sync') }}">
                @csrf
                <x-icon-btn icon="sync" tone="primary" size="sm" type="submit" show-label>{{ __('Jetzt abgleichen') }}</x-icon-btn>
            </form>
        @else
            <div role="alert" class="alert alert-warning text-sm">{{ __('Adresse und Schlüssel von SendHelp fehlen noch.') }}</div>
        @endif
    </x-card>

    <x-card>
        <div class="mb-2 flex items-center justify-between">
            <h2 class="font-['Space_Grotesk'] text-base font-semibold">{{ __('Was abgeglichen wird') }}</h2>
            <x-icon-btn icon="settings" tone="outline" size="sm" :href="route('admin.plugins.edit', 'sendhelp')" show-label>{{ __('Einstellungen') }}</x-icon-btn>
        </div>
        <ul class="space-y-2 text-sm">
            @foreach ($labels as $part => [$title, $hint])
                <li class="flex flex-wrap items-baseline gap-x-2">
                    <x-status-badge :tone="$parts[$part] ? 'success' : 'ghost'" size="xs">{{ $parts[$part] ? __('an') : __('aus') }}</x-status-badge>
                    <span class="font-medium">{{ $title }}</span>
                    <span class="text-muted">{{ $hint }}</span>
                    @if (is_array($result) && isset($result[$part]))
                        <span class="basis-full text-muted">
                            {{ __('Letzter Lauf:') }}
                            {{ collect($result[$part])->except('error')->filter(fn ($count) => (int) $count > 0)->map(fn ($count, $key) => $count . ' ' . ($counters[$key] ?? $key))->implode(', ') ?: __('nichts Neues') }}
                        </span>
                    @endif
                </li>
            @endforeach
        </ul>
        <p class="mt-3 text-sm text-muted">{{ __('Verknüpfte Kunden: :n', ['n' => $linkedCustomers]) }}</p>
    </x-card>

    <x-card>
        <div class="flex items-center justify-between">
            <div>
                <h2 class="font-['Space_Grotesk'] text-base font-semibold">{{ __('Integrations-Eingang') }}</h2>
                <p class="text-sm text-muted">{{ __('Offene Fälle aus SendHelp (Zuordnungen, Terminvorschläge, Konflikte): :n', ['n' => $inboxOpenCount]) }}</p>
            </div>
            <x-icon-btn icon="inbox" tone="outline" size="sm" :href="route('admin.integration.inbox')" show-label>{{ __('Zur Inbox') }}</x-icon-btn>
        </div>
    </x-card>
</x-index-page>
@endsection
