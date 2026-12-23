{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _outlook_colors.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- „Outlook-Farben übernehmen“ (MVP-2089): nur wo der Anbieter eine Farbliste führt; die Zustimmung dafür wird erst hier
     angefragt. Variablen: $account, $canEdit, $providerSync. --}}
@php
    $colorsViewer = auth()->user();
    $colorsService = app(\App\Services\MailClient\AutoReply\MailAutoReplies::class);
    $colorsState = $providerSync && $canEdit && $colorsViewer instanceof \App\Models\Platform\User
        ? $colorsService->state($account)
        : \App\Enums\MailClient\MailMailboxSettingsState::Unsupported;
    $colorsCanManage = $colorsState !== \App\Enums\MailClient\MailMailboxSettingsState::Unsupported
        && app(\App\Services\MailClient\MailAccountAccess::class)->allows($colorsViewer, $account, \App\Enums\MailClient\MailRight::Manage);
    $colorsConsent = $colorsState === \App\Enums\MailClient\MailMailboxSettingsState::ConsentRequired
        ? $colorsService->consentAction($colorsViewer, $account, \App\Services\MailClient\AutoReply\MailAutoReplies::RETURN_CATEGORIES)
        : null;
@endphp
@if ($colorsCanManage && ($colorsState === \App\Enums\MailClient\MailMailboxSettingsState::Available || $colorsConsent !== null))
    <div class="flex flex-wrap items-center gap-2 text-sm" data-mail-outlook-colors="{{ $colorsState->value }}">
        <span class="text-muted">{{ __('mailclient_rules.colors.hint.' . $colorsState->value) }}</span>
        @if ($colorsState === \App\Enums\MailClient\MailMailboxSettingsState::Available)
            <x-action-form :action="route('mailclient.accounts.categories.outlook-colors', $account)">
                <x-icon-btn icon="palette" size="sm" type="submit" show-label>{{ __('mailclient_rules.colors.action.adopt') }}</x-icon-btn>
            </x-action-form>
        @else
            <x-action-form :action="$colorsConsent">
                <x-icon-btn icon="verified_user" size="sm" type="submit" show-label>{{ __('mailclient_rules.colors.action.consent') }}</x-icon-btn>
            </x-action-form>
        @endif
    </div>
@endif
