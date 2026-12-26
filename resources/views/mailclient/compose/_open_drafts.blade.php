{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _open_drafts.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Eigene offene Entwürfe im gewählten Postfach (MVP-2040), damit ein Entwurf nach dem Neuladen wieder auffindbar ist. Variable: $account. --}}
@inject('composeDrafts', 'App\Services\MailClient\Compose\MailDraftService')
@php
    $composeUser = auth()->user();
    $openDrafts = $composeUser instanceof \App\Models\Platform\User ? $composeDrafts->openDrafts($composeUser, $account, 6) : collect();
@endphp
@if ($openDrafts->isNotEmpty())
    <x-card as="section" padding="px-3 py-2" aria-labelledby="mail-open-drafts-title" data-mail-open-drafts>
        <div class="flex items-center gap-2">
            <x-icon name="drafts" class="text-muted" />
            <h2 id="mail-open-drafts-title" class="text-sm font-semibold">{{ __('mailclient_compose.open.title') }}</h2>
            <a class="link link-hover ms-auto text-xs" href="{{ route('mailclient.drafts.index') }}">{{ __('mailclient_compose.action.all_drafts') }}</a>
        </div>
        <ul class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm">
            @foreach ($openDrafts->take(5) as $openDraft)
                <li class="min-w-0 max-w-full">
                    <a data-entry-modal-trigger href="{{ route('mailclient.drafts.edit', $openDraft) }}"
                       class="link link-hover inline-block max-w-80 truncate align-bottom rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">{{ $openDraft->subject ?? __('mailclient_compose.no_subject') }}</a>
                    @if ($openDraft->saved_at !== null)
                        <span class="whitespace-nowrap text-xs text-muted">{{ __('mailclient_compose.open.saved', ['time' => $openDraft->saved_at->orgTz()->fdatetime()]) }}</span>
                    @endif
                </li>
            @endforeach
        </ul>
    </x-card>
@endif
