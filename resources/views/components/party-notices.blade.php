{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : party-notices.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  <x-party-notices :subject="$model" /> — Hinweise des Kunden bzw. Lieferanten
  (Feature 213, MVP-2054) als Banner auf der Partei und ihren Vorgängen.
  Stopp-Hinweise ohne heutige Bestätigung tragen „Verstanden“; an der Partei
  selbst stehen für die Pflege „Hinweis hinzufügen“ und die abgelaufenen.
  Ohne Leserecht oder ohne Hinweise (und ohne Pflege) kein Markup.
--}}
@props(['subject'])

@php
    $pnViewer = auth()->user();
    $pnService = app(\App\Services\Customer\Notices\PartyNotices::class);
    $pnParty = $pnViewer instanceof \App\Models\Platform\User ? $pnService->partyOf($subject) : null;
    $pnNotices = $pnParty !== null ? $pnService->activeFor($pnParty, $pnViewer) : collect();
    $pnOnParty = $pnParty !== null && $pnParty->is($subject);
    $pnCanManage = $pnOnParty && \Illuminate\Support\Facades\Gate::allows('create', [\App\Models\Customer\PartyNotice::class, $pnParty]);
    $pnExpired = $pnCanManage ? $pnService->expiredFor($pnParty)->count() : 0;
    $pnAcknowledged = $pnNotices->isNotEmpty() ? $pnService->acknowledgedToday($pnNotices, $pnViewer) : [];
    $pnOpenStops = $pnNotices->isNotEmpty() ? $pnService->unacknowledgedStops($pnNotices, $pnViewer)->modelKeys() : [];
    $pnParams = $pnParty !== null ? \App\Services\Customer\Notices\PartyNotices::partyParams($pnParty) : [];
@endphp

@if ($pnParty !== null && ($pnNotices->isNotEmpty() || $pnCanManage))
    <section class="space-y-2" aria-label="{{ __('party_notice.aria', ['party' => $pnParty->name]) }}" data-party-notices>
        @foreach ($pnNotices as $notice)
            @php($ackAt = $pnAcknowledged[$notice->id . ':' . $notice->version] ?? null)
            <div role="{{ $notice->level->requiresAcknowledgement() ? 'alert' : 'status' }}"
                 class="alert alert-soft alert-{{ $notice->level->tone() }} items-start text-sm"
                 data-party-notice="{{ $notice->level->value }}">
                <x-icon :name="$notice->level->icon()" />
                <div class="min-w-0 flex-1">
                    <p>
                        <strong>{{ $notice->level->label() }}</strong>
                        @unless ($pnOnParty)
                            · {{ $pnParty->name }}
                        @endunless
                    </p>
                    <p class="wrap-break-word whitespace-pre-line">{{ $notice->body }}</p>
                    <p class="text-xs opacity-75">
                        @if ($notice->valid_until !== null)
                            {{ __('party_notice.valid_until', ['date' => $notice->valid_until->fdate()]) }}
                        @endif
                        @if ($ackAt !== null)
                            @if ($notice->valid_until !== null) · @endif
                            {{ __('party_notice.acknowledged_by_you', ['time' => \App\Support\CarbonFmt::ftime($ackAt)]) }}
                        @endif
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-1">
                    @if (in_array($notice->id, $pnOpenStops, true))
                        <x-action-form :action="route('party-notices.acknowledge')">
                            <input type="hidden" name="party_type" value="{{ $pnParams['party_type'] }}">
                            <input type="hidden" name="party" value="{{ $pnParams['party'] }}">
                            <x-icon-btn icon="check" tone="error" size="sm" type="submit" show-label data-party-notice-ack>{{ __('party_notice.action.acknowledge') }}</x-icon-btn>
                        </x-action-form>
                    @endif
                    @if ($pnCanManage)
                        <x-icon-btn icon="edit" size="xs" data-entry-modal-trigger
                                    :href="route('party-notices.edit', $notice)"
                                    :label="__('party_notice.action.edit')" />
                    @endif
                </div>
            </div>
        @endforeach
        @if ($pnCanManage)
            <div class="flex flex-wrap items-center justify-end gap-2">
                @if ($pnExpired > 0)
                    <x-icon-btn icon="history" size="xs" data-entry-modal-trigger
                                :href="route('party-notices.expired', $pnParams)" show-label>{{ __('party_notice.action.expired', ['count' => $pnExpired]) }}</x-icon-btn>
                @endif
                <x-icon-btn icon="add_alert" size="xs" data-entry-modal-trigger
                            :href="route('party-notices.create', $pnParams)" show-label>{{ __('party_notice.action.create') }}</x-icon-btn>
            </div>
        @endif
    </section>
@endif
