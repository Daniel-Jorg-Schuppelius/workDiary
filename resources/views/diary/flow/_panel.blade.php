{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _panel.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Parken und Unterlagen am Auftrag (Features 210/211). Erwartet: $diary. --}}
@php
    $flowOpen = in_array($diary->status->value, \App\Models\Diary\DiaryEntry::openStatusValues(), true);
    $flowCanAct = $flowOpen && (auth()->user()?->can('pause', $diary) ?? false);
    $flowPositions = $diary->documentRequests;
    $flowOpenPositions = $flowPositions->filter(fn ($position) => $position->isOpen());
    $flowTrigger = $flowPositions->first(fn ($position) => $position->is_park_trigger);
    $flowParkedAway = $diary->isParkedAway();
    $flowSuffix = $diary->sqid;
    $flowWaitingDays = $diary->waiting_since !== null ? (int) \App\Support\Tz::day($diary->waiting_since)->diffInDays(\App\Support\Tz::today()) : null;
@endphp

@if ($flowPositions->isNotEmpty() || $diary->isParked() || $diary->waiting_since !== null || $flowCanAct)
    <x-card as="section" id="order-flow" :title="__('order_flow.panel.title')" icon="checklist" :count="$flowPositions->count() ?: null" padding="p-0" class="mb-6">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-base-300 px-4 py-2">
            <div class="flex flex-wrap items-center gap-2 text-sm">
                @if ($diary->readiness !== null)
                    <x-status-badge :tone="$diary->readiness->tone()" :icon="$diary->readiness->icon()">{{ $diary->readiness->label() }}</x-status-badge>
                @endif
                @if ($diary->isParked())
                    <x-status-badge :tone="$flowParkedAway ? 'neutral' : 'warning'" icon="local_parking">
                        {{ $flowParkedAway ? \App\Services\Diary\Parking\OrderParking::describe($diary, $flowTrigger?->title) : __('order_flow.park.due') }}
                    </x-status-badge>
                    <span class="text-base-content/70">{{ implode(' · ', array_filter([$diary->park_reason?->label(), $diary->park_note])) }}</span>
                @endif
                @if ($diary->waiting_since !== null)
                    <x-status-badge tone="info" icon="hourglass_top">{{ trans_choice('order_flow.waiting.since_days', $flowWaitingDays ?? 0, ['count' => $flowWaitingDays ?? 0]) }}</x-status-badge>
                @endif
            </div>
            @if ($flowCanAct)
                <div class="flex flex-wrap items-center gap-1">
                    @if ($diary->isParked())
                        <x-action-form :action="route('diary.park.resume', $diary)" method="DELETE">
                            <x-icon-btn type="submit" icon="play_circle" size="xs" tone="primary" show-label>{{ __('order_flow.action.resume') }}</x-icon-btn>
                        </x-action-form>
                    @else
                        <x-icon-btn type="button" icon="local_parking" size="xs" tone="outline" show-label data-open-dialog="order-park-{{ $flowSuffix }}">{{ __('order_flow.action.park') }}</x-icon-btn>
                    @endif
                    @if ($flowOpenPositions->isNotEmpty() && $diary->customer_id !== null)
                        <x-icon-btn icon="outgoing_mail" size="xs" tone="outline" show-label data-entry-modal-trigger :href="route('diary.documents.request-dialog', $diary)">{{ __('order_flow.action.request') }}</x-icon-btn>
                    @endif
                    @if ($diary->waiting_since !== null && $diary->customer_id !== null)
                        <x-icon-btn icon="notifications" size="xs" tone="outline" show-label data-entry-modal-trigger
                                    :href="route('diary.waiting.remind-dialog', ['customer' => $diary->customer?->sqid, 'orders' => [$diary->sqid]])">{{ __('order_flow.action.remind') }}</x-icon-btn>
                        <x-action-form :action="route('diary.waiting.end', $diary)">
                            <x-icon-btn type="submit" icon="hourglass_disabled" size="xs" tone="ghost" show-label>{{ __('order_flow.action.end_waiting') }}</x-icon-btn>
                        </x-action-form>
                    @endif
                    <x-icon-btn type="button" icon="add" size="xs" tone="outline" show-label data-open-dialog="order-document-add-{{ $flowSuffix }}">{{ __('order_flow.action.add_position') }}</x-icon-btn>
                    <x-action-form :action="route('diary.documents.seed', $diary)">
                        <x-icon-btn type="submit" icon="playlist_add" size="xs" tone="ghost" show-label>{{ __('order_flow.action.seed') }}</x-icon-btn>
                    </x-action-form>
                    <x-action-form :action="route('diary.documents.copy', $diary)">
                        <x-icon-btn type="submit" icon="content_copy" size="xs" tone="ghost" show-label>{{ __('order_flow.action.copy_previous') }}</x-icon-btn>
                    </x-action-form>
                </div>
            @endif
        </div>

        @error('park')<p class="px-4 pt-2 text-sm text-error">{{ $message }}</p>@enderror
        @error('documents')<p class="px-4 pt-2 text-sm text-error">{{ $message }}</p>@enderror

        @if ($flowPositions->isEmpty())
            <x-empty-state compact icon="checklist" :message="__('order_flow.panel.empty')" />
        @else
            <ul class="divide-y divide-base-300">
                @foreach ($flowPositions as $position)
                    <li class="flex flex-wrap items-start justify-between gap-2 px-4 py-2 text-sm">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-medium">{{ $position->title }}</span>
                                @if ($position->is_important)
                                    <x-status-badge size="xs" tone="error" outline icon="priority_high">{{ __('order_flow.position.important') }}</x-status-badge>
                                @endif
                                <x-status-badge size="xs" :tone="$position->status->tone()">{{ $position->status->label() }}</x-status-badge>
                                @if ($position->is_park_trigger)
                                    <x-status-badge size="xs" tone="neutral" icon="local_parking">{{ __('order_flow.position.park_trigger') }}</x-status-badge>
                                @endif
                            </div>
                            <div class="text-xs text-muted">
                                {{ implode(' · ', array_filter([
                                    $position->note,
                                    $position->requested_at ? __('order_flow.position.requested_at', ['date' => $position->requested_at->fdatetime()]) : null,
                                    $position->reminder_count > 0 ? trans_choice('order_flow.position.reminded', $position->reminder_count, ['count' => $position->reminder_count, 'date' => $position->reminded_at?->fdatetime() ?? '—']) : null,
                                    $position->received_at ? __('order_flow.position.received_at', ['date' => $position->received_at->fdatetime(), 'via' => $position->received_via?->label() ?? '—']) : null,
                                ])) }}
                            </div>
                        </div>
                        @if ($flowCanAct)
                            <div class="flex flex-wrap items-center gap-1">
                                @if ($position->isOpen())
                                    <x-action-form :action="route('diary.documents.receive', [$diary, $position])">
                                        <x-icon-btn type="submit" icon="inventory" size="xs" tone="success" show-label>{{ __('order_flow.action.receive') }}</x-icon-btn>
                                    </x-action-form>
                                    <x-action-form :action="route('diary.documents.waive', [$diary, $position])">
                                        <x-icon-btn type="submit" icon="do_not_disturb_on" size="xs" tone="ghost" show-label>{{ __('order_flow.action.waive') }}</x-icon-btn>
                                    </x-action-form>
                                @else
                                    <x-action-form :action="route('diary.documents.reopen', [$diary, $position])">
                                        <x-icon-btn type="submit" icon="undo" size="xs" tone="ghost" show-label>{{ __('order_flow.action.reopen') }}</x-icon-btn>
                                    </x-action-form>
                                @endif
                                <x-icon-btn type="button" icon="edit" size="xs" tone="ghost" :label="__('order_flow.action.edit_position')" data-open-dialog="order-document-edit-{{ $position->sqid }}" />
                                <x-action-form :action="route('diary.documents.destroy', [$diary, $position])" method="DELETE"
                                               :confirm="__('order_flow.confirm.remove_position')" confirm-icon="delete" confirm-tone="error"
                                               :confirm-label="__('order_flow.action.remove_position')">
                                    <x-icon-btn type="submit" icon="delete" size="xs" tone="error" :label="__('order_flow.action.remove_position')" />
                                </x-action-form>
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </x-card>

    @if ($flowCanAct)
        @include('diary.flow._dialogs')
    @endif
@endif
