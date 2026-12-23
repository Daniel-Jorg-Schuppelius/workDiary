{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _panel.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Wo die Nachricht in der Fachakte liegt (MVP-2044), auch über den Mail-Eingang gebucht. Gezeigt wird nur, was die
     Person dort sehen darf; ohne Treffer bleibt die Karte weg. Variable: $message. --}}
@php
    /** @var \App\Models\MailClient\MailMessage $message */
    $filingViewer = auth()->user();
    $filingNotes = $filingViewer instanceof \App\Models\Platform\User
        ? app(\App\Services\MailClient\Filing\MailFilingService::class)->filings($filingViewer, $message)
        : collect();
@endphp
@if ($filingNotes->isNotEmpty())
    <x-card as="section" :title="__('mailclient_filing.panel.title')" icon="folder_shared" :count="$filingNotes->count()" data-mail-filing-panel>
        <ul class="divide-y divide-base-300 text-sm">
            @foreach ($filingNotes as $note)
                <li class="flex flex-wrap items-center justify-between gap-2 py-2" data-mail-filing-note="{{ $note->sqid }}">
                    <div class="min-w-0">
                        <p><span class="text-muted">{{ $note->notableKindLabel() }}:</span> {{ $note->notableLabel() }}</p>
                        <p class="text-xs text-muted">{{ __('mailclient_filing.panel.filed_by', [
                            'name' => $note->creator?->name ?? __('mailclient_filing.panel.someone'),
                            'at' => $note->created_at?->orgTz()->fdatetime() ?? '',
                        ]) }}</p>
                    </div>
                    <x-icon-btn icon="visibility" size="sm" show-label data-entry-modal-trigger
                                :href="route('communication-notes.show', $note)">{{ __('mailclient_filing.panel.open') }}</x-icon-btn>
                </li>
            @endforeach
        </ul>
    </x-card>
@endif
