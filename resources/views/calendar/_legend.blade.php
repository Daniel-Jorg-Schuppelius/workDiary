{{--
  Created on   : Sun Dec 13 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _legend.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  Farblegende von Wochenansicht und Kalender.
  - $modules bool  Fristen der Module und Termine (nur Kalender)
  - $hours   bool  Arbeitszeit-Bänder (Vorgabe true; Monat und Liste haben keine)
--}}
<x-card padding="px-4 py-2" class="flex shrink-0 flex-wrap items-center gap-x-4 gap-y-1 text-xs text-base-content/70">
    @if ($hours ?? true)
        <span class="inline-flex items-center gap-2"><span class="wd-week-legend wd-week-band--core"></span>{{ __('Kernarbeitszeit') }}</span>
        <span class="inline-flex items-center gap-2"><span class="wd-week-legend wd-week-band--extended"></span>{{ __('Erweiterte Arbeitszeit') }}</span>
    @endif
    <span class="inline-flex items-center gap-2"><span class="wd-week-legend wd-week-shift"></span>{{ __('Bereitschaft') }}</span>
    <span class="inline-flex items-center gap-2"><span class="wd-week-legend wd-week-emergency"></span>{{ __('Notdienst') }}</span>
    <span class="inline-flex items-center gap-2"><span class="wd-week-legend wd-week-entry--open"></span>{{ __('Offen') }}</span>
    <span class="inline-flex items-center gap-2"><span class="wd-week-legend wd-week-entry--alert"></span>{{ __('Problem') }}</span>
    <span class="inline-flex items-center gap-2"><span class="wd-week-legend wd-week-entry--progress"></span>{{ __('Bestätigt') }}</span>
    <span class="inline-flex items-center gap-2"><span class="wd-week-legend wd-week-entry--done"></span>{{ __('Erledigt') }}</span>
    @if ($modules ?? false)
        <span class="inline-flex items-center gap-2"><span class="wd-week-legend wd-week-entry--deadline"></span>{{ __('Fristen') }}</span>
        {{-- Termine im Kalender (MVP-2084): eigene und aus freigegebenen Kalendern. --}}
        <span class="inline-flex items-center gap-2"><span class="inline-block h-3 w-3 rounded-sm border-l-[3px] border-primary bg-primary/20"></span>{{ __('calendar_sharing.legend.own') }}</span>
        <span class="inline-flex items-center gap-2"><span class="inline-block h-3 w-3 rounded-sm border-l-[3px] border-neutral bg-neutral/20"></span>{{ __('calendar_sharing.legend.shared') }}</span>
    @endif
</x-card>
