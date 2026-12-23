{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : show.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Termin im Kalender lesen (Feature 209, MVP-2084). Nur mit Recht `view`; Variablen: $event, $canEdit. --}}
@php
    /** @var \App\Models\Calendar\Event $event */
    $zone = \App\Support\Tz::isValid($event->timezone) && $event->timezone !== 'UTC' ? $event->timezone : \App\Support\Tz::current();
    $when = $event->is_all_day
        ? \App\Support\CarbonFmt::period($event->started_at->copy()->setTimezone($zone), $event->ended_at->copy()->setTimezone($zone))
        : \App\Support\CarbonFmt::fdatetime($event->started_at, $zone) . ' – ' . \App\Support\CarbonFmt::fdatetime($event->ended_at, $zone);
    $series = $event->series_id !== null || ! empty($event->recurrence_rule);
@endphp
<x-modal :title="$event->title" :eyebrow="__('calendar_sharing.dialog.eyebrow')" icon="event" tone="primary"
         :badge="$event->isPrivate() ? __('calendar_sharing.badge.private') : null" badge-tone="ghost">
    <x-detail-grid>
        <x-detail-grid.row :label="__('calendar_sharing.field.period')">
            {{ $when }}
            @if ($event->is_all_day)
                <x-status-badge tone="ghost" size="xs" outline>{{ __('calendar_sharing.field.is_all_day') }}</x-status-badge>
            @endif
            @if ($zone !== \App\Support\Tz::current())
                <span class="font-mono text-xs text-base-content/70">{{ $zone }}</span>
            @endif
        </x-detail-grid.row>
        @if ($event->isCancelled())
            <x-detail-grid.row :label="__('calendar_sharing.show.status')">
                <x-status-badge tone="error" size="xs">{{ __('calendar_sharing.show.cancelled') }}</x-status-badge>
            </x-detail-grid.row>
        @endif
        @if ($series)
            <x-detail-grid.row :label="__('calendar_sharing.show.series')"
                               :value="$event->series_id !== null ? __('calendar_sharing.show.occurrence') : __('calendar_sharing.show.series_master')" />
        @endif
        <x-detail-grid.row :label="__('calendar_sharing.show.owner')" :value="$event->responsibleUser?->name ?? '—'" />
        <x-detail-grid.row :label="__('calendar_sharing.field.category_id')" :value="$event->category?->name" />
        <x-detail-grid.row :label="__('calendar_sharing.show.rooms')" :value="$event->rooms->pluck('name')->implode(', ')" />
        <x-detail-grid.row :label="__('calendar_sharing.show.participants')" :value="$event->participants->pluck('name')->implode(', ')" />
        <x-detail-grid.row :label="__('calendar_sharing.field.description')" :value="$event->description" class="whitespace-pre-line" />
    </x-detail-grid>

    @if ($canEdit)
        <x-slot:footerExtra>
            <x-icon-btn icon="edit" size="sm" show-label data-entry-modal-trigger :href="route('calendar.appointments.edit', $event)">{{ __('calendar_sharing.action.edit') }}</x-icon-btn>
            @unless ($event->isCancelled())
                <x-action-form :action="route('calendar.appointments.cancel', $event)" method="POST"
                               :confirm="$event->recurrence_rule ? __('calendar_sharing.confirm.cancel_series') : __('calendar_sharing.confirm.cancel')"
                               confirm-icon="event_busy" confirm-tone="warning" :confirm-label="__('calendar_sharing.action.cancel')">
                    <x-icon-btn icon="event_busy" tone="warning" size="sm" type="submit" show-label>{{ __('calendar_sharing.action.cancel') }}</x-icon-btn>
                </x-action-form>
            @endunless
            <x-action-form :action="route('calendar.appointments.destroy', $event)" method="DELETE"
                           :confirm="$event->recurrence_rule ? __('calendar_sharing.confirm.delete_series') : __('calendar_sharing.confirm.delete')"
                           confirm-icon="delete" confirm-tone="error" :confirm-label="__('calendar_sharing.action.delete')">
                <x-icon-btn icon="delete" tone="error" size="sm" type="submit" show-label>{{ __('calendar_sharing.action.delete') }}</x-icon-btn>
            </x-action-form>
        </x-slot:footerExtra>
    @endif
</x-modal>
