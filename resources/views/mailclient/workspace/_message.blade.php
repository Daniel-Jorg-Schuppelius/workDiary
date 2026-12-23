{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _message.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Kontextaktionen an der Nachricht (MVP-2083): Termin, Aufgabe, Notiz und Kontakt in den vorhandenen Bereichen.
     Erscheint nur, wenn mindestens ein Bereich für die Person erreichbar ist. Variable: $message. --}}
@php
    $workspaceUser = auth()->user();
    $workspaceSections = $workspaceUser instanceof \App\Models\Platform\User
        ? app(\App\Services\MailClient\Workspace\MailWorkspace::class)->sections($workspaceUser, $message)
        : [];
@endphp
@if ($workspaceSections !== [])
    <x-icon-btn icon="dashboard_customize" size="sm" placement="menu" data-entry-modal-trigger
                :href="route('mailclient.workspace.show', $message)" show-label>{{ __('mailclient_workspace.action.open') }}</x-icon-btn>
@endif
