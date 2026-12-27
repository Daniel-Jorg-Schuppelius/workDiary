{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _panel.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Einladung an der Mail (MVP-2085): Zeit, Organisator (mit Warnung, wenn der Absender ein anderer ist), Ort und
     Online-Besprechung, Pflicht- und optionale Teilnehmende, Räume mit Belegung, eigene Überschneidungen und die
     Antworten. Was die Mail am Kalender ändern darf, steht im Zustand. Ohne Einladung bleibt die Karte weg.
     Variable: $message. --}}
@php
    /** @var \App\Models\MailClient\MailMessage $message */
    $invViewer = auth()->user();
    $invPanel = $invViewer instanceof \App\Models\Platform\User
        ? app(\App\Services\MailClient\Invitations\MailInvitations::class)->panel($invViewer, $message)
        : null;
@endphp
@if ($invPanel !== null)
    @php
        /** @var \App\Services\MailClient\Invitations\Dto\MailInvitation $inv */
        $inv = $invPanel['invitation'];
        /** @var \App\Services\MailClient\Invitations\Dto\InvitationAssessment $invAssessment */
        $invAssessment = $invPanel['assessment'];
        $invState = $invAssessment->state;
        $invLink = $invAssessment->link();
        $invZone = \App\Support\Tz::current();
        $invWhen = null;
        if ($inv->start !== null) {
            $invLast = $inv->lastMoment() ?? $inv->start;
            $invWhen = $inv->allDay
                ? \App\Support\CarbonFmt::period($inv->start, $invLast)
                : \App\Support\CarbonFmt::fdatetime($inv->start, $invZone) . ' – ' . \App\Support\CarbonFmt::fdatetime($inv->end ?? $inv->start, $invZone);
        }
        $invMethod = match ($inv->method) {
            \App\Services\MailClient\Invitations\Dto\MailInvitation::METHOD_REQUEST => 'request',
            \App\Services\MailClient\Invitations\Dto\MailInvitation::METHOD_CANCEL => 'cancel',
            \App\Services\MailClient\Invitations\Dto\MailInvitation::METHOD_REPLY => 'reply',
            default => 'other',
        };
        $invTone = match ($invState) {
            \App\Services\MailClient\Invitations\InvitationState::Unverified => 'warning',
            \App\Services\MailClient\Invitations\InvitationState::Cancel => 'error',
            \App\Services\MailClient\Invitations\InvitationState::Update => 'info',
            default => 'ghost',
        };
        $invPeople = $inv->people();
        $invRequired = array_values(array_filter($invPeople, static fn ($a) => ! $a->isOptional()));
        $invOptional = array_values(array_filter($invPeople, static fn ($a) => $a->isOptional()));
        $invPartstat = static fn (string $p): string => __('mailclient_invitations.partstat.' . (in_array($p, ['NEEDS-ACTION', 'ACCEPTED', 'TENTATIVE', 'DECLINED', 'DELEGATED'], true) ? strtolower(str_replace('-', '_', $p)) : 'needs_action'));
        $invPartTone = static fn (string $p): string => match ($p) {
            'ACCEPTED' => 'success',
            'DECLINED' => 'error',
            'TENTATIVE' => 'warning',
            default => 'ghost',
        };
        $invMaxPeople = 12;
        $invButtons = ['accepted' => ['check_circle', 'success'], 'tentative' => ['help', 'warning'], 'declined' => ['cancel', 'error']];
        $invMatchedRooms = collect($invPanel['rooms'])->map(static fn (array $r): string => mb_strtolower((string) $r['room']->name))->all();
        $invUnmatchedRooms = array_values(array_filter($inv->rooms(), static fn ($r) => ! in_array(mb_strtolower($r->label()), $invMatchedRooms, true)));
    @endphp
    <x-card as="section" :title="__('mailclient_invitations.panel.title')" icon="event" data-mail-invitation-panel data-state="{{ $invState->value }}">
        <div class="space-y-3 text-sm">
            <div class="flex flex-wrap items-center gap-2">
                <x-status-badge :tone="$invTone" size="sm">{{ __('mailclient_invitations.panel.method.' . $invMethod) }}</x-status-badge>
                @if ($inv->summary !== '')
                    <span class="font-semibold">{{ $inv->summary }}</span>
                @endif
                @if ($inv->isSeries())
                    <x-status-badge tone="ghost" size="xs" outline icon="repeat">{{ __('mailclient_invitations.panel.series') }}</x-status-badge>
                @endif
                @if ($invLink !== null && $invState !== \App\Services\MailClient\Invitations\InvitationState::Unverified)
                    <x-status-badge tone="info" size="xs" data-mail-invitation-answered>{{ __('mailclient_invitations.panel.answered', ['response' => $invLink->response->label()]) }}</x-status-badge>
                @endif
            </div>

            <div role="{{ $invState === \App\Services\MailClient\Invitations\InvitationState::Unverified ? 'alert' : 'note' }}"
                 class="alert {{ $invState === \App\Services\MailClient\Invitations\InvitationState::Unverified ? 'alert-warning' : 'alert-info' }} alert-soft" data-mail-invitation-state>
                <x-icon :name="$invState === \App\Services\MailClient\Invitations\InvitationState::Unverified ? 'gpp_maybe' : 'info'" />
                <span>{{ __('mailclient_invitations.state.' . $invState->value) }}</span>
            </div>

            @if (! $invAssessment->senderIsOrganizer() && $invState !== \App\Services\MailClient\Invitations\InvitationState::Unverified)
                <div role="note" class="alert alert-warning alert-soft" data-mail-invitation-sender-mismatch>
                    <x-icon name="warning" />
                    <span>{{ __('mailclient_invitations.panel.sender_mismatch', ['sender' => $invAssessment->sender]) }}</span>
                </div>
            @endif

            <x-detail-grid>
                @if ($invWhen !== null)
                    <x-detail-grid.row :label="__('mailclient_invitations.panel.when')">
                        {{ $invWhen }}
                        @if ($inv->allDay)
                            <x-status-badge tone="ghost" size="xs" outline>{{ __('mailclient_invitations.panel.all_day') }}</x-status-badge>
                        @endif
                        @if ($inv->recurrenceId !== null)
                            <span class="block text-xs text-muted" data-mail-invitation-instance>{{ __('mailclient_invitations.panel.instance', ['date' => \App\Support\CarbonFmt::fdatetime($inv->recurrenceId, $invZone)]) }}</span>
                        @endif
                    </x-detail-grid.row>
                @endif
                @if ($inv->organizer !== '')
                    <x-detail-grid.row :label="__('mailclient_invitations.panel.organizer')"
                                       :value="$inv->organizerName !== null ? $inv->organizerName . ' <' . $inv->organizer . '>' : $inv->organizer" />
                @endif
                @if ($inv->location !== null)
                    <x-detail-grid.row :label="__('mailclient_invitations.panel.location')" :value="$inv->location" />
                @endif
                @if ($inv->onlineUrl !== null)
                    <x-detail-grid.row :label="__('mailclient_invitations.panel.online')">
                        <span data-mail-invitation-online="{{ $inv->onlineProvider }}">{{ __('mailclient_invitations.panel.provider.' . $inv->onlineProvider) }}</span>
                        <a href="{{ $inv->onlineUrl }}" target="_blank" rel="noopener noreferrer nofollow" class="link link-primary ms-2">{{ __('mailclient_invitations.panel.join') }}</a>
                    </x-detail-grid.row>
                @endif
                @if ($invState === \App\Services\MailClient\Invitations\InvitationState::Reply)
                    @foreach ($invPeople as $invPerson)
                        <x-detail-grid.row :label="__('mailclient_invitations.panel.reply_from', ['name' => $invPerson->label()])">
                            <x-status-badge :tone="$invPartTone($invPerson->partstat)" size="xs">{{ $invPartstat($invPerson->partstat) }}</x-status-badge>
                        </x-detail-grid.row>
                    @endforeach
                @else
                    @foreach (['required' => $invRequired, 'optional' => $invOptional] as $invGroup => $invList)
                        @if ($invList !== [])
                            <x-detail-grid.row :label="__('mailclient_invitations.panel.' . $invGroup)">
                                <ul class="flex flex-wrap gap-x-3 gap-y-1" data-mail-invitation-attendees="{{ $invGroup }}">
                                    @foreach (array_slice($invList, 0, $invMaxPeople) as $invPerson)
                                        <li class="inline-flex items-center gap-1">
                                            <span title="{{ $invPerson->address }}">{{ $invPerson->label() }}</span>
                                            <x-status-badge :tone="$invPartTone($invPerson->partstat)" size="xs">{{ $invPartstat($invPerson->partstat) }}</x-status-badge>
                                        </li>
                                    @endforeach
                                    @if (count($invList) > $invMaxPeople)
                                        <li class="text-muted">{{ __('mailclient_invitations.panel.more', ['count' => count($invList) - $invMaxPeople]) }}</li>
                                    @endif
                                </ul>
                            </x-detail-grid.row>
                        @endif
                    @endforeach
                @endif
                @if ($invPanel['rooms'] !== [] || $invUnmatchedRooms !== [])
                    <x-detail-grid.row :label="__('mailclient_invitations.panel.rooms')">
                        <ul class="space-y-1">
                            @foreach ($invPanel['rooms'] as $invRoom)
                                <li class="flex flex-wrap items-center gap-2" data-mail-invitation-room="{{ $invRoom['room']->sqid }}" data-busy="{{ $invRoom['busy'] }}">
                                    <span>{{ $invRoom['room']->name }}</span>
                                    @if ($invRoom['busy'] > 0)
                                        <x-status-badge tone="error" size="xs" icon="event_busy">{{ trans_choice('mailclient_invitations.panel.room_busy', $invRoom['busy'], ['count' => $invRoom['busy']]) }}</x-status-badge>
                                    @else
                                        <x-status-badge tone="success" size="xs">{{ __('mailclient_invitations.panel.room_free') }}</x-status-badge>
                                    @endif
                                </li>
                            @endforeach
                            @foreach ($invUnmatchedRooms as $invRoom)
                                <li class="flex flex-wrap items-center gap-2">
                                    <span>{{ $invRoom->label() }}</span>
                                    <span class="text-xs text-muted">{{ __('mailclient_invitations.panel.room_external') }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </x-detail-grid.row>
                @endif
                @if ($invPanel['own']->isNotEmpty())
                    <x-detail-grid.row :label="__('mailclient_invitations.panel.own_conflicts')">
                        <ul class="space-y-1" data-mail-invitation-own-conflicts="{{ $invPanel['own']->count() }}">
                            @foreach ($invPanel['own'] as $invOwn)
                                <li>
                                    <span class="text-muted">{{ \App\Support\CarbonFmt::fdatetime($invOwn->started_at, $invZone) }}</span>
                                    {{ $invOwn->title }}
                                </li>
                            @endforeach
                        </ul>
                    </x-detail-grid.row>
                @endif
            </x-detail-grid>

            @if ($invState->allowsResponse() && $invPanel['block'] === null && $inv->isIncomplete())
                @include('mailclient.invitations._incomplete', ['invitation' => $inv])
            @endif

            @if ($invState->allowsResponse() && $invPanel['block'] !== null)
                <p class="text-xs text-muted" data-mail-invitation-block="{{ $invPanel['block'] }}">{{ __('mailclient_invitations.panel.block.' . $invPanel['block']) }}</p>
            @endif

            @if ($invState->allowsResponse() && $inv->start !== null && $invPanel['colleagues']->isNotEmpty())
                @php($invAvailability = app(\App\Plugins\PluginManager::class)->renderSlot('event-form.aside', null))
                @if ($invAvailability !== '')
                    {{-- Frei/Gebucht über die Kalender-Verbindung (Graph): das Skript liest Zeiten und Personen aus diesem Formular. --}}
                    <form class="space-y-1" data-mail-invitation-availability>
                        <p class="text-xs text-muted">{{ __('mailclient_invitations.panel.availability') }}</p>
                        <input type="hidden" name="started_at" value="{{ $inv->start->utc()->toIso8601String() }}">
                        <input type="hidden" name="ended_at" value="{{ ($inv->end ?? $inv->start)->utc()->toIso8601String() }}">
                        @foreach ($invPanel['colleagues'] as $invColleague)
                            <select name="participants[{{ $loop->index }}][user_id]" hidden aria-hidden="true" tabindex="-1">
                                <option value="{{ $invColleague->sqid }}" selected>{{ $invColleague->name }}</option>
                            </select>
                        @endforeach
                        {!! $invAvailability !!}
                    </form>
                @endif
            @endif
        </div>

        @if ($invState->allowsResponse() || $invState->allowsCancel() || $invPanel['event'] !== null)
            <div class="mt-3 flex flex-wrap justify-end gap-2">
                @if ($invPanel['event'] !== null)
                    <x-icon-btn icon="event" size="sm" show-label data-entry-modal-trigger :href="route('calendar.appointments.show', $invPanel['event'])" data-mail-invitation-event>{{ __('mailclient_invitations.panel.open_event') }}</x-icon-btn>
                @endif
                @if ($invState->allowsResponse())
                    @foreach (\App\Enums\MailClient\MailInvitationResponse::cases() as $invResponse)
                        <x-icon-btn :icon="$invButtons[$invResponse->value][0]" :tone="$invButtons[$invResponse->value][1]"
                                    size="sm" show-label data-entry-modal-trigger
                                    :href="route('mailclient.messages.invitation.create', ['message' => $message, 'response' => $invResponse->value])"
                                    data-mail-invitation-respond="{{ $invResponse->value }}">{{ __('mailclient_invitations.action.' . $invResponse->value) }}</x-icon-btn>
                    @endforeach
                @endif
                @if ($invState->allowsCancel())
                    <x-action-form :action="route('mailclient.messages.invitation.cancel', $message)" :confirm="__('mailclient_invitations.confirm.cancel')"
                                   confirm-icon="event_busy" confirm-tone="warning" :confirm-label="__('mailclient_invitations.action.cancel')">
                        <x-icon-btn type="submit" icon="event_busy" tone="warning" size="sm" show-label data-mail-invitation-cancel>{{ __('mailclient_invitations.action.cancel') }}</x-icon-btn>
                    </x-action-form>
                @endif
            </div>
        @endif
    </x-card>
@endif
