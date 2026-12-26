{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : workspace-tabs.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  Arbeitsplatz-Leiste (Feature 209, MVP-2083): E-Mail, Heute, Kalender,
  Kontakte, Arbeitsvorrat und Notizen. Zielseiten binden sie ohne Parameter
  ein (<x-mailclient.workspace-tabs />); ohne Mailclient bleibt sie leer.
  Trägt die Adresse `?mail=<Sqid>`, führt ein Link zurück zur Nachricht, und
  die Reiter reichen ihn weiter. Betreff oder Absender erscheinen hier nie.
--}}
@php
    $workspaceUser = auth()->user();
    $workspaceService = app(\App\Services\MailClient\Workspace\MailWorkspace::class);
    $workspaceOrigin = $workspaceUser instanceof \App\Models\Platform\User
        ? $workspaceService->origin($workspaceUser, request()->query(\App\Services\MailClient\Workspace\MailWorkspace::RETURN_PARAM))
        : null;
    // Auf den Zielseiten nur mit eigenem Postfach; im Postfach auch vor dem ersten Konto.
    $workspaceTabs = $workspaceUser instanceof \App\Models\Platform\User && (request()->routeIs('mailclient.*') || $workspaceService->hasMailbox($workspaceUser))
        ? $workspaceService->tabs($workspaceUser, $workspaceOrigin)
        : [];
@endphp
@if ($workspaceTabs !== [])
    <nav {{ $attributes->merge(['class' => 'flex flex-wrap items-center gap-2']) }} aria-label="{{ __('mailclient_workspace.title') }}" data-mail-workspace>
        @if ($workspaceOrigin !== null)
            <x-icon-btn icon="undo" tone="outline" size="sm" :href="route('mailclient.messages.show', $workspaceOrigin)" data-mail-workspace-back show-label>{{ __('mailclient_workspace.back') }}</x-icon-btn>
        @endif
        <x-tab-nav class="w-fit max-w-full overflow-x-auto" :items="$workspaceTabs" />
    </nav>
@endif
