{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _briefing_dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Tagesdialog an Kunde und Lieferant (Feature 213, MVP-2054/2055): gültige Hinweise und, beim Kunden, „Neu seit
     letztem Öffnen“. Offene Stopp-Hinweise bestätigt der Dialog mit „Verstanden“; gesperrt wird nichts.
     Variablen: $party, $notices, $openStops, $acknowledged ("id:fassung" → Zeitpunkt), $report (SinceVisitReport|null). --}}
@php
    $params = \App\Services\Customer\Notices\PartyNotices::partyParams($party);
    $hasOpenStops = $openStops->isNotEmpty();
    $openIds = $openStops->modelKeys();
    $tone = $hasOpenStops ? 'error' : ($notices->first()?->level->tone() ?? 'primary');
@endphp

<x-modal
    :title="__('party_notice.briefing.title', ['party' => $party->name])"
    :eyebrow="__('party_notice.briefing.eyebrow')"
    :icon="$hasOpenStops ? 'block' : 'campaign'"
    :tone="in_array($tone, ['error', 'warning', 'info'], true) ? $tone : 'primary'"
    size="wide"
    :action="$hasOpenStops ? route('party-notices.acknowledge') : null"
    :submit-label="__('party_notice.action.acknowledge')"
    submit-class="btn-error"
    :form-data="['data-entry-form' => '', 'data-party-briefing' => '']">

    @if ($hasOpenStops)
        <input type="hidden" name="party_type" value="{{ $params['party_type'] }}">
        <input type="hidden" name="party" value="{{ $params['party'] }}">
    @endif

    @if ($notices->isNotEmpty())
        <section class="space-y-2" aria-label="{{ __('party_notice.briefing.notices') }}" data-party-briefing-notices>
            @foreach ($notices as $notice)
                @php($ackAt = $acknowledged[$notice->id . ':' . $notice->version] ?? null)
                <div class="alert alert-soft alert-{{ $notice->level->tone() }} items-start text-sm" data-party-notice="{{ $notice->level->value }}">
                    <x-icon :name="$notice->level->icon()" />
                    <div class="min-w-0 flex-1">
                        <p><strong>{{ $notice->level->label() }}</strong></p>
                        <p class="wrap-break-word whitespace-pre-line">{{ $notice->body }}</p>
                        <p class="text-xs opacity-75">
                            @if ($notice->valid_until !== null)
                                {{ __('party_notice.valid_until', ['date' => $notice->valid_until->fdate()]) }}
                            @endif
                            @if (in_array($notice->id, $openIds, true))
                                @if ($notice->valid_until !== null) · @endif
                                {{ __('party_notice.needs_acknowledgement') }}
                            @elseif ($ackAt !== null)
                                @if ($notice->valid_until !== null) · @endif
                                {{ __('party_notice.acknowledged_by_you', ['time' => \App\Support\CarbonFmt::ftime($ackAt)]) }}
                            @endif
                        </p>
                    </div>
                </div>
            @endforeach
        </section>
    @endif

    @if ($report !== null)
        <section class="mt-4 space-y-2" aria-label="{{ __('since_visit.title') }}" data-party-briefing-news>
            <h3 class="text-sm font-semibold">{{ __('since_visit.title') }}</h3>
            @include('since-visit._report', [
                'report' => $report,
                'inDialog' => true,
                'choiceUrl' => static fn (string $choice): string => route('party-notices.briefing', $params + ($choice === \App\Services\Timeline\SinceVisit\SinceLastVisit::CHOICE_VISIT ? [] : ['news_since' => $choice])),
            ])
        </section>
    @endif
</x-modal>
