{{--
  Created on   : Wed Jul 08 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _quick_book.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{--
  Quick-Buchung offener Zeitblöcke (MVP-015, Rang 37).

  Je offenem Block ein eigenständiges Formular → funktioniert OHNE JS
  (Projekt wählen, „Buchen" → Server-Redirect). Mit JS zusätzlich: Block auf
  ein Projekt-Ziel ziehen (Maus an der ganzen Zeile, Finger und Stift am Griff)
  bzw. Ctrl/Cmd+Enter = buchen + weiter (resources/js/quick-book.js).
  Erwartet: $openBlocks, $quickBookProjects, $quickBookTargets (Top 10 als
  Zug-Ziele), $quickBookRecent, $fmt.
--}}
@if (! empty($openBlocks) && $quickBookProjects->isNotEmpty())
    <x-card as="section" data-qb-panel data-qb-url="{{ route('today.quick-book') }}">
        <header class="mb-2 flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-['Space_Grotesk'] text-sm font-semibold">{{ __('Quick-Buchung') }}</h2>
            <span class="text-xs text-muted">{{ __('Offenen Block auf ein Projekt ziehen oder unten wählen.') }}</span>
        </header>

        {{-- Drag-Ziele: bewusst nur die Top 10 (zuletzt genutzte zuerst) — alle
             aktiven Projekte als Chips werden bei vielen Projekten zur Wand;
             die Langliste deckt das Dropdown je Block ab. --}}
        <div class="mb-3 flex flex-wrap gap-2">
            @foreach ($quickBookTargets as $p)
                <span data-qb-target data-project="{{ $p->sqid }}"
                      class="qb-target inline-flex items-center gap-1 rounded-box border border-dashed border-base-300 bg-base-200/60 px-3 py-1 text-xs">
                    <x-icon name="folder" class="text-sm" />{{ $p->name }}
                    @if ($p->customer)
                        <span class="text-muted">· {{ $p->customer->name }}</span>
                    @endif
                </span>
            @endforeach
            @if ($quickBookProjects->count() > $quickBookTargets->count())
                <span class="inline-flex items-center px-1 py-1 text-xs text-muted">
                    {{ __('+ :count weitere im Dropdown', ['count' => $quickBookProjects->count() - $quickBookTargets->count()]) }}
                </span>
            @endif
        </div>

        <ul class="space-y-2">
            @foreach ($openBlocks as $block)
                <li data-qb-block
                    data-started-at="{{ $block['started_at']->toIso8601String() }}"
                    data-ended-at="{{ $block['ended_at']->toIso8601String() }}"
                    data-minutes="{{ $block['minutes'] }}"
                    class="flex flex-wrap items-center gap-2 rounded-box bg-base-200/70 px-3 py-2">
                    {{-- Polster ohne Platzbedarf: größere Trefferfläche für den Finger. --}}
                    <x-icon name="drag_indicator" data-qb-handle class="-m-1 cursor-grab touch-none p-1 text-muted" />
                    <span class="tabular-nums text-sm font-medium">
                        {{ $block['started_at']->ftime() }}–{{ $block['ended_at']->ftime() }}
                        <span class="text-muted">({{ $fmt($block['minutes']) }})</span>
                    </span>
                    {{-- Vorschlag (MVP-923): nur vorbelegt, gebucht wird erst per Klick. --}}
                    @if (($block['project'] ?? null) !== null)
                        <x-status-badge tone="info" outline title="{{ $block['hint'] ?? '' }}">
                            {{ __('time_entry.suggestion.source.' . $block['source'], ['title' => \Illuminate\Support\Str::limit((string) ($block['hint'] ?? ''), 40)]) }}
                        </x-status-badge>
                    @endif
                    <form method="POST" action="{{ route('today.quick-book') }}" class="qb-form ml-auto flex items-center gap-2">
                        @csrf
                        <input type="hidden" name="started_at" value="{{ $block['started_at']->toIso8601String() }}">
                        <input type="hidden" name="ended_at" value="{{ $block['ended_at']->toIso8601String() }}">
                        <label class="sr-only" for="qb-project-{{ $loop->index }}">{{ __('Projekt') }}</label>
                        {{-- x-project-options: „Zuletzt verwendet" zuerst, danach
                             Kunden-Optgroups; das Suchfeld filtert die Optionen
                             live (app.js data-select-search). --}}
                        <input type="search" data-select-search="qb-project-{{ $loop->index }}" autocomplete="off"
                               class="input input-sm input-bordered w-28"
                               placeholder="{{ __('Suchen…') }}" aria-label="{{ __('Projekt suchen…') }}">
                        <select id="qb-project-{{ $loop->index }}" name="project" required
                                class="select select-sm select-bordered w-64 max-w-full">
                            <option value="">{{ __('— Projekt —') }}</option>
                            <x-project-options :projects="$quickBookProjects" :recent="$quickBookRecent" :selected="($block['project'] ?? null)?->sqid ?? ''" />
                        </select>
                        <x-button type="submit">{{ __('Buchen') }}</x-button>
                    </form>
                </li>
            @endforeach
        </ul>

        @php
            $suggested = array_values(array_filter($openBlocks, static fn (array $b): bool => ($b['project'] ?? null) !== null));
        @endphp
        @if (count($suggested) > 1)
            {{-- Sammelübernahme (MVP-923): bucht genau die angezeigten Vorschläge. --}}
            <form method="POST" action="{{ route('today.quick-book-all') }}" class="mt-3 flex justify-end">
                @csrf
                <input type="hidden" name="date" value="{{ \App\Support\Tz::day($suggested[0]['started_at'])->toDateString() }}">
                @foreach ($suggested as $i => $b)
                    <input type="hidden" name="blocks[{{ $i }}][started_at]" value="{{ $b['started_at']->toIso8601String() }}">
                    <input type="hidden" name="blocks[{{ $i }}][ended_at]" value="{{ $b['ended_at']->toIso8601String() }}">
                    <input type="hidden" name="blocks[{{ $i }}][project]" value="{{ $b['project']->sqid }}">
                @endforeach
                <x-button type="submit" size="sm" icon="done_all">{{ trans_choice('time_entry.suggestion.book_all', count($suggested)) }}</x-button>
            </form>
        @endif
    </x-card>
@endif
