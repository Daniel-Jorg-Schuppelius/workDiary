{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _link_card.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{--
  Link zum Aufnahmebogen (Feature 219, MVP-2075): befristet, widerrufbar,
  gespeichert nur als Abdruck — die Adresse steht einmal nach dem Anlegen da.
  Erwartet: $lead, $intake, $intakeLinks, $canLink.
--}}
@php
    use App\Services\Sales\Intake\LeadIntakeLinkService;
    $oneTimeUrl = session('intake_link_url');
@endphp
<x-card as="section" id="intake-link" :title="__('web_inquiry.link.title')" icon="link">
    @if (is_string($oneTimeUrl) && $oneTimeUrl !== '')
        <div class="mb-3 space-y-1">
            <label class="text-xs font-medium" for="intake-link-url">{{ __('web_inquiry.link.url') }}</label>
            <div class="join w-full">
                <input type="text" readonly id="intake-link-url" value="{{ $oneTimeUrl }}" class="input input-bordered input-sm join-item w-full font-mono text-xs">
                <x-button tone="plain" size="sm" class="join-item" data-copy-text="{{ $oneTimeUrl }}">{{ __('web_inquiry.link.copy') }}</x-button>
            </div>
            <p class="text-xs text-muted">{{ __('web_inquiry.link.copy_hint') }}</p>
        </div>
    @endif

    @if ($intakeLinks !== [])
        <ul class="mb-3 divide-y divide-base-300 text-sm">
            @foreach ($intakeLinks as $link)
                <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <span class="text-xs">
                        @if ($link->revoked_at !== null)
                            <x-status-badge size="xs" tone="ghost">{{ __('web_inquiry.link.status.revoked') }}</x-status-badge>
                        @elseif ($link->completed_at !== null)
                            <x-status-badge size="xs" tone="success">{{ __('web_inquiry.link.status.completed') }}</x-status-badge>
                        @elseif (! $link->isUsable())
                            <x-status-badge size="xs" tone="ghost">{{ __('web_inquiry.link.status.expired') }}</x-status-badge>
                        @else
                            <x-status-badge size="xs" tone="info">{{ __('web_inquiry.link.status.open') }}</x-status-badge>
                        @endif
                        {{ __('web_inquiry.link.until', ['date' => $link->expires_at->fdatetime()]) }}
                        @if ($link->last_used_at !== null)
                            · {{ __('web_inquiry.link.last_used', ['date' => $link->last_used_at->fdatetime()]) }}
                        @endif
                    </span>
                    @if ($canLink && $link->isUsable())
                        <x-action-form :action="route('leads.intakes.links.revoke', [$lead, $intake, $link])" :confirm="__('web_inquiry.link.confirm_revoke')" confirm-icon="link_off" confirm-tone="error">
                            <x-icon-btn icon="link_off" tone="ghost" size="xs" type="submit" show-label>{{ __('web_inquiry.link.revoke') }}</x-icon-btn>
                        </x-action-form>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    @if ($canLink)
        <form method="POST" action="{{ route('leads.intakes.links.store', [$lead, $intake]) }}" class="space-y-2">
            @csrf
            <x-input-field name="days" id="intake-link-days" type="number" min="1" :max="LeadIntakeLinkService::MAX_DAYS"
                           :label="__('web_inquiry.link.days')" :value="old('days', LeadIntakeLinkService::DEFAULT_DAYS)" required />
            @if (filled($lead->email))
                <x-checkbox-field name="send_mail" id="intake-link-send-mail" :label="__('web_inquiry.link.send_mail', ['email' => $lead->email])" :checked="true" />
            @endif
            <p class="text-xs text-muted">{{ __('web_inquiry.link.create_hint') }}</p>
            <x-button type="submit" size="sm" icon="add_link">{{ __('web_inquiry.link.create') }}</x-button>
        </form>
    @elseif ($intakeLinks === [])
        <p class="text-sm text-muted">{{ __('web_inquiry.link.unavailable') }}</p>
    @endif
</x-card>
