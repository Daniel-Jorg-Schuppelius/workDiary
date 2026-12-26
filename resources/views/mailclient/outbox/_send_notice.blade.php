{{--
  Created on   : Fri Dec 18 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _send_notice.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Antwort auf „Senden“ mit Bearbeitungskonflikt (MVP-2041): der Hinweis aus MVP-2043 im Dialog. Erst mit dem Haken
     geht der nächste Klick auf „Senden“ durch. Variable: $check. --}}
<div class="flex flex-col gap-1" data-mail-send-confirm>
    @include('mailclient.team._send_notice', ['check' => $check])
    <p class="text-xs text-muted">{{ __('mailclient_send.dialog.confirm_hint') }}</p>
</div>
