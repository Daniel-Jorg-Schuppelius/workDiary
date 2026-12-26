{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _dialog.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Mit einer Mail weiterarbeiten (MVP-2083). Die Anlegen-Dialoge der Zielmodule öffnen als Folgedialog
     (data-entry-modal-stack): Nach dem Speichern kehrt der Dialog hierher zurück, die Seite bleibt die Mail.
     Aus der Mail wird nichts übernommen. Variablen: $message, $sections (MailWorkspace::sections()). --}}
<x-modal
    :title="__('mailclient_workspace.dialog.title')"
    :eyebrow="$message->account?->name"
    icon="dashboard_customize"
    tone="primary"
>
    <p class="text-sm text-muted">{{ __('mailclient_workspace.dialog.intro') }}</p>

    @forelse ($sections as $section)
        <x-form-group :legend="$section['title']" :description="$section['hint']" :icon="$section['icon']" tone="primary" data-mail-workspace-section="{{ $section['key'] }}">
            <div class="flex flex-wrap justify-end gap-2">
                @if ($section['open'] !== null)
                    <x-icon-btn icon="arrow_forward" size="sm" :href="$section['open']['href']" data-mail-workspace-open show-label>{{ $section['open']['label'] }}</x-icon-btn>
                @endif
                @foreach ($section['create'] as $create)
                    <x-icon-btn icon="add" tone="primary" size="sm" :href="$create['href']" data-entry-modal-trigger data-entry-modal-stack
                                data-mail-workspace-create="{{ $create['key'] }}" show-label>{{ $create['label'] }}</x-icon-btn>
                @endforeach
            </div>
        </x-form-group>
    @empty
        <x-empty-state compact icon="dashboard_customize" :title="__('mailclient_workspace.dialog.empty')" data-mail-workspace-empty />
    @endforelse

    <x-slot:actions>
        <x-button type="button" tone="ghost" size="md" icon="close" class="gap-2" data-entry-modal-close>{{ __('mailclient_workspace.dialog.close') }}</x-button>
    </x-slot:actions>
</x-modal>
