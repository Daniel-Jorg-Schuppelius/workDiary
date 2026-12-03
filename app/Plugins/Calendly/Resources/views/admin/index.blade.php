{{--
  Created on   : Thu Jul 23 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : index.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@extends('layouts.app')
@section('title', __('Calendly'))
@section('nav-title', __('Calendly'))
@include('partials.page-fill')

@section('content')
<x-index-page overflow="clip"
    :subtitle="__('Empfängt extern über Calendly gebuchte Termine als bestätigungspflichtige Terminwünsche und erzeugt Einmal-Buchungslinks.')"
    :badge="$connection && $connection->isActive() ? __('verbunden') : __('nicht verbunden')"
    :badge-tone="$connection && $connection->isActive() ? 'success' : 'ghost'">
    <x-plugin-off-notice :plugin="\App\Plugins\Calendly\CalendlyPlugin::ID" />

    <x-slot:badges>
        @if ($connection && $connection->isActive() && $subscription)
            <x-status-badge tone="success" size="sm">{{ __('Webhook aktiv') }}</x-status-badge>
        @endif
    </x-slot:badges>
    <x-slot:actions>
        @if ($connection && $connection->isActive())
            @unless ($subscription)
                <x-action-form :action="route('admin.calendly.subscribe')">
                    <x-button type="submit" placement="bar">{{ __('Webhook anmelden') }}</x-button>
                </x-action-form>
            @endunless
            <x-action-form :action="route('admin.calendly.backfill')">
                <x-button type="submit" tone="ghost">{{ __('Jetzt abgleichen') }}</x-button>
            </x-action-form>
            <x-action-form :action="route('admin.calendly.disconnect')" :confirm="__('Verbindung wirklich trennen?')">
                <x-button type="submit" tone="ghost" placement="danger">{{ __('Trennen') }}</x-button>
            </x-action-form>
        @elseif ($configured)
            <x-action-form :action="route('admin.calendly.oauth.start')">
                <x-button type="submit" placement="bar">{{ __('Mit Calendly verbinden') }}</x-button>
            </x-action-form>
        @endif
    </x-slot:actions>

    <x-validation-errors first />

    @unless ($configured)
        <div role="alert" class="alert alert-warning text-sm">
            {{ __('Es ist keine Calendly-App hinterlegt — weder in den Plugin-Einstellungen dieser Organisation noch als CALENDLY_CLIENT_ID/CALENDLY_CLIENT_SECRET der Installation.') }}
        </div>
    @endunless

    {{-- Einmal-Buchungslink (Outbound, P5) --}}
    @if ($connection && $connection->isActive())
        @if (session('calendly_booking_url'))
            <div role="status" class="alert alert-info text-sm">
                <span>{{ __('Buchungslink') }}:
                    <a href="{{ session('calendly_booking_url') }}" target="_blank" rel="noopener"
                       class="link break-all">{{ session('calendly_booking_url') }}</a>
                </span>
            </div>
        @endif

        <div class="rounded-box border border-base-300 p-4 space-y-2">
            <h3 class="font-medium">{{ __('Einmal-Buchungslink') }}</h3>
            <p class="text-xs text-muted">
                {{ __('Erzeugt einen einmaligen Calendly-Buchungslink je Lead/Leistung — nicht öffentlich gelistet, zum direkten Teilen.') }}
            </p>
            <form method="POST" action="{{ route('admin.calendly.booking-link') }}" class="flex flex-wrap items-end gap-2">
                @csrf
                <div class="fieldset">
                    <label class="fieldset-label" for="booking-link-name">{{ __('Bezeichnung') }}</label>
                    <input id="booking-link-name" name="name" type="text" required maxlength="255"
                           class="input input-sm input-bordered" placeholder="{{ __('z. B. Erstberatung') }}" />
                </div>
                <div class="fieldset">
                    <label class="fieldset-label" for="booking-link-duration">{{ __('Dauer (Minuten)') }}</label>
                    <input id="booking-link-duration" name="duration" type="number" required min="5" max="480" value="30"
                           class="input input-sm input-bordered w-28" />
                </div>
                <div class="fieldset">
                    <label class="fieldset-label" for="booking-link-days">{{ __('Buchbar (Tage)') }}</label>
                    <input id="booking-link-days" name="days" type="number" min="1" max="90" value="30"
                           class="input input-sm input-bordered w-24" />
                </div>
                <x-button type="submit">{{ __('Link erzeugen') }}</x-button>
            </form>
        </div>
    @endif

    {{-- Gastgeber mit abweichender Calendly-Adresse (MVP-1610) --}}
    @if ($connection && $connection->isActive())
        <div class="rounded-box border border-base-300 p-4 space-y-2">
            <h3 class="font-medium">{{ __('Calendly-Nutzer zuordnen') }}</h3>
            <p class="text-xs text-muted">{{ __('Gastgeber werden über ihre E-Mail-Adresse erkannt. Weicht die Calendly-Adresse ab, ordnen Sie sie hier einem Benutzer zu.') }}</p>
            @if ($hostMappings->isEmpty())
                <x-empty-state icon="link_off" compact :title="__('Noch keine abweichenden Gastgeber zugeordnet.')" />
            @else
                <ul class="space-y-1 text-sm">
                    @foreach ($hostMappings as $mapping)
                        <li class="flex items-center justify-between gap-2">
                            <span>{{ $mapping->external_id }} → {{ $mapping->referenceable?->name ?? '—' }}</span>
                            <x-action-form :action="route('admin.calendly.hosts.destroy', $mapping)" method="DELETE" :confirm="__('Zuordnung entfernen') . '?'">
                                <x-icon-btn icon="link_off" size="xs" type="submit" :label="__('Zuordnung entfernen')" />
                            </x-action-form>
                        </li>
                    @endforeach
                </ul>
            @endif
            <form method="POST" action="{{ route('admin.calendly.hosts.store') }}" class="flex flex-wrap items-end gap-2">
                @csrf
                <div class="fieldset">
                    <label class="fieldset-label" for="calendly-host-email">{{ __('Calendly-E-Mail') }}</label>
                    <input id="calendly-host-email" name="email" type="email" required maxlength="255" class="input input-sm input-bordered" />
                </div>
                <div class="fieldset">
                    <label class="fieldset-label" for="calendly-host-user">{{ __('Benutzer') }}</label>
                    <select id="calendly-host-user" name="user" required class="select select-sm select-bordered">
                        <option value="">{{ __('… auswählen') }}</option>
                        @foreach ($users as $user)
                            <option value="{{ $user->sqid }}">{{ $user->name }}</option>
                        @endforeach
                    </select>
                </div>
                <x-button type="submit">{{ __('Zuordnung speichern') }}</x-button>
            </form>
        </div>
    @endif

    {{-- Offene Terminwünsche (zweiphasige Bestätigung) --}}
    @if ($requests->total() === 0)
        <x-empty-state framed icon="event_busy"
            :title="__('Keine offenen Terminwünsche')"
            :message="__('Es liegen aktuell keine bestätigungspflichtigen Terminwünsche vor.')" />
    @else
        <x-table scroll="flex">
            <x-slot:head>
                <tr>
                    <th>{{ __('Termin') }}</th>
                    <th>{{ __('Invitee') }}</th>
                    <th>{{ __('Kunde') }}</th>
                    <th class="text-right">{{ __('Aktion') }}</th>
                </tr>
            </x-slot:head>
            @foreach ($requests as $request)
                <tr>
                    <td class="whitespace-nowrap">
                        {{ $request->start_at?->fdatetime() ?? '—' }}
                        <div class="text-xs text-muted">{{ $request->service_label }}</div>
                    </td>
                    <td>
                        {{ $request->invitee_name }}
                        <div class="text-xs text-muted">{{ $request->invitee_email }}</div>
                    </td>
                    <td>
                        @if ($request->customer_id)
                            {{ optional($request->customer)->name }}
                        @else
                            <x-status-badge tone="warning">{{ __('nicht zugeordnet') }}</x-status-badge>
                        @endif
                    </td>
                    <td class="text-right">
                        <div class="flex justify-end gap-1">
                            <form method="POST" action="{{ route('admin.calendly.requests.confirm', $request) }}">
                                @csrf
                                <x-button type="submit" size="xs">{{ __('Bestätigen') }}</x-button>
                            </form>
                            <x-button tone="ghost" size="xs" data-open-dialog="decline-dialog-{{ $request->getKey() }}">{{ __('Ablehnen') }}</x-button>
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-table>

        {{-- Decline-Dialoge (außerhalb der Tabelle) --}}
        @foreach ($requests as $request)
            <x-modal id="decline-dialog-{{ $request->getKey() }}" :embedded="false"
                     tone="error" icon="cancel"
                     :eyebrow="__('Terminwunsch')" :title="__('Terminwunsch ablehnen')"
                     :action="route('admin.calendly.requests.decline', $request)"
                     :submit-label="__('Ablehnen')" submit-class="btn-error">
                <x-form-group :legend="__('Ablehnung')" icon="cancel" tone="error">
                    <div class="fieldset">
                        <label class="fieldset-label" for="decline-reason-{{ $request->getKey() }}">{{ __('Grund') }}</label>
                        <textarea id="decline-reason-{{ $request->getKey() }}" name="reason"
                                  rows="3" maxlength="500"
                                  class="textarea textarea-sm textarea-bordered w-full"
                                  placeholder="{{ __('Optional: Begründung für die Ablehnung') }}"></textarea>
                    </div>
                </x-form-group>
            </x-modal>
        @endforeach

        <x-pagination :paginator="$requests" standing />
    @endif
</x-index-page>
@endsection
