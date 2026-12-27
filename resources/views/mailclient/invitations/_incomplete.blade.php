{{--
  Created on   : Sun Dec 27 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _incomplete.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Termine einer Einladung, die der Kalender nicht übernimmt: Zusatztermine (RDATE) und eine Regel, die er nicht
     auflösen kann. Steht an der Mail und im Antwortdialog. Variable: $invitation. --}}
@php
    /** @var \App\Services\MailClient\Invitations\Dto\MailInvitation $invitation */
    $maxDates = 10;
    $additional = array_slice($invitation->additionalDates, 0, $maxDates);
    $remaining = count($invitation->additionalDates) - count($additional);
@endphp
<div role="note" class="alert alert-warning alert-soft" data-mail-invitation-incomplete>
    <x-icon name="event_repeat" />
    <div class="space-y-1">
        @if ($invitation->unreadableRule)
            <p>{{ __('mailclient_invitations.panel.unreadable_rule') }}</p>
        @endif
        @if ($additional !== [])
            <p>{{ __('mailclient_invitations.panel.additional_dates') }}</p>
            <ul class="text-xs" data-mail-invitation-additional-dates="{{ count($invitation->additionalDates) }}">
                @foreach ($additional as $date)
                    <li>{{ $invitation->allDay ? \App\Support\CarbonFmt::fdate($date) : \App\Support\CarbonFmt::fdatetime($date, \App\Support\Tz::current()) }}</li>
                @endforeach
                @if ($remaining > 0)
                    <li>{{ __('mailclient_invitations.panel.more', ['count' => $remaining]) }}</li>
                @endif
            </ul>
        @endif
    </div>
</div>
